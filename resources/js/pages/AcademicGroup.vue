<script setup lang="ts">
import FilterBar from '@/components/FilterBar.vue';
import { Pencil, Trash2 } from '@lucide/vue';
import ActionButton from '@/components/ActionButton.vue';
import { ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import DashboardLayout from '@/layouts/DashboardLayout.vue';
import StudentLayout from '@/layouts/StudentLayout.vue';
import PageHeader from '@/components/PageHeader.vue';
import EmptyState from '@/components/EmptyState.vue';
import ServerPagination from '@/components/management/ServerPagination.vue';
import AcademicEditor from '@/components/management/AcademicEditor.vue';
import AcademicLessons from '@/components/management/AcademicLessons.vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import { Button } from '@/components/ui/button';
import { submitManagement } from '@/lib/management';
import { usePreferences } from '@/composables/usePreferences';
import type { TranslationKey } from '@/i18n/dictionary';
import type { Bilingual } from '@/types';
import type {
  AcademicGroup,
  AcademicLesson,
  AcademicOptions,
  AcademicSchedule,
} from '@/types/academics';
import type { ManagementContext, ServerPage } from '@/types/management';
const props = defineProps<{
  group: AcademicGroup;
  roster: ServerPage<{ id: number; name: Bilingual; url: string }> | null;
  students: ServerPage<{ id: number; name: Bilingual }> | null;
  studentSearch: string;
  schedules: ServerPage<AcademicSchedule>;
  lessons: ServerPage<AcademicLesson>;
  staff: boolean;
  canManage: boolean;
  canSchedule: boolean;
  options: AcademicOptions | null;
  timezone: string;
  base: string;
  management: ManagementContext;
}>();
const { t, locale } = usePreferences();
const weekdays: TranslationKey[] = [
  'acMonday',
  'acTuesday',
  'acWednesday',
  'acThursday',
  'acFriday',
  'acSaturday',
  'acSunday',
];
const selected = ref<number[]>([]),
  busy = ref(false),
  error = ref(''),
  notice = ref(''),
  search = ref(props.studentSearch),
  removeId = ref<number | null>(null),
  confirmOpen = ref(false);
const open = ref(false),
  mode = ref<'group' | 'schedule' | 'session' | 'generate' | 'confirm'>('group'),
  editing = ref<object | null>(null),
  url = ref(''),
  method = ref<'PATCH' | 'POST' | 'DELETE'>('POST'),
  title = ref(''),
  description = ref('');
function edit(kind: typeof mode.value, record: object | null = null, target?: string) {
  mode.value = kind;
  editing.value = record;
  method.value =
    kind === 'group' || (kind === 'session' && record && 'id' in record) ? 'PATCH' : 'POST';
  url.value =
    target ??
    (kind === 'group'
      ? `${props.group.url}`
      : kind === 'schedule'
        ? `${props.group.url}/schedules`
        : kind === 'session'
          ? `${props.base}/sessions${record && 'id' in record ? `/${record.id}` : ''}`
          : '');
  if (kind === 'session' && !record) editing.value = { group_id: props.group.id };
  title.value = t(
    kind === 'group'
      ? 'acEdit'
      : kind === 'schedule'
        ? 'acAddSchedule'
        : kind === 'session'
          ? 'acAddLesson'
          : kind === 'generate'
            ? 'acGenerate'
            : 'acStop',
  );
  description.value = t(
    kind === 'confirm'
      ? 'acStopCopy'
      : kind === 'schedule' || kind === 'generate'
        ? 'acScheduleCopy'
        : 'acCopy',
  );
  open.value = true;
}
const groupDeleted = ref(false);
function remove(lesson: AcademicLesson | null) {
  edit('confirm', null, lesson ? `${props.base}/sessions/${lesson.id}` : props.group.url);
  method.value = 'DELETE';
  groupDeleted.value = !lesson;
  title.value = t('acDelete');
  description.value = t(lesson ? 'acDeleteLessonCopy' : 'acDeleteGroupCopy');
}
function saved(generated?: number) {
  if (groupDeleted.value) {
    router.visit(`${props.base}/groups`);
    return;
  }
  notice.value = generated === undefined ? t('acSaved') : `${t('acGenerated')}: ${generated}`;
  selected.value = [];
  router.reload();
}
async function enrollment(action: 'enroll' | 'remove', ids: number[]) {
  busy.value = true;
  error.value = '';
  const body = new FormData();
  body.append('action', action);
  body.append('student_ids', JSON.stringify(ids));
  try {
    const result = await submitManagement(`${props.group.url}/enrollments`, body);
    if (result.ok) saved();
    else
      error.value =
        Object.values(result.errors ?? {})
          .flat()
          .join(' ') || t('acError');
  } catch {
    error.value = t('acError');
  } finally {
    busy.value = false;
  }
}
function find() {
  router.get(
    props.group.url,
    { student_search: search.value },
    { preserveState: true, preserveScroll: true, replace: true },
  );
}
</script>
<template>
  <Head :title="locale === 'ar' ? group.name_ar : group.name_en" /><component
    :is="staff ? DashboardLayout : StudentLayout"
    :admin="management.admin"
    active="groups"
    :title="t('groups')"
    ><div class="space-y-6">
      <Link :href="`${base}/groups`" class="text-sm text-primary-ink">{{ t('acBack') }}</Link>
      <PageHeader
        :title="locale === 'ar' ? group.name_ar : group.name_en"
        :description="
          [
            group.subject?.[locale],
            group.grade_level?.[locale],
            group.private ? t('asPrivate') : null,
          ]
            .filter(Boolean)
            .join(' · ')
        "
        ><ActionButton
          v-if="canManage"
          :icon="Pencil"
          :label="t('acEdit')"
          @click="edit('group')" /><ActionButton
          v-if="canSchedule"
          :icon="Trash2"
          :label="t('acDelete')"
          @click="remove(null)"
      /></PageHeader>
      <Button v-if="staff" as-child variant="outline"
        ><Link :href="`${group.url}/cards`">{{ t('atPrintCards') }}</Link></Button
      >
      <section class="panel grid gap-4 p-5 sm:grid-cols-3">
        <div>
          <p class="text-xs text-muted-foreground">{{ t('acTeacher') }}</p>
          <p class="mt-2 font-medium">{{ group.teacher?.[locale] ?? '—' }}</p>
        </div>
        <div>
          <p class="text-xs text-muted-foreground">{{ t('acSeats') }}</p>
          <p class="mt-2 font-medium">
            {{ group.count }} / {{ group.capacity ?? t('acUnlimited') }}
          </p>
        </div>
        <div>
          <p class="text-xs text-muted-foreground">{{ t('acLocation') }}</p>
          <p class="mt-2 font-medium">{{ group.location || '—' }}</p>
        </div>
      </section>
      <p
        v-if="notice"
        role="status"
        class="rounded-xl bg-primary-soft p-4 text-sm text-primary-ink"
      >
        {{ notice }}
      </p>
      <p
        v-if="error"
        role="alert"
        class="rounded-xl border border-destructive p-4 text-sm text-destructive"
      >
        {{ error }}
      </p>
      <section v-if="staff && roster" class="panel overflow-hidden">
        <h2 class="border-b p-5 text-lg font-semibold">{{ t('acRoster') }}</h2>
        <EmptyState
          v-if="!roster.data.length"
          :title="t('mgEmpty')"
          :description="t('acEmptyCopy')"
        />
        <div v-else class="divide-y">
          <div
            v-for="student in roster.data"
            :key="student.id"
            class="flex flex-wrap items-center justify-between gap-3 p-4"
          >
            <Link :href="student.url" class="text-sm font-medium text-primary-ink">{{
              student.name[locale]
            }}</Link
            ><Button
              v-if="canManage"
              :disabled="busy"
              variant="outline"
              size="sm"
              @click="
                removeId = student.id;
                confirmOpen = true;
              "
              >{{ t('acRemove') }}</Button
            >
          </div>
        </div>
        <ServerPagination :page="roster" />
      </section>
      <section v-if="canManage && students" class="panel space-y-4 p-5">
        <h2 class="text-lg font-semibold">{{ t('acEnroll') }}</h2>
        <FilterBar @apply="find">
          <label class="min-w-0 flex-1"
            ><span class="sr-only">{{ t('acStudentSearch') }}</span
            ><input
              v-model="search"
              class="field-input"
              type="search"
              :placeholder="t('acStudentSearch')"
          /></label>
        </FilterBar>
        <label
          v-for="student in students.data"
          :key="student.id"
          class="flex min-h-11 items-center gap-3 text-sm"
          ><input v-model="selected" type="checkbox" :value="student.id" :disabled="busy" />{{
            student.name[locale]
          }}</label
        ><Button :disabled="busy || !selected.length" @click="enrollment('enroll', selected)"
          >{{ t('acEnroll') }} · {{ selected.length }}</Button
        ><ServerPagination :page="students" />
      </section>
      <section class="panel space-y-4 p-5">
        <div class="flex flex-wrap items-center justify-between gap-3">
          <h2 class="text-lg font-semibold">{{ t('acSchedule') }}</h2>
          <Button v-if="canSchedule" variant="outline" @click="edit('schedule')">{{
            t('acAddSchedule')
          }}</Button>
        </div>
        <p class="text-xs leading-relaxed text-muted-foreground">{{ t('acScheduleCopy') }}</p>
        <EmptyState
          v-if="!schedules.data.length"
          :title="t('acEmpty')"
          :description="t('acEmptyCopy')"
        />
        <article
          v-for="rule in schedules.data"
          :key="rule.id"
          class="space-y-3 rounded-xl border p-4"
        >
          <h3 class="font-medium">
            {{ t(weekdays[rule.weekday - 1]!) }} ·
            {{ locale === 'ar' ? rule.topic_ar : rule.topic_en }}
          </h3>
          <p class="text-sm text-muted-foreground">
            <bdi dir="ltr"
              >{{ rule.local_start.slice(0, 5) }} – {{ rule.local_end.slice(0, 5) }}</bdi
            >
            · {{ rule.timezone }} · {{ rule.location || '—' }}
          </p>
          <p class="text-xs text-muted-foreground">
            <bdi dir="ltr">{{ rule.effective_from }} – {{ rule.effective_until }}</bdi>
          </p>
          <div v-if="canSchedule" class="flex flex-wrap gap-2">
            <Button
              size="sm"
              @click="edit('generate', rule, `${group.url}/schedules/${rule.id}/generate`)"
              >{{ t('acGenerate') }}</Button
            ><Button
              variant="outline"
              size="sm"
              @click="edit('confirm', null, `${group.url}/schedules/${rule.id}/archive`)"
              >{{ t('acStop') }}</Button
            >
          </div>
        </article>
        <ServerPagination :page="schedules" />
      </section>
      <div class="flex flex-wrap items-center justify-between gap-3">
        <h2 class="text-lg font-semibold">{{ t('acLessons') }}</h2>
        <Button v-if="canSchedule" variant="outline" @click="edit('session')">{{
          t('acAddLesson')
        }}</Button>
      </div>
      <AcademicLessons
        :records="lessons"
        :editable="canManage"
        :deletable="canSchedule"
        :timezone="timezone"
        @edit="edit('session', $event)"
        @remove="remove"
      />
      <AcademicEditor
        v-if="canManage && options"
        v-model:open="open"
        :mode="mode"
        :url="url"
        :title="title"
        :description="description"
        :method="method"
        :record="editing"
        :options="options"
        :timezone="timezone"
        @saved="saved"
      />
      <ConfirmDialog
        v-model:open="confirmOpen"
        :title="t('acRemove')"
        :description="t('acRemoveCopy')"
        destructive
        @confirm="removeId && enrollment('remove', [removeId])"
      /></div
  ></component>
</template>
