<script setup lang="ts">
import { computed, ref } from 'vue';
import { Users, MapPin, CalendarDays } from '@lucide/vue';
import { Link } from '@inertiajs/vue3';
import { demoGroups, demoStudents, demoLessons } from '@/data/workspace';
import { usePreferences } from '@/composables/usePreferences';
import { useWorkspaceData } from '@/composables/useWorkspaceData';
import LessonList from './LessonList.vue';
import PreviewOverlay from './PreviewOverlay.vue';
import { Button } from '@/components/ui/button';
defineProps<{ schedule?: boolean }>();
const { t, locale, number } = usePreferences();
const { date } = useWorkspaceData();
const groups = demoGroups.filter((g) => g.teacherId === 't1');
const selected = ref('g1'),
  open = ref(false),
  day = ref(0);
const days = [
  'wsSaturday',
  'wsSunday',
  'wsMonday',
  'wsTuesday',
  'wsWednesday',
  'wsThursday',
] as const;
const dayLessons = computed(() =>
  demoLessons.filter((l) => new Date(l.startsAt).getUTCDay() === (day.value + 6) % 7),
);
</script>
<template>
  <div class="space-y-6">
    <template v-if="!schedule"
      ><div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
        <article v-for="(group, i) in groups" :key="group.id" class="panel p-6">
          <div class="flex items-center justify-between">
            <span
              :class="[
                'flex size-12 items-center justify-center rounded-2xl',
                i === 1 ? 'bg-success-soft text-success' : 'bg-primary-soft text-primary-ink',
              ]"
              ><Users class="size-5" aria-hidden="true" /></span
            ><span class="text-xs text-muted-foreground"
              >{{ number(demoStudents.filter((s) => s.groupId === group.id).length) }}
              {{ t('wsMembers') }}</span
            >
          </div>
          <h2 class="mt-5 font-semibold">{{ group.name[locale] }}</h2>
          <p class="mt-3 flex items-center gap-2 text-xs text-muted-foreground">
            <CalendarDays class="size-4" aria-hidden="true" />{{ group.days[locale] }}
          </p>
          <p class="mt-2 flex items-center gap-2 text-xs text-muted-foreground">
            <MapPin class="size-4" aria-hidden="true" />{{ group.room[locale] }}
          </p>
          <Button
            variant="outline"
            class="mt-6 w-full"
            @click="
              selected = group.id;
              open = true;
            "
            >{{ t('wsRosterPreview') }}</Button
          >
        </article>
      </div></template
    ><template v-else
      ><div class="panel p-4 sm:p-6">
        <p class="mb-4 text-xs text-muted-foreground">{{ t('wsTimeZone') }}</p>
        <div class="grid grid-cols-3 gap-2 sm:grid-cols-6" role="group" :aria-label="t('schedule')">
          <button
            v-for="(name, index) in days"
            :key="name"
            :aria-pressed="day === index"
            :class="[
              'min-h-16 rounded-xl border px-2 py-3 text-xs font-medium',
              day === index
                ? 'border-primary bg-primary-soft text-primary-ink'
                : 'bg-background hover:bg-muted',
            ]"
            @click="day = index"
          >
            {{ t(name)
            }}<span class="mt-1 block text-sm tabular-nums">{{ number(index + 7) }}</span>
          </button>
        </div>
        <div v-if="!dayLessons.length" class="py-14 text-center">
          <CalendarDays class="mx-auto mb-4 size-8 text-muted-foreground" aria-hidden="true" />
          <h2 class="font-semibold">{{ t('wsNoLessons') }}</h2>
          <p class="mt-2 text-sm text-muted-foreground">{{ t('wsNoLessonsCopy') }}</p>
        </div>
        <div v-else class="mt-5 space-y-3">
          <div
            v-for="lesson in dayLessons"
            :key="lesson.id"
            class="rounded-xl border-s-4 border-primary bg-primary-soft/40 p-5"
          >
            <p class="text-xs text-primary-ink">{{ date(lesson.startsAt, true) }}</p>
            <h2 class="mt-2 font-semibold">{{ lesson.title[locale] }}</h2>
            <p class="mt-2 text-xs text-muted-foreground">{{ lesson.room[locale] }}</p>
          </div>
        </div>
      </div>
      <LessonList /></template
    ><PreviewOverlay v-model:open="open" :title="t('wsRoster')"
      ><p class="mb-5 font-semibold">{{ groups.find((g) => g.id === selected)?.name[locale] }}</p>
      <ul class="divide-y">
        <li
          v-for="student in demoStudents.filter((s) => s.groupId === selected)"
          :key="student.id"
          class="flex items-center gap-3 py-4"
        >
          <span
            class="flex size-10 items-center justify-center rounded-full bg-primary-soft text-xs text-primary-ink"
            >{{ student.initials[locale] }}</span
          ><Link
            :href="`/demo/dashboard/students/${student.id}`"
            class="text-sm font-medium hover:underline"
            >{{ student.name[locale] }}</Link
          ><span class="ms-auto font-mono text-xs text-muted-foreground">{{
            student.reference
          }}</span>
        </li>
      </ul></PreviewOverlay
    >
  </div>
</template>
