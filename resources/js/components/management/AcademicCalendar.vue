<script setup lang="ts">
import { calendarDate, dateFormatter } from '@/lib/datePresentation';
import { CalendarDays } from '@lucide/vue';
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import { usePreferences } from '@/composables/usePreferences';
const props = withDefaults(
  defineProps<{
    month: string;
    days: { date: string; count: number }[];
    base: string;
    selected?: string;
    timezone?: string;
  }>(),
  { timezone: 'Africa/Cairo', selected: undefined },
);
const { locale, t, number } = usePreferences();
const leading = computed(() => (new Date(`${props.month}-01T12:00:00Z`).getUTCDay() + 1) % 7);
const total = computed(() => props.days.reduce((sum, day) => sum + day.count, 0));
const trailing = computed(() => (7 - ((leading.value + props.days.length) % 7)) % 7);
const today = computed(() => {
  const parts = new Intl.DateTimeFormat('en-CA', {
    timeZone: props.timezone,
    year: 'numeric',
    month: '2-digit',
    day: '2-digit',
  }).formatToParts(new Date());
  return ['year', 'month', 'day']
    .map((key) => parts.find((part) => part.type === key)?.value)
    .join('-');
});
const monthLabel = computed(() =>
  dateFormatter(locale.value, { month: 'long', year: 'numeric', timeZone: 'UTC' }).format(
    new Date(`${props.month}-01T12:00:00Z`),
  ),
);
const labels = computed(() =>
  Array.from({ length: 7 }, (_, i) =>
    dateFormatter(locale.value === 'ar' ? 'ar-EG' : 'en-GB', {
      weekday: 'short',
      timeZone: 'UTC',
    }).format(new Date(Date.UTC(2026, 0, 3 + i))),
  ),
);
</script>
<template>
  <section
    class="panel overflow-hidden p-3 sm:p-5"
    :aria-label="t('acCalendar')"
    data-testid="academic-calendar"
  >
    <div
      class="mb-4 flex flex-wrap items-center justify-between gap-3 rounded-2xl bg-primary/5 p-4"
    >
      <div class="flex min-w-0 items-center gap-3">
        <CalendarDays class="size-5 shrink-0 text-primary-ink" aria-hidden="true" />
        <h2 class="font-semibold">{{ monthLabel }}</h2>
      </div>
      <span class="text-xs text-muted-foreground"
        >{{ t('dtMonthLessons') }} <b class="ms-2 text-primary-ink">{{ number(total) }}</b></span
      >
    </div>
    <div class="grid grid-cols-7">
      <span
        v-for="label in labels"
        :key="label"
        class="py-3 text-center text-[11px] font-medium text-muted-foreground sm:text-sm"
        >{{ label }}</span
      >
    </div>
    <div class="grid grid-cols-7 gap-1 sm:gap-2">
      <span
        v-for="i in leading"
        :key="`blank-${i}`"
        class="rounded-xl bg-muted/25"
        aria-hidden="true"
      /><Link
        v-for="day in days"
        :key="day.date"
        :href="`${base}/sessions?view=calendar&month=${month}&day=${day.date}`"
        :aria-label="`${calendarDate(day.date, locale)}: ${number(day.count)} ${t('acLessons')}${day.date === today ? ' · ' + t('dtToday') : ''}`"
        :title="calendarDate(day.date, locale)"
        view-transition
        preserve-scroll
        :aria-current="selected === day.date ? 'date' : undefined"
        :class="[
          'group flex min-h-20 min-w-0 flex-col items-center justify-start gap-1 rounded-xl border border-transparent p-1.5 text-sm transition-colors hover:border-primary/40 hover:bg-primary/5 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring sm:min-h-28 sm:p-3',
          selected === day.date ? 'border-primary bg-primary-soft text-primary-ink' : 'bg-card',
          day.date === today && selected !== day.date ? 'border-primary/30 bg-primary/5' : '',
        ]"
        ><span
          :class="[
            'flex size-7 items-center justify-center rounded-full font-semibold sm:size-8',
            day.date === today ? 'bg-primary text-primary-foreground' : '',
          ]"
          >{{ Number(day.date.slice(-2)) }}</span
        >
        <span
          v-if="day.count"
          class="mt-1 rounded-full bg-primary-soft px-1.5 text-[10px] text-primary-ink sm:text-xs"
          >{{ number(day.count)
          }}<span class="ms-1 hidden sm:inline">{{ t('acLessons') }}</span></span
        ></Link
      ><span
        v-for="i in trailing"
        :key="`end-${i}`"
        class="rounded-xl bg-muted/25"
        aria-hidden="true"
      />
    </div>
  </section>
</template>
