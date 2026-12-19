<script setup lang="ts">
import FilterBar from '@/components/FilterBar.vue';
import { computed, ref, reactive, watch, onBeforeUnmount } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import { Plus, Pencil, Archive, RotateCcw, KeyRound, Pause, Play } from '@lucide/vue';
import DashboardLayout from '@/layouts/DashboardLayout.vue';
import PageHeader from '@/components/PageHeader.vue';
import EmptyState from '@/components/EmptyState.vue';
import InstructorSalaryEditor from '@/components/management/InstructorSalaryEditor.vue';
import FormField from '@/components/FormField.vue';
import ActionButton from '@/components/ActionButton.vue';
import PreviewOverlay from '@/components/workspace/PreviewOverlay.vue';
import StudentCredentials from '@/components/management/StudentCredentials.vue';
import ServerPagination from '@/components/management/ServerPagination.vue';
import { Button } from '@/components/ui/button';
import { submitManagement } from '@/lib/management';
import { usePreferences } from '@/composables/usePreferences';
import type { ManagementContext, ServerPage } from '@/types/management';
import type { StudentCredentials as Credentials } from '@/types/students';
import type { TeamMember, TeamStudent, TeamTeacher } from '@/types/team';
import type { TranslationKey } from '@/i18n/dictionary';
const props = defineProps<{
  base: string;
  canManage: boolean;
  enabled: boolean;
  members: ServerPage<TeamMember>;
  students: ServerPage<TeamStudent>;
  teachers: TeamTeacher[];
  filters: { search?: string; teacher?: number };
  management: ManagementContext;
}>();
const { t, locale, number } = usePreferences();
const open = ref(false),
  busy = ref(false),
  selected = ref<number[]>([]),
  error = ref(''),
  notice = ref(false);
const operation = ref('store'),
  member = ref<TeamMember | null>(null),
  credentials = ref<Credentials[]>([]);
const search = ref(props.filters.search ?? ''),
  filterTeacher = ref(props.filters.teacher?.toString() ?? ''),
  teacher = ref('');
