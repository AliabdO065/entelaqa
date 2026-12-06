<script setup lang="ts">
import { dateFormatter } from '@/lib/datePresentation';
import { Link } from '@inertiajs/vue3';
import { usePreferences } from '@/composables/usePreferences';
import LearningSection from './LearningSection.vue';
import type { StaffDashboard } from '@/types/audit';
import type { TranslationKey } from '@/i18n/dictionary';
withDefaults(defineProps<{ summary: StaffDashboard; timezone?: string; compact?: boolean }>(), {
  timezone: 'Africa/Cairo',
});
const { t, locale, number } = usePreferences();
const categories: Record<string, TranslationKey> = {
  student: 'auditStudent',
  workspace: 'auditWorkspace',
  assessment: 'auditAssessment',
  attendance: 'auditAttendanceEvent',
  academic: 'auditAcademic',
  task: 'auditTask',
  account: 'auditAccount',
  inquiry: 'auditInquiry',
  site_settings: 'auditSettings',
  system: 'auditSystem',
};
function date(value: string, timezone: string) {
  return dateFormatter(locale.value === 'ar' ? 'ar-EG' : 'en-GB', {
    dateStyle: 'medium',
    timeStyle: 'short',
    timeZone: timezone,
  }).format(new Date(value));
}
</script>
<template>
  <div class="grid min-w-0 gap-5 lg:grid-cols-2" data-testid="staff-overview">
    <LearningSection
      v-if="summary.attendance && !compact"
      :title="t('auditAttendance')"
      :description="t('auditAttendanceCopy')"
    >
      <div class="p-6">
        <p
          v-if="summary.attendance.rate !== null"
          class="numeric-value text-4xl font-semibold text-primary-ink"
        >
          {{ number(Number(summary.attendance.rate), { maximumFractionDigits: 2 }) }}%
        </p>
        <p v-else class="text-sm text-muted-foreground">{{ t('auditNoAttendance') }}</p>
      </div>
    </LearningSection>
    <LearningSection v-if="summary.attendance && !compact" :title="t('auditUpcoming')">
      <ul v-if="summary.lessons.length" class="divide-y">
        <li v-for="lesson in summary.lessons" :key="lesson.id" class="space-y-1 p-5">
          <Link :href="lesson.url" class="text-sm font-semibold break-words text-primary-ink">{{
            lesson.title[locale]
          }}</Link>
          <p class="text-xs text-muted-foreground">
            {{ lesson.group?.[locale] }} · {{ date(lesson.date, timezone) }}
          </p>
        </li>
      </ul>
      <p v-else class="p-6 text-sm text-muted-foreground">{{ t('auditNoLessons') }}</p>
    </LearningSection>
    <LearningSection v-if="summary.attendance" :title="t('auditGrades')">
      <ul v-if="summary.grades.length" class="divide-y">
        <li
          v-for="grade in summary.grades"
          :key="grade.id"
          class="flex flex-wrap items-center justify-between gap-3 p-5"
        >
          <div class="min-w-0">
            <Link :href="grade.url" class="text-sm font-semibold break-words text-primary-ink">{{
              grade.title[locale]
            }}</Link>
            <p class="text-xs text-muted-foreground">
              {{ grade.name?.[locale] }} ·
              {{ t(grade.published ? 'auditPublished' : 'auditHidden') }}
            </p>
          </div>
          <span class="numeric-value text-sm font-semibold"
            >{{ number(Number(grade.mark)) }} / {{ number(Number(grade.maximum)) }}</span
          >
        </li>
      </ul>
      <p v-else class="p-6 text-sm text-muted-foreground">{{ t('auditNoGrades') }}</p>
    </LearningSection>
    <LearningSection :title="t('auditRecent')" :class="!summary.attendance && 'lg:col-span-2'">
      <ul v-if="summary.activity.length" class="divide-y">
        <li
          v-for="event in summary.activity"
          :key="event.id"
          class="flex flex-wrap items-start justify-between gap-3 p-5"
        >
          <Link :href="event.url" class="min-w-0 text-sm font-medium text-primary-ink"
            >{{ t(categories[event.category] ?? 'auditOther')
            }}<span v-if="event.workspace" class="mt-1 block text-xs text-muted-foreground">{{
              event.workspace[locale]
            }}</span></Link
          ><time :datetime="event.date" class="text-xs text-muted-foreground">{{
            date(event.date, timezone)
          }}</time>
        </li>
      </ul>
      <p v-else class="p-6 text-sm text-muted-foreground">{{ t('auditEmpty') }}</p>
    </LearningSection>
  </div>
</template>
