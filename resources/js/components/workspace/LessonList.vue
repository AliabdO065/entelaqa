<script setup lang="ts">
import { computed, ref } from 'vue';
import { Clock3, MapPin, ArrowUpRight } from '@lucide/vue';
import { demoLessons } from '@/data/workspace';
import { usePreferences } from '@/composables/usePreferences';
import { useWorkspaceData } from '@/composables/useWorkspaceData';
import PreviewOverlay from './PreviewOverlay.vue';
import type { LessonRecord } from '@/types/workspace';
const props = defineProps<{ groupId?: string }>();
const { t, locale } = usePreferences();
const { date, groupName } = useWorkspaceData();
const selected = ref<LessonRecord | null>(null),
  open = ref(false);
const lessons = computed(() =>
  demoLessons.filter((l) => !props.groupId || l.groupId === props.groupId),
);
</script>
<template>
  <section class="panel overflow-hidden">
    <div class="flex flex-wrap items-center justify-between gap-2 p-5 sm:p-6">
      <h2 class="font-semibold">{{ t('wsUpcomingClasses') }}</h2>
      <span class="text-[11px] text-muted-foreground">{{ t('wsTimeZone') }}</span>
    </div>
    <ul class="divide-y">
      <li v-for="lesson in lessons" :key="lesson.id">
        <button
          class="flex w-full items-center gap-4 px-5 py-5 text-start transition hover:bg-muted/50 sm:px-6"
          @click="
            selected = lesson;
            open = true;
          "
        >
          <span
            class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-primary-soft text-primary-ink"
            ><Clock3 class="size-5" aria-hidden="true" /></span
          ><span class="min-w-0 flex-1"
            ><span class="block text-sm font-semibold">{{ lesson.title[locale] }}</span
            ><span class="mt-1 block text-xs text-muted-foreground"
              >{{ date(lesson.startsAt, true) }} · {{ groupName(lesson.groupId) }}</span
            ></span
          ><ArrowUpRight
            class="size-4 shrink-0 text-muted-foreground rtl:-rotate-90"
            aria-hidden="true"
          />
        </button>
      </li>
    </ul>
  </section>
  <PreviewOverlay
    v-model:open="open"
    :title="t('wsSessionDetails')"
    :description="t('wsSessionCopy')"
    ><div v-if="selected" class="space-y-5">
      <h3 class="text-xl font-semibold">{{ selected.title[locale] }}</h3>
      <p class="text-sm text-muted-foreground">{{ groupName(selected.groupId) }}</p>
      <p class="flex gap-3 text-sm">
        <Clock3 class="size-5 text-primary-ink" aria-hidden="true" />{{
          date(selected.startsAt, true)
        }}
        — {{ date(selected.endsAt, true) }}
      </p>
      <p class="flex gap-3 text-sm">
        <MapPin class="size-5 text-primary-ink" aria-hidden="true" />{{ selected.room[locale] }}
      </p>
    </div></PreviewOverlay
  >
</template>
