<script setup lang="ts">
import { dateFormatter } from '@/lib/datePresentation';
import { computed, ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { GraduationCap, CalendarCheck, ClipboardCheck, BookOpen } from '@lucide/vue';
import StudentLayout from '@/layouts/StudentLayout.vue';
import ProfileAvatar from '@/components/ProfileAvatar.vue';
import PageHeader from '@/components/PageHeader.vue';
import StatCard from '@/components/StatCard.vue';
import LoadingSkeleton from '@/components/LoadingSkeleton.vue';
import StudentQr from '@/components/management/StudentQr.vue';
import ProgressBar from '@/components/management/ProgressBar.vue';
import LearningSection from '@/components/management/LearningSection.vue';
import TaskBadge from '@/components/management/TaskBadge.vue';
import ExamStatus from '@/components/management/ExamStatus.vue';
import { Button } from '@/components/ui/button';
import { usePreferences } from '@/composables/usePreferences';
import type { DashboardData } from '@/types/tasks';
import type { ManagedStudent } from '@/types/students';
import type { ManagementContext } from '@/types/management';
const props = defineProps<{
  student: ManagedStudent;
  dashboard: DashboardData;
  management: ManagementContext;
  timezone: string;
}>();
const { t, locale, number } = usePreferences();
const loading = ref(false),
  error = ref(false);
const attended = computed(
  () => (props.dashboard.attendance.present ?? 0) + (props.dashboard.attendance.late ?? 0),
);
const recorded = computed(() => attended.value + (props.dashboard.attendance.absent ?? 0));
const totalTasks = computed(() =>
  Object.values(props.dashboard.progress).reduce((a, b) => a + (b ?? 0), 0),
);
const cardUrl = computed(() => props.dashboard.qr ?? '');
function date(value: string | null) {
  return value
    ? dateFormatter(locale.value === 'ar' ? 'ar-EG' : 'en-GB', {
        timeZone: props.timezone,
        dateStyle: 'medium',
        timeStyle: 'short',
      }).format(new Date(value))
    : t('tkNoDue');
}
function refresh() {
  error.value = false;
  router.reload({
    only: ['dashboard'],
    onStart: () => (loading.value = true),
    onError: () => (error.value = true),
    onFinish: () => (loading.value = false),
  });
}
</script>
<template>
  <Head :title="t('overview')" /><StudentLayout
    ><div class="space-y-6">
      <PageHeader
        :title="`${t('sdWelcome')}${locale === 'ar' ? '،' : ','} ${student.name[locale]}`"
        :description="t('sdCopy')"
        :eyebrow="student.workspace[locale]"
        ><Button as-child variant="outline"
          ><Link :href="`${management.base}/community`">{{ t('community') }}</Link></Button
        ><Button variant="outline" :disabled="loading" @click="refresh">{{
          t(loading ? 'loading' : 'sdRefresh')
        }}</Button></PageHeader
      >
      <p v-if="error" role="alert" class="rounded-xl bg-danger-soft p-4 text-sm text-destructive">
        {{ t('tkSaveError') }}
      </p>
      <div class="panel flex flex-wrap items-center gap-4 p-5">
        <ProfileAvatar large :name="student.name[locale]" :src="student.photo_url" />
        <div class="min-w-0 flex-1 basis-32">
          <p class="font-semibold">{{ student.name[locale] }}</p>
          <p v-if="student.grade_level" class="mt-1 text-sm text-muted-foreground">
            {{ student.grade_level[locale] }}
          </p>
          <p class="mt-1 break-all text-xs text-muted-foreground" dir="ltr">
            {{ student.username }}
          </p>
        </div>
        <Button as-child variant="outline"
          ><Link :href="`${student.url}/account`">{{ t('sdAccount') }}</Link></Button
        >
      </div>
      <LoadingSkeleton v-if="loading" /><template v-else
        ><div class="grid grid-cols-2 gap-3 xl:grid-cols-4">
          <StatCard
            :label="t('sdAverage')"
            compact
            :value="
              dashboard.average === null
                ? '—'
                : `${number(Number(dashboard.average), { maximumFractionDigits: 2 })}%`
            "
            :hint="
              dashboard.average === null
                ? t('sdNoAverage')
                : `${number(dashboard.graded_count)} · ${t('axResults')}`
            "
            :icon="GraduationCap"
          /><StatCard
            :label="t('sdAttendance')"
            compact
            :value="recorded ? `${number(Math.round((attended / recorded) * 100))}%` : '—'"
            :hint="`${number(recorded)} · ${t('sdRecorded')}`"
            :icon="CalendarCheck"
            tone="success"
          /><StatCard
            :label="t('sdProgress')"
            compact
            :value="`${number(dashboard.progress.done ?? 0)} / ${number(totalTasks)}`"
            :hint="t('sdCompleted')"
            :icon="ClipboardCheck"
          /><StatCard
            :label="t('sdAvailable')"
            compact
            :value="number(dashboard.available_count)"
            :hint="t('sdViewAll')"
            :icon="BookOpen"
          />
        </div>
        <div class="grid items-start gap-5 lg:grid-cols-[1.45fr_1fr]">
          <div class="min-w-0 space-y-5">
            <LearningSection
              :title="t('sdRecent')"
              :description="t('sdRecentCopy')"
              :href="`${student.url}/grades`"
              :empty="!dashboard.grades.length"
              ><div class="divide-y">
                <article
                  v-for="grade in dashboard.grades"
                  :key="grade.id"
                  class="space-y-3 p-5 sm:px-6"
                >
                  <div class="flex flex-wrap items-start justify-between gap-2">
                    <Link :href="grade.url" class="text-sm font-medium text-primary-ink">{{
                      grade.title[locale]
                    }}</Link
                    ><span class="shrink-0 text-sm font-semibold" dir="ltr"
                      >{{ grade.mark }} / {{ grade.maximum }}</span
                    >
                  </div>
                  <ProgressBar
                    v-if="grade.percent !== null"
                    :value="grade.percent"
                    :max="100"
                    :label="grade.title[locale]"
                  />
                  <p class="text-xs text-muted-foreground">{{ date(grade.date) }}</p>
                </article>
              </div></LearningSection
            >
            <p class="px-1 text-xs leading-relaxed text-muted-foreground">
              {{ t('sdAverageCopy') }}
            </p>
            <LearningSection
              :title="t('sdAvailable')"
              :href="`${management.base}/exams`"
              :empty="!dashboard.exams.length"
              ><div class="divide-y">
                <article v-for="exam in dashboard.exams" :key="exam.id" class="p-5 sm:px-6">
                  <Link :href="exam.url" class="text-sm font-semibold text-primary-ink">{{
                    exam.title[locale]
                  }}</Link>
                  <p class="mt-2 text-xs text-muted-foreground">
                    {{ t('axClose') }} · {{ date(exam.date) }}
                  </p>
                </article>
              </div></LearningSection
            ><LearningSection
              :title="t('sdUpcoming')"
              :href="`${management.base}/sessions`"
              :empty="!dashboard.lessons.length"
              ><div class="divide-y">
                <article
                  v-for="lesson in dashboard.lessons"
                  :key="lesson.id"
                  class="space-y-2 p-5 sm:px-6"
                >
                  <h3 class="font-medium">{{ lesson.title[locale] }}</h3>
                  <Button v-if="lesson.join_url" as-child size="sm"
                    ><a :href="lesson.join_url" target="_blank" rel="noopener noreferrer">{{
                      t('acJoinMeeting')
                    }}</a></Button
                  >
                  <p class="text-sm text-primary-ink">{{ date(lesson.date) }}</p>
                  <p class="text-xs text-muted-foreground">
                    {{ lesson.group[locale]
                    }}<template v-if="lesson.location"> · {{ lesson.location }}</template>
                  </p>
                </article>
              </div></LearningSection
            ><LearningSection
              :title="t('sdHistory')"
              :href="`${management.base}/exams`"
              :empty="!dashboard.history.length"
              ><div class="divide-y">
                <article
                  v-for="attempt in dashboard.history"
                  :key="attempt.id"
                  class="flex flex-wrap items-center justify-between gap-3 p-5 sm:px-6"
                >
                  <Link :href="attempt.url" class="text-sm font-medium text-primary-ink"
                    >{{ attempt.title[locale] }} · {{ number(attempt.number) }}</Link
                  ><ExamStatus :status="attempt.status" />
                </article></div
            ></LearningSection>
          </div>
          <div class="min-w-0 space-y-5">
            <LearningSection :title="t('tkCurrent')" :href="`${management.base}/tasks`"
              ><div class="space-y-3 border-b p-5">
                <div class="flex justify-between text-xs">
                  <span>{{ t('sdCompleted') }}</span
                  ><span
                    >{{ number(dashboard.progress.done ?? 0) }} / {{ number(totalTasks) }}</span
                  >
                </div>
                <ProgressBar
                  :value="dashboard.progress.done ?? 0"
                  :max="totalTasks"
                  :label="t('sdProgress')"
                />
              </div>
              <p v-if="!dashboard.tasks.length" class="p-5 text-sm text-muted-foreground">
                {{ t('sdEmpty') }}
              </p>
              <div v-else class="divide-y">
                <article v-for="task in dashboard.tasks" :key="task.id" class="space-y-3 p-5">
                  <Link :href="task.url" class="font-medium text-primary-ink">{{
                    task.title[locale]
                  }}</Link>
                  <div class="flex flex-wrap gap-2">
                    <TaskBadge :value="task.status" /><TaskBadge :value="task.priority" />
                  </div>
                  <p class="text-xs text-muted-foreground">{{ date(task.date) }}</p>
                </article>
              </div></LearningSection
            ><LearningSection :title="t('sdAttendance')" :href="`${student.url}/attendance`"
              ><dl class="grid grid-cols-2 gap-4 p-5">
                <div
                  v-for="(label, status) in {
                    present: 'atPresent',
                    late: 'atLate',
                    absent: 'atAbsent',
                    excused: 'atExcused',
                  } as const"
                  :key="status"
                >
                  <dt class="text-xs text-muted-foreground">{{ t(label) }}</dt>
                  <dd class="mt-1 text-xl font-semibold">
                    {{ number(dashboard.attendance[status] ?? 0) }}
                  </dd>
                </div>
              </dl>
              <p class="px-5 pb-5 text-xs leading-relaxed text-muted-foreground">
                {{ t('sdAttendanceCopy') }}
              </p></LearningSection
            ><LearningSection :title="t('sdQr')" :href="student.card_url"
              ><div class="flex flex-col items-center gap-4 p-5 text-center">
                <StudentQr v-if="cardUrl" :value="cardUrl" :label="t('atCard')" />
                <p class="text-sm text-muted-foreground">{{ t('sdQrCopy') }}</p>
                <p class="text-xs leading-relaxed text-muted-foreground">{{ t('atCardNotice') }}</p>
              </div></LearningSection
            >
            <div class="panel space-y-3 p-5">
              <Link
                :href="`${student.url}/account`"
                class="flex min-h-11 items-center text-sm font-medium text-primary-ink"
                >{{ t('sdAccount') }}</Link
              ><Link
                :href="`${management.base}/change-password`"
                class="flex min-h-11 items-center text-sm font-medium text-primary-ink"
                >{{ t('authPasswordTitle') }}</Link
              >
            </div>
          </div>
        </div></template
      >
    </div></StudentLayout
  >
</template>
