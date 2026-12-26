<script setup lang="ts">
import { dateFormatter } from '@/lib/datePresentation';
import { Pencil, UserRound } from '@lucide/vue';
import { submitManagement } from '@/lib/management';
import ActionButton from '@/components/ActionButton.vue';
import { computed, ref } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import DashboardLayout from '@/layouts/DashboardLayout.vue';
import StudentLayout from '@/layouts/StudentLayout.vue';
import PageHeader from '@/components/PageHeader.vue';
import CopyButton from '@/components/CopyButton.vue';
import EmptyState from '@/components/EmptyState.vue';
import StudentEditor from '@/components/management/StudentEditor.vue';
import StudentOperations from '@/components/management/StudentOperations.vue';
import ServerPagination from '@/components/management/ServerPagination.vue';
import { Button } from '@/components/ui/button';
import { usePreferences } from '@/composables/usePreferences';
import type {
  ManagedStudent,
  StudentOptions,
  StudentSection,
  StudentTimeline,
} from '@/types/students';
import type { ServerPage, ManagementContext } from '@/types/management';
import type { TranslationKey } from '@/i18n/dictionary';
const props = defineProps<{
  student: ManagedStudent;
  section: StudentSection;
  records: ServerPage<StudentTimeline> | null;
  staff: boolean;
  canManage: boolean;
  options: StudentOptions | null;
  management: ManagementContext;
  timezone?: string;
}>();
const { t, locale } = usePreferences();
const page = usePage<{ workspaceRole?: string | null }>();
const canDelete = computed(() => props.canManage && page.props.workspaceRole !== 'instructor');
const statusKeys: Record<string, TranslationKey> = {
  present: 'authPresent',
  late: 'authLate',
  absent: 'authAbsent',
  excused: 'authExcused',
  draft: 'stDraft',
  scheduled: 'stScheduled',
  open: 'stOpen',
  closed: 'stClosed',
  archived: 'stArchived',
  in_progress: 'stInProgress',
  submitted: 'stSubmitted',
  expired: 'stExpired',
  graded: 'stGraded',
};
// Opens (or reuses) this student's one-to-one class, then goes to it to add lessons.
const privateBusy = ref(false),
  privateError = ref('');
async function openPrivateClass() {
  if (!props.student.private_class_url) return;
  privateBusy.value = true;
  privateError.value = '';
  const body = new FormData();
  body.append('student_profile_id', String(props.student.id));
  const result = await submitManagement(props.student.private_class_url, body);
  privateBusy.value = false;
  if (!result.ok || !result.payload?.id) {
    privateError.value = Object.values(result.errors ?? {}).flat()[0] ?? t('acError');
    return;
  }
  router.visit(props.student.private_class_url.replace(/\/private$/, `/${result.payload.id}`));
}
const editorOpen = ref(false),
  operationOpen = ref(false),
  action = ref<'archive' | 'restore' | 'groups' | 'reset' | 'delete'>('reset');
