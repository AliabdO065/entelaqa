<script setup lang="ts">
import DateField from '@/components/DateField.vue';
import { computed, nextTick, reactive, ref, watch } from 'vue';
import PreviewOverlay from '@/components/workspace/PreviewOverlay.vue';
import { Button } from '@/components/ui/button';
import { submitManagement } from '@/lib/management';
import { usePage } from '@inertiajs/vue3';
import { usePreferences } from '@/composables/usePreferences';
import type { TranslationKey } from '@/i18n/dictionary';
import type { AcademicKind, AcademicOptions } from '@/types/academics';
const props = defineProps<{
  mode: AcademicKind | 'group' | 'schedule' | 'session' | 'generate' | 'timezone' | 'confirm';
  url: string;
  title: string;
  description?: string;
  method?: 'PATCH' | 'POST' | 'DELETE';
  record?: object | null;
  options: AcademicOptions;
  timezone: string;
}>();
const open = defineModel<boolean>('open', { default: false });
const emit = defineEmits<{ saved: [generated?: number] }>();
const { t, locale } = usePreferences();
// Layers the workspace switched off are filled by the server and not asked for.
const page = usePage<{ academicTerms?: { layers: Record<string, boolean> } | null }>();
const layerOn = (layer: string) => page.props.academicTerms?.layers?.[layer] !== false;
const displayedZone = computed(() => {
  const record = props.record as { timezone?: unknown } | null;
  return typeof record?.timezone === 'string' ? record.timezone : props.timezone;
});
interface Field {
  key: string;
  label: TranslationKey;
  type?: string;
  choices?: string;
  optional?: boolean;
}
const fields = computed<Field[]>(() => {
  const names: Field[] = [
    { key: 'name_ar', label: 'acNameAr' },
    { key: 'name_en', label: 'acNameEn' },
  ];
  const ref = (key: string, label: TranslationKey, choices: string, optional = false): Field => ({
    key,
    label,
    choices,
    optional,
  });
  const dates: Field[] = [
    { key: 'starts_on', label: 'acFrom', type: 'date' },
    { key: 'ends_on', label: 'acUntil', type: 'date' },
  ];
  const times: Field[] = [
    { key: 'local_start', label: 'acStart', type: 'time' },
    { key: 'local_end', label: 'acEnd', type: 'time' },
  ];
  const topic: Field[] = [
    { key: props.mode === 'schedule' ? 'topic_ar' : 'title_ar', label: 'acTopicAr' },
    { key: props.mode === 'schedule' ? 'topic_en' : 'title_en', label: 'acTopicEn' },
  ];
  // Required for recurring rules and scheduled lessons; cancelled/completed lessons may omit it.
  const meeting: Field = {
    key: 'meeting_url',
    label: 'acMeeting',
    type: 'url',
    optional: props.mode === 'session' && form.status !== 'scheduled',
  };
  const location: Field = { key: 'location', label: 'acLocation', optional: true };
  switch (props.mode) {
    case 'school_years':
      return [...names, ...dates];
    case 'terms':
      return [...names, ref('school_year_id', 'acYear', 'school_years'), ...dates];
    case 'grade_levels':
    case 'subjects':
      return [
        ...names,
        { key: 'code', label: 'acCode' },
        { key: 'position', label: 'acPosition', type: 'number', optional: true },
      ];
    case 'group':
      return [
        ...names,
        ...(layerOn('school_years') ? [ref('school_year_id', 'acYear', 'school_years')] : []),
        ...(layerOn('terms') ? [ref('term_id', 'acTerm', 'terms', true)] : []),
        ...(layerOn('grade_levels') ? [ref('grade_level_id', 'acLevel', 'grade_levels')] : []),
        ...(layerOn('subjects') ? [ref('subject_id', 'acSubject', 'subjects')] : []),
        ref('teacher_id', 'acTeacher', 'teachers'),
        { key: 'capacity', label: 'acCapacity', type: 'number', optional: true },
        location,
        { key: 'description_ar', label: 'acDescriptionAr', optional: true },
        { key: 'description_en', label: 'acDescriptionEn', optional: true },
      ];
    case 'schedule':
      return [
        ref('weekday', 'acWeekday', 'weekdays'),
        ...times,
        { key: 'effective_from', label: 'acFrom', type: 'date' },
        { key: 'effective_until', label: 'acUntil', type: 'date' },
        ...topic,
        location,
        meeting,
      ];
    case 'session':
      return [
        ref('group_id', 'acGroup', 'groups'),
        ...topic,
        { key: 'date', label: 'acDay', type: 'date' },
        ...times,
        location,
        meeting,
        ref('status', 'acStatus', 'statuses'),
        { key: 'cancel_reason', label: 'acCancelReason', optional: true },
      ];
    case 'generate':
      return [
        { key: 'from', label: 'acFrom', type: 'date' },
        { key: 'until', label: 'acUntil', type: 'date' },
      ];
    case 'timezone':
      return [{ key: 'timezone', label: 'acTimezone' }];
    default:
      return [];
  }
});
const weekdays: TranslationKey[] = [
  'acMonday',
  'acTuesday',
  'acWednesday',
  'acThursday',
  'acFriday',
  'acSaturday',
  'acSunday',
];
function choices(field: Field) {
  if (field.choices === 'weekdays')
    return weekdays.map((key, i) => ({ id: String(i + 1), label: t(key) }));
  if (field.choices === 'statuses')
    return ['scheduled', 'completed', 'cancelled'].map((key, i) => ({
      id: key,
      label: t((['acScheduled', 'acCompleted', 'acCancelled'] as const)[i]!),
    }));
  const options = props.options[field.choices as keyof AcademicOptions] ?? [];
  return options
    .filter(
      (option) =>
        field.choices !== 'terms' || String(option.school_year_id) === form.school_year_id,
    )
    .map((option) => ({ id: String(option.id), label: option.name[locale.value] }));
}
const form = reactive<Record<string, string>>({}),
  busy = ref(false),
  error = ref(''),
  errors = ref<Record<string, string[]>>({}),
  summary = ref<HTMLElement | null>(null);
