<script setup lang="ts">
import { computed } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import { BookOpenCheck, CalendarCheck, Layers, Lock, NotebookPen, Sun, Timer } from '@lucide/vue';
import StudentLayout from '@/layouts/StudentLayout.vue';
import PageHeader from '@/components/PageHeader.vue';
import StudyToday from '@/components/study/StudyToday.vue';
import StudyPlanner from '@/components/study/StudyPlanner.vue';
import StudyFocus from '@/components/study/StudyFocus.vue';
import StudyCards from '@/components/study/StudyCards.vue';
import StudyNotes from '@/components/study/StudyNotes.vue';
import StudyGrades from '@/components/study/StudyGrades.vue';
import { usePreferences } from '@/composables/usePreferences';
import type { ManagementContext } from '@/types/management';
import type {
  StudyCard,
  StudyDayMinutes,
  StudyGrade,
  StudyItem,
  StudyNote,
  StudyNoteSummary,
  StudyProgress,
  StudyTool,
} from '@/types/study';
const props = defineProps<{
  tab: 'today' | StudyTool;
  tools: StudyTool[];
  base: string;
  management: ManagementContext;
  progress: StudyProgress;
  agenda?: StudyItem[];
  nextExam?: StudyItem | null;
  dueCards?: number;
  week?: StudyDayMinutes[];
  items?: StudyItem[];
  today?: string;
  subjects?: { subject: string; minutes: number }[];
  recent?: { id: number; subject: string | null; minutes: number; day: string }[];
  decks?: { deck: string; total: number; due: number }[];
  deck?: string | null;
  due?: StudyCard[];
  cards?: StudyCard[];
  notes?: StudyNoteSummary[];
  note?: StudyNote | null;
  grades?: StudyGrade[];
  averages?: { subject: string; entries: number; percent: string }[];
  overall?: string | null;
}>();
const { t } = usePreferences();
const tabs = computed(() =>
  [
    { key: 'today', label: t('sdToday'), icon: Sun },
    { key: 'planner', label: t('sdPlanner'), icon: CalendarCheck },
    { key: 'focus', label: t('sdFocus'), icon: Timer },
    { key: 'cards', label: t('sdCards'), icon: Layers },
    { key: 'notes', label: t('sdNotes'), icon: NotebookPen },
    { key: 'grades', label: t('sdGrades'), icon: BookOpenCheck },
  ].filter((item) => item.key === 'today' || props.tools.includes(item.key as StudyTool)),
);
const heading = computed(() => tabs.value.find((item) => item.key === props.tab)?.label ?? '');
</script>
<template>
  <Head :title="`${heading} · ${t('sdTitle')}`" />
  <StudentLayout active="study" :title="t('sdTitle')">
    <PageHeader class="mb-5" :title="t('sdTitle')" :description="t('sdCopy')" />
    <p class="mb-4 flex items-center gap-2 text-xs text-muted-foreground">
      <Lock class="size-3.5" aria-hidden="true" />{{ t('sdPrivate') }}
    </p>
    <nav class="mb-6 flex gap-2 overflow-x-auto pb-1" :aria-label="t('sdTitle')">
      <Link
        v-for="item in tabs"
        :key="item.key"
        :href="item.key === 'today' ? base : `${base}/${item.key}`"
        preserve-scroll
        :aria-current="tab === item.key ? 'page' : undefined"
        :class="[
          'inline-flex min-h-11 shrink-0 items-center gap-2 rounded-xl border px-4 text-sm font-medium transition-colors',
          tab === item.key
            ? 'border-primary bg-primary text-primary-foreground'
            : 'bg-card hover:bg-muted',
        ]"
        ><component :is="item.icon" class="size-4" aria-hidden="true" />{{ item.label }}</Link
      >
    </nav>
    <StudyToday
      v-if="tab === 'today'"
      :base="base"
      :tools="tools"
      :progress="progress"
      :agenda="agenda"
      :next-exam="nextExam"
      :due-cards="dueCards"
      :week="week"
    />
    <StudyPlanner
      v-else-if="tab === 'planner'"
      :base="base"
      :items="items ?? []"
      :today="today ?? ''"
    />
    <StudyFocus
      v-else-if="tab === 'focus'"
      :base="base"
      :week="week ?? []"
      :subjects="subjects ?? []"
      :recent="recent ?? []"
    />
    <StudyCards
      v-else-if="tab === 'cards'"
      :key="deck ?? ''"
      :base="base"
      :decks="decks ?? []"
      :deck="deck ?? null"
      :due="due ?? []"
      :cards="cards ?? []"
    />
    <StudyNotes
      v-else-if="tab === 'notes'"
      :base="base"
      :notes="notes ?? []"
      :note="note ?? null"
    />
    <StudyGrades
      v-else-if="tab === 'grades'"
      :base="base"
      :grades="grades ?? []"
      :averages="averages ?? []"
      :overall="overall ?? null"
    />
  </StudentLayout>
</template>
