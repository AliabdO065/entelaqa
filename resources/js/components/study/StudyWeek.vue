<script setup lang="ts">
import { computed } from 'vue';
import { dateFormatter } from '@/lib/datePresentation';
import { usePreferences } from '@/composables/usePreferences';
import type { StudyDayMinutes } from '@/types/study';
const props = defineProps<{ week: StudyDayMinutes[] }>();
const { t, locale, number } = usePreferences();
const peak = computed(() => Math.max(30, ...props.week.map((row) => row.minutes)));
const label = (day: string) =>
  dateFormatter(locale.value, { weekday: 'short', timeZone: 'UTC' }).format(
    new Date(day + 'T12:00:00Z'),
  );
</script>
<template>
  <section class="panel p-5">
    <h2 class="mb-4 font-semibold">{{ t('sdWeek') }}</h2>
    <ol class="flex h-36 items-end gap-2" :aria-label="t('sdWeek')">
      <li
        v-for="row in week"
        :key="row.day"
        class="flex h-full min-w-0 flex-1 flex-col items-center justify-end gap-1"
      >
        <span class="text-[0.7rem] text-muted-foreground"
          ><bdi>{{ number(row.minutes) }}</bdi></span
        >
        <span
          class="w-full max-w-8 rounded-t-lg bg-primary/80"
          :style="{ height: `${Math.max(4, (row.minutes / peak) * 100)}%` }"
          aria-hidden="true"
        />
        <span class="text-xs">{{ label(row.day) }}</span>
        <span class="sr-only">{{ t('sdMinutes').replace(':count', number(row.minutes)) }}</span>
      </li>
    </ol>
  </section>
</template>