const form = reactive({
  name_ar: '',
  name_en: '',
  username: '',
  mobile: '',
  current_password: '',
  confirmed: false,
});
const errors = ref<Record<string, string[]>>({});
const titles: Record<string, TranslationKey> = {
  store: 'tmAdd',
  update: 'tmEdit',
  assign: 'tmTransfer',
  suspend: 'tmSuspend',
  reactivate: 'tmActivate',
  archive: 'tmArchive',
  restore: 'tmRestore',
  reset: 'tmReset',
};
const modalTitle = computed(() =>
  t(
    credentials.value.length
      ? 'stCredentials'
      : operation.value === 'settings'
        ? props.enabled
          ? 'tmDisable'
          : 'tmEnable'
        : (titles[operation.value] ?? 'tmAction'),
  ),
);
let generation = 0;
function clear() {
  generation++;
  credentials.value = [];
  form.current_password = '';
}
watch(open, (value) => {
  if (!value) {
    clear();
    router.reload();
  }
});
onBeforeUnmount(clear);
const stop = router.on('before', clear);
onBeforeUnmount(stop);
function pagehide() {
  clear();
  open.value = false;
}
window.addEventListener('pagehide', pagehide);
onBeforeUnmount(() => window.removeEventListener('pagehide', pagehide));
function edit(op: string, row: TeamMember | null = null) {
  clear();
  operation.value = op;
  member.value = row;
  error.value = '';
  errors.value = {};
  Object.assign(form, {
    name_ar: row?.name.ar ?? '',
    name_en: row?.name.en ?? '',
    mobile: row?.mobile ?? '',
    username: row?.username ?? '',
    current_password: '',
    confirmed: false,
  });
  open.value = true;
}
function filter() {
  selected.value = [];
  router.get(
    props.base + '/teachers',
    { search: search.value, teacher: filterTeacher.value },
    { preserveScroll: true, preserveState: true, replace: true },
  );
}
async function save() {
  if (busy.value) return;
  const current = ++generation;
  const body = new FormData();
  body.set('confirmed', form.confirmed ? '1' : '0');
  let url = props.base + '/teachers';
  if (operation.value === 'settings') {
    url += '/settings';
    body.set('enabled', props.enabled ? '0' : '1');
  } else if (operation.value === 'assign') {
    url += '/assign';
    body.set('teacher_id', teacher.value);
    props.students.data
      .filter((s) => selected.value.includes(s.id))
      .forEach((s, i) => {
        body.set(`students[${i}][id]`, String(s.id));
        body.set(`students[${i}][expected_teacher_id]`, String(s.teacher_id ?? ''));
      });
  } else {
    if (member.value) {
      url += `/${member.value.id}/${operation.value}`;
      body.set('expected_version', String(member.value.version));
    }
    if (operation.value === 'store' || operation.value === 'update')
      for (const field of ['name_ar', 'name_en', 'mobile', 'username'] as const)
        body.set(field, form[field]);
    if (operation.value === 'reset') body.set('current_password', form.current_password);
  }
  busy.value = true;
  error.value = '';
  errors.value = {};
  try {
    const result = await submitManagement(url, body);
    if (current !== generation) return;
    form.current_password = '';
    if (!result.ok) {
      errors.value = result.errors ?? {};
      error.value = t('tmError');
      return;
    }
    credentials.value = result.payload.credentials ?? [];
    notice.value = true;
    selected.value = [];
    if (!credentials.value.length) open.value = false;
  } catch {
    if (current === generation) error.value = t('tmError');
  } finally {
    busy.value = false;
  }
}
</script>
<template>
  <Head :title="t('tmTitle')" />
  <DashboardLayout active="team" :title="t('tmTitle')" :admin="management.admin">
    <div class="space-y-6">
      <PageHeader :title="t('tmTitle')" :description="t('tmCopy')"
        ><Button v-if="enabled && canManage" @click="edit('store')"
          ><Plus class="size-4" />{{ t('tmAdd') }}</Button
        ></PageHeader
      >
      <p v-if="notice" role="status" class="rounded-xl bg-success-soft p-3 text-success">
        {{ t('tmDone') }}
      </p>
      <section class="panel flex flex-wrap items-center justify-between gap-4 p-5">
        <div class="max-w-2xl">
          <h2 class="font-semibold">{{ t(enabled ? 'tmEnabled' : 'tmDisabled') }}</h2>
          <p class="mt-2 text-sm leading-relaxed text-muted-foreground">{{ t('tmOptional') }}</p>
        </div>
        <Button
          v-if="management.admin"
          variant="outline"
          :disabled="!canManage"
          @click="edit('settings')"
          >{{ t(enabled ? 'tmDisable' : 'tmEnable') }}</Button
        >
      </section>
      <template v-if="enabled">
        <EmptyState v-if="!members.total" :title="t('tmEmpty')" :description="t('tmEmptyCopy')" />
        <section v-else class="panel overflow-hidden">
          <article
            v-for="row in members.data"
            :key="row.id"
            class="flex flex-wrap items-center justify-between gap-4 border-b p-4 last:border-0 sm:p-5"
          >
            <div class="min-w-0">
              <h2 class="font-semibold">{{ row.name[locale] }}</h2>
              <p class="mt-1 text-sm text-muted-foreground">
                <span dir="ltr">{{ row.username }}</span> · {{ number(row.students_count) }}
                {{ t('students') }} ·
                {{
                  t(row.status === 'active' ? 'active' : row.archived ? 'tmArchive' : 'tmSuspend')
                }}
              </p>
            </div>
            <div v-if="canManage" class="flex flex-wrap gap-1">
              <template v-if="!row.archived"
                ><ActionButton
                  :icon="Pencil"
                  :label="t('tmEdit')"
                  @click="edit('update', row)" /><ActionButton
                  :icon="row.status === 'active' ? Pause : Play"
                  :label="t(row.status === 'active' ? 'tmSuspend' : 'tmActivate')"
                  @click="
                    edit(row.status === 'active' ? 'suspend' : 'reactivate', row)
                  " /><ActionButton
                  :icon="KeyRound"
                  :label="t('tmReset')"
                  @click="edit('reset', row)" /><ActionButton
                  :icon="Archive"
                  :label="t('tmArchive')"
                  @click="edit('archive', row)" /></template
              ><ActionButton
                v-else
                :icon="RotateCcw"
                :label="t('tmRestore')"
                @click="edit('restore', row)"
              />
            </div>
          </article>
          <ServerPagination :page="members" />
        </section>
        <section class="panel space-y-5 p-4 sm:p-6">
          <h2 class="text-lg font-semibold">{{ t('tmStudents') }}</h2>
          <p class="text-sm leading-relaxed text-muted-foreground">{{ t('tmTransferCopy') }}</p>
          <FilterBar @apply="filter">
            <FormField
              id="team-search"
              v-model="search"
              :label="t('tmSearch')"
              class="min-w-0 flex-1"
            />
            <div class="min-w-0">
              <label for="team-filter" class="mb-2 block text-sm">{{ t('tmTeacher') }}</label
              ><select
                id="team-filter"
                v-model="filterTeacher"
                class="min-h-11 w-full min-w-0 rounded-xl border bg-background px-3 py-2 text-sm"
              >
                <option value="">{{ t('tmAllTeachers') }}</option>
                <option v-for="person in teachers" :key="person.id" :value="person.id">
                  {{ person.name[locale] }}
                </option>
              </select>
            </div>
          </FilterBar>
          <div class="divide-y">
            <label
              v-for="student in students.data"
              :key="student.id"
              class="flex min-h-14 cursor-pointer items-center gap-3 py-3"
              ><input
                v-model="selected"
                type="checkbox"
                :value="student.id"
                :aria-label="t('tmSelect') + ': ' + student.name[locale]"
                class="size-4 accent-primary"
              /><span class="min-w-0 flex-1">{{ student.name[locale] }}</span
              ><span class="text-sm text-muted-foreground">{{
                student.teacher_name?.[locale] ?? t('tmUnassigned')
              }}</span></label
            >
          </div>
          <ServerPagination :page="students" />
          <div class="grid gap-3 sm:grid-cols-[minmax(0,1fr)_auto]">
            <select
              v-model="teacher"
              class="min-h-11 rounded-xl border bg-background px-3 py-2 text-sm min-w-0 flex-1"
              :aria-label="t('tmTeacher')"
            >
              <option value="">{{ t('tmSelectTeacher') }}</option>
              <option v-for="person in teachers" :key="person.id" :value="person.id">
                {{ person.name[locale] }}
              </option></select
            ><Button :disabled="!canManage || !selected.length || !teacher" @click="edit('assign')"
              >{{ t('tmTransfer') }} ({{ number(selected.length) }})</Button
            >
          </div>
        </section>
      </template>
    </div>
    <PreviewOverlay v-model:open="open" :title="modalTitle" :description="t('tmRevoke')">
      <StudentCredentials v-if="credentials.length" :credentials="credentials" />
      <form v-else class="space-y-5" @submit.prevent="save">
        <p v-if="member" class="rounded-xl border bg-muted/30 p-3 font-medium">
          {{ member.name[locale] }}
          <span dir="ltr" class="ms-2 text-sm text-muted-foreground">{{ member.username }}</span>
        </p>
        <p v-if="operation === 'assign'" class="rounded-xl border p-3 font-medium">
          {{ teachers.find((person) => person.id === Number(teacher))?.name[locale] }} ·
          {{ number(selected.length) }} {{ t('students') }}
        </p>
        <div
          v-if="error"
          role="alert"
          class="rounded-xl bg-destructive/10 p-3 text-sm text-destructive"
        >
          {{ error }}
          <p v-for="(messages, field) in errors" :key="field">{{ messages.join(' ') }}</p>
        </div>
        <template v-if="operation === 'store' || operation === 'update'"
          ><FormField
            id="member-name"
            v-model="form.name_ar"
            :label="t('tmName')"
            required /><FormField
            id="member-en"
            v-model="form.name_en"
            :label="t('tmEnglish')" /><FormField
            id="member-username"
            v-model="form.username"
            :label="t('authUsername')"
            required /><FormField
            id="member-phone"
            v-model="form.mobile"
            type="tel"
            :label="t('wsPhone')"
            required
        /></template>
        <FormField
          v-if="operation === 'reset'"
          id="team-password"
          v-model="form.current_password"
          type="password"
          :label="t('tmCurrentPassword')"
          required
        />
        <p v-if="operation === 'assign'" class="text-sm leading-relaxed text-muted-foreground">
          {{ t('tmTransferCopy') }}
        </p>
        <label class="flex min-h-11 items-center gap-3"
          ><input
            v-model="form.confirmed"
            type="checkbox"
            class="size-4 accent-primary"
            required
          />{{ t('tmConfirm') }}</label
        ><Button
          type="submit"
          :disabled="busy || !form.confirmed"
          :aria-busy="busy"
          class="w-full"
          >{{ t(busy ? 'loading' : 'tmSave') }}</Button
        >
      </form>
      <InstructorSalaryEditor
        v-if="open && operation === 'update' && member && !credentials.length && canManage"
        :key="member.id"
        :teacher-id="member.id"
        :base="base"
        class="mt-6"
      />
    </PreviewOverlay>
  </DashboardLayout>
</template>
