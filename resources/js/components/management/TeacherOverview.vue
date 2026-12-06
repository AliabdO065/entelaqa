<script setup lang="ts">
import { dateFormatter } from '@/lib/datePresentation';
import { Link } from '@inertiajs/vue3';
import {
  Users,
  Library,
  ClipboardCheck,
  ListTodo,
  ArrowUpRight,
  CalendarDays,
  Globe,
  CheckCheck,
  ArrowRight,
} from '@lucide/vue';
import { usePreferences } from '@/composables/usePreferences';
import type { ManagedWorkspace } from '@/types/management';
import type { StaffDashboard } from '@/types/audit';
import StaffOverview from './StaffOverview.vue';
const props = defineProps<{
  workspace: ManagedWorkspace;
  counts: Record<string, number>;
  summary: StaffDashboard | null;
  base: string;
  timezone: string;
  publicProfileUrl?: string;
}>();
const { t, locale, number } = usePreferences();
const metrics = [
  { key: 'students', label: 'students', icon: Users },
  { key: 'groups', label: 'groups', icon: Library },
  { key: 'assessments', label: 'mgAssessments', icon: ClipboardCheck },
  { key: 'tasks', label: 'tasks', icon: ListTodo },
] as const;
const actions = [
  { path: 'students', title: 'dashStudents', copy: 'dashStudentsCopy', icon: Users },
  { path: 'exams', title: 'dashExams', copy: 'dashExamsCopy', icon: ClipboardCheck },
  { path: 'tasks', title: 'dashTasks', copy: 'dashTasksCopy', icon: ListTodo },
  { path: 'portfolio/settings', title: 'dashPublic', copy: 'dashPublicCopy', icon: Globe },
] as const;
function date(value: string) {
  return dateFormatter(locale.value === 'ar' ? 'ar-EG' : 'en-GB', {
    weekday: 'long',
    day: 'numeric',
    month: 'short',
    hour: 'numeric',
    minute: '2-digit',
    timeZone: props.timezone,
  }).format(new Date(value));
}
</script>
<template>
  <div class="space-y-6" data-testid="teacher-overview">
    <section
      class="relative overflow-hidden rounded-[1.75rem] border border-primary/15 bg-card p-5 sm:p-8"
    >
      <div
        aria-hidden="true"
        class="pointer-events-none absolute -top-24 -end-12 size-72 rounded-full bg-primary/8 blur-3xl"
      />
      <div class="relative flex flex-col justify-between gap-7 lg:flex-row lg:items-center">
        <div class="flex min-w-0 items-start gap-4 sm:gap-5">
          <img
            v-if="workspace.avatar_url"
            :src="workspace.avatar_url"
            :alt="workspace.name_ar"
            class="size-16 shrink-0 rounded-2xl border object-cover shadow-sm sm:size-20"
          />
          <div class="min-w-0">
            <p class="mb-2 text-[10px] font-semibold tracking-widest text-primary-ink">
              {{ t('dashEyebrow') }}
            </p>
            <h1 class="text-2xl leading-relaxed font-semibold sm:text-3xl">
              {{ workspace[locale === 'ar' ? 'name_ar' : 'name_en'] }}
            </h1>
            <p class="mt-2 text-sm leading-relaxed text-muted-foreground">{{ t('dashCopy') }}</p>
          </div>
        </div>
        <div class="flex flex-wrap gap-2">
          <Link
            :href="`${base}/students`"
            class="inline-flex min-h-11 items-center gap-2 rounded-xl bg-primary px-4 text-sm font-semibold text-white shadow-sm transition hover:opacity-90"
            ><Users class="size-4" />{{ t('students') }}</Link
          ><Link
            :href="`${base}/portfolio/settings`"
            class="inline-flex min-h-11 items-center gap-2 rounded-xl border bg-background px-4 text-sm font-medium hover:border-primary/40"
            >{{ t('pfTitle') }}<ArrowUpRight class="size-4 rtl:-rotate-90" /></Link
          ><Link
            v-if="workspace.published"
            :href="publicProfileUrl ?? `/${workspace.slug}`"
            class="inline-flex min-h-11 items-center gap-2 rounded-xl px-3 text-sm font-medium text-primary-ink hover:bg-primary-soft"
            >{{ t('mgViewPublic') }}<Globe class="size-4"
          /></Link>
        </div>
      </div>
    </section>
    <div class="grid grid-cols-2 gap-3 xl:grid-cols-4">
      <Link
        v-for="metric in metrics"
        :key="metric.key"
        :href="`${base}/${metric.key === 'assessments' ? 'exams' : metric.key}`"
        class="group rounded-2xl border bg-card p-4 transition hover:border-primary/30 hover:shadow-sm sm:p-5"
        ><div class="flex items-center justify-between gap-2">
          <span class="grid size-10 place-items-center rounded-xl bg-primary-soft text-primary-ink"
            ><component :is="metric.icon" class="size-[18px]" /></span
          ><ArrowUpRight
            class="size-4 text-muted-foreground/60 transition-transform group-hover:-translate-y-0.5 rtl:-rotate-90"
          />
        </div>
        <p class="numeric-value mt-5 text-3xl font-semibold tracking-tight">
          {{ number(counts[metric.key] ?? 0) }}
        </p>
        <p class="mt-1 text-sm text-muted-foreground">{{ t(metric.label) }}</p></Link
      >
    </div>
    <div class="grid items-stretch gap-4 xl:grid-cols-[1.6fr_1fr]">
      <section class="rounded-2xl border bg-card p-5 sm:p-6">
        <div class="mb-5 flex items-center justify-between gap-3">
          <h2 class="flex items-center gap-2 text-sm font-semibold">
            <CalendarDays class="size-4 text-primary" />{{ t('dashNext') }}
          </h2>
          <Link
            :href="`${base}/sessions`"
            class="text-xs font-medium text-primary-ink hover:underline"
            >{{ t('dashOpen') }}</Link
          >
        </div>
        <template v-if="summary?.lessons[0]"
          ><p class="text-xl leading-relaxed font-semibold">
            {{ summary.lessons[0].title[locale] }}
          </p>
          <p class="mt-2 text-sm text-muted-foreground">{{ summary.lessons[0].group?.[locale] }}</p>
          <div
            class="mt-5 flex flex-wrap items-center justify-between gap-3 rounded-xl bg-background p-3"
          >
            <time :datetime="summary.lessons[0].date" class="text-sm font-medium">{{
              date(summary.lessons[0].date)
            }}</time
            ><Link
              :href="summary.lessons[0].url"
              class="inline-flex items-center gap-2 text-xs font-semibold text-primary-ink"
              >{{ t('dashOpen') }}<ArrowRight class="size-4 rtl:rotate-180"
            /></Link></div
        ></template>
        <p v-else class="py-8 text-sm text-muted-foreground">{{ t('auditNoLessons') }}</p>
      </section>
      <section
        class="relative overflow-hidden rounded-2xl border border-emerald-500/20 bg-emerald-500/5 p-5 sm:p-6"
      >
        <div class="flex items-center gap-2 text-sm font-semibold">
          <CheckCheck class="size-4 text-emerald-600 dark:text-emerald-400" />{{
            t('dashAttendance')
          }}
        </div>
        <p class="numeric-value mt-6 text-4xl font-semibold text-emerald-700 dark:text-emerald-300">
          {{
            summary?.attendance?.rate !== null && summary?.attendance
              ? `${number(Number(summary.attendance.rate), { maximumFractionDigits: 1 })}%`
              : '—'
          }}
        </p>
        <p class="mt-2 text-xs leading-relaxed text-muted-foreground">{{ t('auditAttendance') }}</p>
        <p class="mt-3 text-xs text-muted-foreground">
          {{ number(summary?.attendance?.marked ?? 0) }} {{ t('dashRecords') }}
        </p>
        <p class="mt-3 text-[11px] leading-relaxed text-muted-foreground">
          {{ t('auditAttendanceCopy') }}
        </p>
      </section>
    </div>
    <section>
      <h2 class="mb-3 text-sm font-semibold">{{ t('dashActions') }}</h2>
      <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <Link
          v-for="action in actions"
          :key="action.path"
          :href="`${base}/${action.path}`"
          class="group flex items-start gap-3 rounded-2xl border bg-card p-4 transition hover:border-primary/30"
          ><component :is="action.icon" class="mt-0.5 size-5 shrink-0 text-primary-ink" />
          <div>
            <h3 class="text-sm font-semibold">{{ t(action.title) }}</h3>
            <p class="mt-2 text-xs leading-relaxed text-muted-foreground">{{ t(action.copy) }}</p>
          </div></Link
        >
      </div>
    </section>
    <StaffOverview v-if="summary" :summary="summary" :timezone="timezone" compact />
  </div>
</template>