watch(open, (value) => {
  if (!value) return;
  Object.keys(form).forEach((key) => delete form[key]);
  const record = Object.fromEntries(
    Object.entries(props.record ?? {}).map(([key, value]) => [
      key,
      value == null ? '' : String(value),
    ]),
  );
  for (const field of fields.value) form[field.key] = record[field.key] ?? '';
  if (props.mode === 'group' && !form.teacher_id)
    form.teacher_id = String(props.options.teachers[0]?.id ?? '');
  if (props.mode === 'schedule' && !form.weekday) form.weekday = '1';
  if (props.mode === 'timezone') form.timezone = props.timezone;
  if (props.mode === 'session') {
    form.status ||= 'scheduled';
    if (record.starts_at) {
      const parts = new Intl.DateTimeFormat('en-CA', {
        timeZone: record.timezone ?? props.timezone,
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
        hour: '2-digit',
        minute: '2-digit',
        hourCycle: 'h23',
      });
      const values = Object.fromEntries(
        parts.formatToParts(new Date(record.starts_at)).map((p) => [p.type, p.value]),
      );
      form.date = `${values.year}-${values.month}-${values.day}`;
      form.local_start = `${values.hour}:${values.minute}`;
      const end = Object.fromEntries(
        parts.formatToParts(new Date(record.ends_at!)).map((p) => [p.type, p.value]),
      );
      form.local_end = `${end.hour}:${end.minute}`;
    }
  }
  if (props.mode === 'generate') {
    const parts = new Intl.DateTimeFormat('en-CA', {
      timeZone: displayedZone.value,
      year: 'numeric',
      month: '2-digit',
      day: '2-digit',
    }).formatToParts(new Date());
    const today = Object.fromEntries(parts.map((p) => [p.type, p.value]));
    const localToday = `${today.year}-${today.month}-${today.day}`;
    form.from = (record.effective_from ?? '') > localToday ? record.effective_from! : localToday;
    const last = new Date(`${form.from}T12:00:00Z`);
    last.setUTCDate(last.getUTCDate() + 29);
    form.until =
      (record.effective_until ?? '') < last.toISOString().slice(0, 10)
        ? record.effective_until!
        : last.toISOString().slice(0, 10);
  }
  error.value = '';
  errors.value = {};
});
async function save() {
  busy.value = true;
  error.value = '';
  errors.value = {};
  const body = new FormData();
  Object.entries(form).forEach(([key, value]) => {
    if (value !== '' || !['position'].includes(key)) body.append(key, value);
  });
  body.append('confirmed', '1');
  if (props.method === 'PATCH' || props.method === 'DELETE') body.append('_method', props.method);
  try {
    const result = await submitManagement(props.url, body);
    if (result.ok) {
      open.value = false;
      emit('saved', result.payload.generated ?? undefined);
    } else {
      errors.value = result.errors ?? {};
      error.value = t('acError');
    }
  } catch {
    error.value = t('acError');
  } finally {
    busy.value = false;
    if (error.value) {
      await nextTick();
      summary.value?.focus();
    }
  }
}
</script>
<template>
  <PreviewOverlay v-model:open="open" :title="title" :description="description || t('acCopy')" wide>
    <form class="space-y-5" @submit.prevent="save">
      <div
        v-if="error"
        ref="summary"
        role="alert"
        tabindex="-1"
        class="rounded-xl border border-destructive p-3 text-sm text-destructive"
      >
        {{ error }}
        <ul>
          <li v-for="(messages, key) in errors" :key="key">{{ messages[0] }}</li>
        </ul>
      </div>
      <fieldset :disabled="busy" class="grid gap-5 sm:grid-cols-2">
        <label v-for="field in fields" :key="field.key" class="block space-y-2 text-sm"
          ><span
            >{{ t(field.label)
            }}<span v-if="!field.optional" class="ms-1 text-destructive">*</span></span
          >
          <select
            v-if="field.choices"
            v-model="form[field.key]"
            class="field-input"
            :required="!field.optional && !field.key.endsWith('_en')"
            :aria-invalid="!!errors[field.key]"
          >
            <option value="">{{ t('acChoose') }}</option>
            <option v-for="option in choices(field)" :key="option.id" :value="option.id">
              {{ option.label }}
            </option>
          </select>
          <DateField
            v-else-if="field.type === 'date' || field.type === 'datetime-local'"
            v-model="form[field.key]"
            :type="field.type"
            :required="!field.optional && !field.key.endsWith('_en')"
            :aria-invalid="!!errors[field.key]"
          />
          <input
            v-else
            v-model="form[field.key]"
            class="field-input"
            :type="field.type ?? 'text'"
            :required="!field.optional && !field.key.endsWith('_en')"
            :aria-invalid="!!errors[field.key]"
            :dir="['code', 'timezone'].includes(field.key) ? 'ltr' : undefined"
          />
          <span v-if="errors[field.key]" class="block text-xs text-destructive">{{
            errors[field.key]?.[0]
          }}</span>
        </label>
        <p
          v-if="['schedule', 'generate', 'timezone', 'session'].includes(mode)"
          class="text-xs text-muted-foreground sm:col-span-2"
        >
          {{ t('acTimezone') }}: {{ displayedZone }}
        </p>
        <Button type="submit" class="sm:col-span-2">{{
          t(
            busy
              ? 'loading'
              : mode === 'confirm'
                ? 'acConfirm'
                : mode === 'generate'
                  ? 'acGenerate'
                  : 'acSave',
          )
        }}</Button>
      </fieldset>
    </form>
  </PreviewOverlay>
</template>
