<script setup lang="ts">
import { onBeforeUnmount, reactive, ref, watch } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import PreviewOverlay from '@/components/workspace/PreviewOverlay.vue';
import FormField from '@/components/FormField.vue';
import StudentCredentials from './StudentCredentials.vue';
import { Button } from '@/components/ui/button';
import { submitManagement } from '@/lib/management';
import { usePreferences } from '@/composables/usePreferences';
import type {
  ManagedStudent,
  StudentCredentials as Credentials,
  StudentOptions,
} from '@/types/students';
const props = defineProps<{
  base: string;
  student?: ManagedStudent | null;
  options: StudentOptions;
}>();
const open = defineModel<boolean>('open', { default: false });
const { t, locale } = usePreferences();
// Hidden when the workspace switched its grade/level layer off.
const levelsOn =
  usePage<{ academicTerms?: { layers: Record<string, boolean> } | null }>().props.academicTerms
    ?.layers?.grade_levels !== false;
const form = reactive({
  name_ar: '',
  name_en: '',
  mobile: '',
  username: '',
  slug: '',
  status: 'active',
  grade_level_id: '',
  group_ids: [] as number[],
  guardian_name: '',
  guardian_mobile: '',
  teacher_notes: '',
  biography: '',
  remove_photo: false,
});
const photo = ref<File | null>(null),
  busy = ref(false),
  error = ref(''),
  summary = ref<HTMLElement | null>(null);
const errors = ref<Record<string, string[]>>({}),
  credentials = ref<Credentials[]>([]),
  changed = ref(false);
