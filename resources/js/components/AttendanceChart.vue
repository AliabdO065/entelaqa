<script setup lang="ts">
import { TrendingUp } from '@lucide/vue';
import { usePreferences } from '@/composables/usePreferences';
import { useDemoData } from '@/composables/useDemoData';
const { t, number } = usePreferences();
const { percent } = useDemoData();
const days = ['sat', 'sun', 'mon', 'tue', 'wed', 'thu'] as const;
const values = [88, 94, 91, 97, 93, 95];
</script>
<template>
  <section class="panel flex flex-col p-5 sm:p-6">
    <div class="flex items-start justify-between gap-3">
      <div>
        <h2 class="font-semibold">{{ t('weeklyAttendance') }}</h2>
        <p class="mt-1 text-xs text-muted-foreground">{{ t('attendanceDescription') }}</p>
      </div>
      <span class="rounded-lg border px-2 py-1 text-[10px] text-muted-foreground">{{
        t('week')
      }}</span>
    </div>
    <div class="mt-5 flex items-end gap-3">
      <p class="text-3xl font-semibold tracking-tight tabular-nums">{{ percent(93) }}</p>
      <span
        class="mb-1 inline-flex items-center gap-1 rounded-md bg-success-soft px-1.5 py-0.5 text-[10px] font-medium text-success"
        ><TrendingUp class="size-3" aria-hidden="true" />{{ number(3.2) }}%</span
      >
    </div>
    <p class="mt-1 text-xs text-muted-foreground">{{ t('attendanceAverage') }}</p>
    <div
      class="relative mt-7 flex min-h-[150px] flex-1 items-end justify-between gap-3 border-b px-1"
    >
      <div
        v-for="(day, i) in days"
        :key="day"
        class="z-10 flex h-[150px] flex-1 flex-col items-center justify-end"
      >
        <span class="mb-2 text-[10px] text-muted-foreground">{{ percent(values[i] ?? 0) }}</span>
        <div
          :style="{ height: `${(values[i] ?? 0) * 1.05}px` }"
          :class="[
            'w-full max-w-9 rounded-t-md',
            i === 3 ? 'bg-primary' : 'bg-primary/80 dark:bg-primary/90',
          ]"
          :aria-label="`${t(day)}: ${percent(values[i] ?? 0)}`"
        />
      </div>
      <div
        class="pointer-events-none absolute inset-0 flex flex-col justify-around pb-2"
        aria-hidden="true"
      >
        <span v-for="line in 3" :key="line" class="w-full border-t border-dashed" />
      </div>
    </div>
    <div class="mt-2.5 flex justify-between gap-3 px-1">
      <span
        v-for="day in days"
        :key="day"
        class="flex-1 text-center text-[10px] text-muted-foreground"
        >{{ t(day) }}</span
      >
    </div>
  </section>
</template>
