<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { Award, BookOpenCheck, CalendarClock, Flame, Layers, Timer } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import EmptyState from '@/components/EmptyState.vue';
import StudyWeek from '@/components/study/StudyWeek.vue';
import { usePreferences } from '@/composables/usePreferences';
import { calendarDate } from '@/lib/datePresentation';
import type { TranslationKey } from '@/i18n/dictionary';
import type { StudyDayMinutes, StudyItem, StudyProgress, StudyTool } from '@/types/study';
const props = defineProps<{
  base: string;
  tools: StudyTool[];
  progress: StudyProgress;
  agenda?: StudyItem[];
  nextExam?: StudyItem | null;
  dueCards?: number;
  week?: StudyDayMinutes[];
}>();
const { t, number, locale } = usePreferences();
const hours = (minutes: number) =>
  minutes >= 60
    ? t('sdHours').replace(':count', number(minutes / 60, { maximumFractionDigits: 1 }))
    : t('sdMinutes').replace(':count', number(minutes));
function toggle(item: StudyItem) {
  router.post(
    `${props.base}/item-toggle`,
    { id: item.id },
    { preserveScroll: true, preserveState: true },
  );
}
</script>
<template>
  <div class="space-y-6">
    <section class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
      <article class="panel flex items-center gap-4 p-5">
        <span
          :class="[
            'flex size-12 shrink-0 items-center justify-center rounded-2xl',
            progress.studied_today
              ? 'bg-warning-soft text-warning'
              : 'bg-muted text-muted-foreground',
          ]"
          ><Flame class="size-6" aria-hidden="true"
        /></span>
        <div class="min-w-0">
          <p class="text-sm text-muted-foreground">{{ t('sdStreak') }}</p>
          <p class="text-2xl font-semibold">
            <bdi>{{ number(progress.streak) }}</bdi>
          </p>
          <p class="text-xs text-muted-foreground">
            {{ t('sdLongest').replace(':count', number(progress.longest)) }}
          </p>
        </div>
      </article>
      <article v-if="tools.includes('focus')" class="panel flex items-center gap-4 p-5">
        <span
          class="flex size-12 shrink-0 items-center justify-center rounded-2xl bg-primary-soft text-primary-ink"
          ><Timer class="size-6" aria-hidden="true"
        /></span>
        <div>
          <p class="text-sm text-muted-foreground">{{ t('sdTotalFocus') }}</p>
          <p class="text-2xl font-semibold">{{ hours(progress.total_minutes) }}</p>
        </div>
      </article>
      <article v-if="tools.includes('cards')" class="panel flex items-center gap-4 p-5">
        <span
          class="flex size-12 shrink-0 items-center justify-center rounded-2xl bg-success-soft text-success"
          ><Layers class="size-6" aria-hidden="true"
        /></span>
        <div class="min-w-0 flex-1">
          <p class="text-sm text-muted-foreground">{{ t('sdDueCards') }}</p>
          <p class="text-2xl font-semibold">
            <bdi>{{ number(dueCards ?? 0) }}</bdi>
          </p>
        </div>
        <Button v-if="dueCards" as-child size="sm"
          ><Link :href="`${base}/cards`">{{ t('sdReviewNow') }}</Link></Button
        >
      </article>
      <article v-if="tools.includes('planner')" class="panel flex items-center gap-4 p-5">
        <span
          class="flex size-12 shrink-0 items-center justify-center rounded-2xl bg-primary-soft text-primary-ink"
          ><BookOpenCheck class="size-6" aria-hidden="true"
        /></span>
        <div>
          <p class="text-sm text-muted-foreground">{{ t('sdDone') }}</p>
          <p class="text-2xl font-semibold">
            <bdi>{{ number(progress.done) }}</bdi>
          </p>
        </div>
      </article>
    </section>
    <p
      role="status"
      :class="[
        'rounded-2xl p-4 text-sm',
        progress.studied_today
          ? 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-300'
          : 'bg-muted text-muted-foreground',
      ]"
    >
      {{ progress.studied_today ? t('sdStudiedToday') : t('sdNotYet') }}
    </p>
    <div class="grid gap-6 lg:grid-cols-2">
      <section v-if="tools.includes('planner')" class="panel p-5">
        <div class="mb-3 flex items-center justify-between gap-3">
          <h2 class="font-semibold">{{ t('sdAgenda') }}</h2>
          <Link :href="`${base}/planner`" class="text-sm text-primary-ink underline">{{
            t('sdPlanner')
          }}</Link>
        </div>
        <div
          v-if="nextExam"
          class="mb-4 flex items-center gap-3 rounded-2xl bg-warning-soft p-4 text-warning"
        >
          <CalendarClock class="size-5 shrink-0" aria-hidden="true" />
          <div class="min-w-0 flex-1">
            <p class="text-xs">{{ t('sdNextExam') }}</p>
            <p class="truncate font-semibold">{{ nextExam.title }}</p>
            <p v-if="nextExam.due_on" class="text-xs">
              {{ calendarDate(nextExam.due_on, locale) }}
            </p>
          </div>
          <span class="text-lg font-bold">{{
            nextExam.days
              ? t('sdDaysLeft').replace(':count', number(nextExam.days))
              : t('sdExamToday')
          }}</span>
        </div>
        <ul v-if="agenda?.length" class="space-y-2">
          <li v-for="item in agenda" :key="item.id">
            <label class="flex min-h-11 items-center gap-3 rounded-xl border px-3 py-2"
              ><input
                type="checkbox"
                class="size-4 accent-primary"
                :checked="item.done"
                :aria-label="t('sdMarkDone')"
                @change="toggle(item)"
              /><span class="min-w-0 flex-1 truncate">{{ item.title }}</span
              ><span v-if="item.subject" class="text-xs text-muted-foreground">{{
                item.subject
              }}</span></label
            >
          </li>
        </ul>
        <p v-else class="text-sm text-muted-foreground">{{ t('sdAgendaEmpty') }}</p>
      </section>
      <StudyWeek v-if="week" :week="week" />
    </div>
    <section class="panel p-5">
      <h2 class="mb-4 flex items-center gap-2 font-semibold">
        <Award class="size-5" aria-hidden="true" />{{ t('sdBadges') }}
      </h2>
      <ul
        v-if="progress.badges.length"
        class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6"
      >
        <li
          v-for="badge in progress.badges"
          :key="badge.key"
          :class="[
            'flex flex-col items-center gap-2 rounded-2xl border p-3 text-center text-xs',
            badge.earned ? 'border-primary/40 bg-primary-soft text-primary-ink' : 'opacity-50',
          ]"
        >
          <Award class="size-6" aria-hidden="true" />{{
            t(('sdBadge_' + badge.key) as TranslationKey)
          }}
          <span class="sr-only">{{ badge.earned ? '✓' : '' }}</span>
        </li>
      </ul>
      <EmptyState v-else :title="t('sdBadges')" :description="t('sdNotYet')" />
    </section>
  </div>
</template>