let version = 0;
watch(open, (value) => {
  version++;
  credentials.value = [];
  if (value) {
    const s = props.student;
    Object.assign(form, {
      name_ar: s?.name.ar ?? '',
      name_en: s?.name.en ?? '',
      mobile: s?.mobile ?? '',
      username: s?.username ?? '',
      slug: s?.slug ?? '',
      status: s?.status ?? 'active',
      grade_level_id: s?.grade_level_id?.toString() ?? '',
      group_ids: s?.groups.map((g) => g.id) ?? [],
      guardian_name: s?.guardian_name ?? '',
      guardian_mobile: s?.guardian_mobile ?? '',
      teacher_notes: s?.teacher_notes ?? '',
      biography: s?.biography ?? '',
      remove_photo: false,
    });
    errors.value = {};
    error.value = '';
    photo.value = null;
  } else {
    credentials.value = [];
    if (changed.value) {
      changed.value = false;
      router.reload();
    }
  }
});
const remove = router.on('start', () => {
  version++;
  credentials.value = [];
  changed.value = false;
  open.value = false;
});
function discardOnPageHide() {
  version++;
  credentials.value = [];
  changed.value = false;
  open.value = false;
}
window.addEventListener('pagehide', discardOnPageHide);
onBeforeUnmount(() => {
  version++;
  credentials.value = [];
  remove();
  window.removeEventListener('pagehide', discardOnPageHide);
});
async function save() {
  const current = version;
  busy.value = true;
  errors.value = {};
  error.value = '';
  const body = new FormData();
  Object.entries(form).forEach(([key, value]) =>
    body.append(
      key,
      Array.isArray(value)
        ? JSON.stringify(value)
        : typeof value === 'boolean'
          ? value
            ? '1'
            : '0'
          : value,
    ),
  );
  if (photo.value) body.append('photo', photo.value);
  if (props.student) body.append('_method', 'PATCH');
  try {
    const result = await submitManagement(props.student?.manage_url ?? props.base, body);
    if (current !== version) {
      if (result.ok) router.reload();
      return;
    }
    if (result.ok) {
      changed.value = true;
      credentials.value = result.payload.credentials ?? [];
      if (!credentials.value.length) open.value = false;
    } else {
      errors.value = result.errors ?? {};
      error.value = t('stFailure');
    }
  } catch {
    if (current === version) error.value = t('stFailure');
  } finally {
    busy.value = false;
    if (error.value) setTimeout(() => summary.value?.focus(), 0);
  }
}
</script>
<template>
  <PreviewOverlay
    v-model:open="open"
    :title="t(student ? 'stEdit' : 'stQuickAdd')"
    :description="t('stDirectoryCopy')"
    wide
  >
    <StudentCredentials v-if="credentials.length" :credentials="credentials" />
    <form v-else-if="open" class="space-y-5" @submit.prevent="save">
      <div
        v-if="error"
        ref="summary"
        role="alert"
        tabindex="-1"
        class="rounded-xl border border-destructive bg-destructive/5 p-3 text-sm text-destructive"
      >
        {{ error }}
        <ul>
          <li v-for="(messages, key) in errors" :key="key">{{ messages[0] }}</li>
        </ul>
      </div>
      <fieldset :disabled="busy" class="space-y-5">
        <FormField
          v-model="form.name_ar"
          :label="t('stName')"
          required
          :error="errors.name_ar?.[0]"
          :maxlength="120"
        />
        <FormField
          v-model="form.mobile"
          :label="t('wsPhone')"
          type="tel"
          :error="errors.mobile?.[0]"
        />
        <FormField
          v-model="form.username"
          :label="t('authUsername')"
          :hint="t(student ? 'authUsernameRules' : 'authUsernameAuto')"
          :error="errors.username?.[0]"
          :maxlength="32"
          autocomplete="off"
          input-dir="ltr"
        />
        <label v-if="levelsOn" class="block space-y-2 text-sm"
          ><span>{{ t('stGrade') }}</span
          ><select v-model="form.grade_level_id" class="field-input">
            <option value="">—</option>
            <option v-for="option in options.grade_levels" :key="option.id" :value="option.id">
              {{ option.name[locale] }}
            </option>
          </select></label
        >
        <fieldset class="rounded-xl border p-3">
          <legend class="px-1 text-sm">{{ t('stGroups') }}</legend>
          <label
            v-for="group in options.groups"
            :key="group.id"
            class="flex min-h-10 items-center gap-2 text-sm"
            ><input
              v-model="form.group_ids"
              type="checkbox"
              :value="group.id"
              class="size-4 accent-primary"
            />{{ group.name[locale] }}</label
          >
          <p v-if="!options.groups.length" class="text-sm text-muted-foreground">
            {{ t('stEmptyRecords') }}
          </p>
        </fieldset>
        <details :open="!!student">
          <summary class="cursor-pointer text-sm font-medium text-primary-ink">
            {{ t('stOptional') }}
          </summary>
          <div class="mt-5 space-y-5">
            <FormField
              v-model="form.name_en"
              :label="t('stEnglish')"
              :error="errors.name_en?.[0]"
            />
            <FormField
              v-model="form.slug"
              :label="t('stSlug')"
              :hint="t('stSlugHint')"
              :error="errors.slug?.[0]"
              input-dir="ltr"
            />
            <label class="block space-y-2 text-sm"
              ><span>{{ t('filterStatus') }}</span
              ><select v-model="form.status" class="field-input">
                <option value="active">{{ t('stActive') }}</option>
                <option value="suspended">{{ t('stSuspended') }}</option>
              </select></label
            >
            <FormField
              v-model="form.guardian_name"
              :label="t('stGuardian')"
              :hint="t('stPrivate')"
              :error="errors.guardian_name?.[0]"
            />
            <FormField
              v-model="form.guardian_mobile"
              :label="t('stGuardianMobile')"
              type="tel"
              :error="errors.guardian_mobile?.[0]"
            />
            <FormField
              v-model="form.biography"
              :label="t('stBiography')"
              :error="errors.biography?.[0]"
            />
            <label class="block space-y-2 text-sm"
              ><span>{{ t('stNotes') }}</span
              ><textarea
                v-model="form.teacher_notes"
                class="field-input min-h-24"
                maxlength="3000"
              /><span class="text-xs text-muted-foreground">{{ t('stPrivate') }}</span></label
            >
            <label class="block space-y-2 text-sm"
              ><span>{{ t('stPhoto') }}</span
              ><input
                type="file"
                accept="image/jpeg,image/png,image/webp"
                class="field-input"
                @change="photo = ($event.target as HTMLInputElement).files?.[0] ?? null"
              /><span v-if="errors.photo" role="alert" class="text-destructive">{{
                errors.photo[0]
              }}</span></label
            >
            <label v-if="student?.photo_url" class="flex min-h-10 items-center gap-2 text-sm"
              ><input v-model="form.remove_photo" type="checkbox" />{{ t('stPhotoRemove') }}</label
            >
          </div>
        </details>
        <Button type="submit" class="w-full">{{ t(busy ? 'loading' : 'stSave') }}</Button>
      </fieldset>
    </form>
  </PreviewOverlay>
</template>