const tabs: StudentSection[] = [
  'overview',
  'grades',
  'exams',
  'attendance',
  'schedule',
  'tasks',
  'account',
];
const base = computed(() => props.student.manage_url?.replace(/\/\d+$/, '') ?? '');
function label(section: StudentSection) {
  return t(section === 'account' ? 'stAccount' : section);
}
function operate(value: typeof action.value) {
  action.value = value;
  operationOpen.value = true;
}
function date(value: string | null) {
  return value
    ? dateFormatter(locale.value === 'ar' ? 'ar-EG' : 'en-GB', {
        dateStyle: 'medium',
        timeZone: props.timezone ?? 'Africa/Cairo',
      }).format(new Date(value))
    : '—';
}
</script>
<template>
  <Head :title="student.name[locale]" />
  <component
    :is="staff ? DashboardLayout : StudentLayout"
    :admin="management.admin"
    active="students"
    :title="t('students')"
  >
    <div class="space-y-6">
      <PageHeader
        :title="student.name[locale]"
        :description="t('stOverviewCopy')"
        :eyebrow="student.workspace[locale]"
      >
        <Link
          :href="student.card_url"
          class="inline-flex min-h-11 items-center rounded-xl border px-3 text-sm text-primary-ink"
          >{{ t('atCard') }}</Link
        >
        <ActionButton
          v-if="canManage && !student.archived"
          :icon="Pencil"
          :label="t('stEdit')"
          @click="editorOpen = true"
        />
        <ActionButton
          v-if="canManage && !student.archived && student.private_class_url"
          :icon="UserRound"
          :label="t('asPrivateOpen')"
          :disabled="privateBusy"
          @click="openPrivateClass"
        />
      </PageHeader>
      <p v-if="privateError" role="alert" class="text-sm text-destructive">{{ privateError }}</p>
      <div v-if="student.archived" class="rounded-2xl border bg-muted p-4 text-sm">
        {{ t('stArchived') }}
      </div>
      <nav v-if="staff" class="smooth-tabs" :aria-label="t('navigation')">
        <Link
          v-for="tab in tabs"
          :key="tab"
          view-transition
          preserve-scroll
          :href="`${student.url}/${tab}`"
          :aria-current="tab === section ? 'page' : undefined"
          :class="[
            'flex min-h-11 shrink-0 items-center rounded-xl px-4 text-sm font-medium',
            tab === section
              ? 'bg-primary-soft text-primary-ink'
              : 'text-muted-foreground hover:bg-muted',
          ]"
          >{{ label(tab) }}</Link
        >
      </nav>
      <div v-if="section === 'overview'" class="grid gap-5 md:grid-cols-[1fr_1.6fr]">
        <section class="panel space-y-4 p-6">
          <img
            v-if="student.photo_url"
            :src="student.photo_url"
            :alt="student.name[locale]"
            class="size-20 rounded-2xl object-cover"
          /><span
            v-else
            class="flex size-20 items-center justify-center rounded-2xl bg-primary-soft text-2xl font-semibold text-primary-ink"
            >{{ student.name[locale].slice(0, 2) }}</span
          >
          <h2 class="text-xl font-semibold">{{ student.name[locale] }}</h2>
          <p class="text-sm text-muted-foreground">
            {{ student.biography || t('stOverviewCopy') }}
          </p>
          <p class="text-sm">{{ student.grade_level?.[locale] || '—' }}</p>
          <p class="text-xs text-muted-foreground">
            {{ t('stJoined') }} · {{ date(student.created_at) }}
          </p>
        </section>
        <section class="panel space-y-5 p-6">
          <h2 class="text-lg font-semibold">{{ t('stGroups') }}</h2>
          <div
            v-for="group in student.groups"
            :key="group.id"
            class="rounded-xl border p-4 text-sm"
          >
            {{ group.name[locale] }}
          </div>
          <p v-if="!student.groups.length" class="text-sm text-muted-foreground">
            {{ t('stEmptyRecords') }}
          </p>
          <p class="rounded-xl bg-primary-soft p-4 text-sm leading-relaxed text-primary-ink">
            {{ t('stPublished') }}
          </p>
        </section>
      </div>
      <section v-else-if="section === 'account'" class="panel space-y-5 p-5 sm:p-7">
        <h2 class="text-lg font-semibold">{{ t('stAccount') }}</h2>
        <dl class="grid gap-5 sm:grid-cols-2">
          <div>
            <dt class="text-xs text-muted-foreground">{{ t('wsPhone') }}</dt>
            <dd dir="ltr" class="mt-1 flex items-center gap-2 text-start text-sm">
              <span>{{ student.mobile || '—' }}</span
              ><CopyButton v-if="student.mobile" :value="student.mobile" />
            </dd>
          </div>
          <div>
            <dt class="text-xs text-muted-foreground">{{ t('authUsername') }}</dt>
            <dd dir="ltr" class="mt-1 flex items-center gap-2 text-start text-sm">
              <span class="break-all">{{ student.username }}</span
              ><CopyButton :value="student.username" />
            </dd>
          </div>
          <div>
            <dt class="text-xs text-muted-foreground">{{ t('stPublicLink') }}</dt>
            <dd v-if="student.portfolio_url" class="mt-1 flex items-center gap-2 text-sm" dir="ltr">
              <a
                v-if="student.portfolio_published"
                :href="student.portfolio_url"
                target="_blank"
                rel="noopener"
                class="break-all text-primary-ink"
                >{{ student.portfolio_url }}</a
              ><span v-else class="break-all">{{ student.portfolio_url }}</span
              ><CopyButton :value="student.portfolio_url" absolute />
            </dd>
            <dd v-else class="mt-2 text-sm text-muted-foreground">{{ t('stPortfolioMissing') }}</dd>
            <dd
              v-if="student.portfolio_url && !student.portfolio_published"
              class="mt-2 text-xs leading-relaxed text-muted-foreground"
            >
              {{ t('stPortfolioUnpublished') }}
            </dd>
          </div>
          <div>
            <dt class="text-xs text-muted-foreground">{{ t('filterStatus') }}</dt>
            <dd class="mt-1 text-sm">
              {{
                t(
                  student.status === 'active'
                    ? 'stActive'
                    : student.status === 'archived'
                      ? 'stArchived'
                      : 'stSuspended',
                )
              }}
            </dd>
          </div>
          <div>
            <dt class="text-xs text-muted-foreground">{{ t('stPasswordStatus') }}</dt>
            <dd class="mt-1 text-sm">
              {{ t(student.must_change_password ? 'stTemporary' : 'stPermanent') }}
            </dd>
          </div>
        </dl>
        <template v-if="staff"
          ><div class="grid gap-5 rounded-xl border p-4 sm:grid-cols-2">
            <div>
              <p class="text-xs text-muted-foreground">{{ t('stGuardian') }}</p>
              <p class="mt-1 text-sm">{{ student.guardian_name || '—' }}</p>
            </div>
            <div>
              <p class="text-xs text-muted-foreground">{{ t('stGuardianMobile') }}</p>
              <p class="mt-1 text-start text-sm" dir="ltr">{{ student.guardian_mobile || '—' }}</p>
            </div>
            <div class="sm:col-span-2">
              <p class="text-xs text-muted-foreground">{{ t('stNotes') }}</p>
              <p class="mt-1 whitespace-pre-wrap text-sm">{{ student.teacher_notes || '—' }}</p>
            </div>
          </div>
          <div v-if="canManage" class="flex flex-wrap gap-2">
            <Button v-if="!student.archived" @click="operate('reset')">{{ t('stReset') }}</Button
            ><Button v-if="student.archived" variant="outline" @click="operate('restore')">{{
              t('stRestore')
            }}</Button
            ><Button v-if="canDelete" variant="destructive" @click="operate('delete')">{{
              t('stDelete')
            }}</Button>
          </div></template
        >
        <Link
          v-else
          :href="`${management.base}/change-password`"
          class="inline-flex min-h-11 items-center rounded-xl bg-primary px-4 text-sm font-medium text-primary-foreground"
          >{{ t('authPasswordTitle') }}</Link
        >
      </section>
      <section v-else class="panel overflow-hidden">
        <EmptyState
          v-if="!records?.data.length"
          :title="label(section)"
          :description="t('stEmptyRecords')"
        />
        <div v-else class="divide-y">
          <article
            v-for="record in records.data"
            :key="record.id"
            class="flex flex-wrap items-center justify-between gap-4 p-5"
          >
            <div>
              <h2 class="font-medium">
                <Link v-if="record.url" :href="record.url" class="text-primary-ink">{{
                  record.title[locale]
                }}</Link
                ><template v-else>{{ record.title[locale] }}</template>
              </h2>
              <p class="mt-1 text-xs text-muted-foreground">{{ date(record.date) }}</p>
            </div>
            <p v-if="record.value" dir="ltr" class="font-semibold text-primary-ink">
              {{ record.value }}
            </p>
            <Button v-if="record.join_url" as-child size="sm"
              ><a :href="record.join_url" target="_blank" rel="noopener noreferrer">{{
                t('acJoinMeeting')
              }}</a></Button
            >
            <span v-if="record.status" class="rounded-lg bg-muted px-3 py-1 text-xs">{{
              t(statusKeys[record.status] ?? 'exams')
            }}</span>
          </article>
        </div>
        <ServerPagination v-if="records" :page="records" />
      </section>
      <template v-if="canManage && options"
        ><StudentEditor
          v-model:open="editorOpen"
          :student="student"
          :base="base"
          :options="options" /><StudentOperations
          v-model:open="operationOpen"
          :base="base"
          :ids="[student.id]"
          :action="action"
          :options="options"
          :after-delete="base"
      /></template>
    </div>
  </component>
</template>
