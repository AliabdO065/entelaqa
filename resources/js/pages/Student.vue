<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ref } from 'vue';
import {
  ArrowUpRight,
  CalendarDays,
  CheckCheck,
  Clock3,
  GraduationCap,
  Lightbulb,
  ListTodo,
  MapPin,
} from '@lucide/vue';
import StudentLayout from '@/layouts/StudentLayout.vue';
import PageHeader from '@/components/PageHeader.vue';
import StatCard from '@/components/StatCard.vue';
import OrbitIllustration from '@/components/OrbitIllustration.vue';
import { Button } from '@/components/ui/button';
import { usePreferences } from '@/composables/usePreferences';
import { useDemoData } from '@/composables/useDemoData';
import TaskList from '@/components/workspace/TaskList.vue';
import GradeHistory from '@/components/workspace/GradeHistory.vue';
import AttendanceHistory from '@/components/workspace/AttendanceHistory.vue';
import StudentIdCard from '@/components/workspace/StudentIdCard.vue';
import LessonList from '@/components/workspace/LessonList.vue';
import ExamList from '@/components/workspace/ExamList.vue';
import PreviewOverlay from '@/components/workspace/PreviewOverlay.vue';
import DemoBanner from '@/components/workspace/DemoBanner.vue';
import { demoStudents } from '@/data/workspace';
const { t, number } = usePreferences();
const { percent } = useDemoData();
const previewOpen = ref(false);
</script>
<template>
  <Head :title="t('myLearning')" /><StudentLayout>
    <DemoBanner />
    <PageHeader
      :eyebrow="t('date')"
      :title="t('greetingStudent')"
      :description="t('studentSubtitle')"
      ><Link href="/demo/student/profile" class="text-link text-sm">{{
        t('wsProfileLink')
      }}</Link></PageHeader
    >
    <div class="grid gap-4 sm:grid-cols-3">
      <StatCard
        :label="t('averageScore')"
        :value="`${number(94)} / ${number(100)}`"
        :icon="GraduationCap"
        :hint="t('onTrack')"
      /><StatCard
        :label="t('lessonsAttended')"
        :value="`${number(2)} / ${number(4)}`"
        :icon="CalendarDays"
        tone="success"
        :hint="`${percent(98)} · ${t('attendance')}`"
      /><StatCard
        :label="t('tasksDone')"
        :value="`${number(1)} / ${number(2)}`"
        :icon="ListTodo"
        tone="warning"
        :hint="t('keepGrowing')"
      />
    </div>
    <div class="grid gap-5 lg:grid-cols-[1.5fr_1fr]">
      <section
        id="lesson"
        class="relative isolate overflow-hidden rounded-2xl bg-navy p-6 text-white sm:p-8"
      >
        <div class="relative z-10 max-w-[75%]">
          <p class="text-[10px] font-semibold tracking-widest text-[#BAB5FF]">
            {{ t('nextLesson') }}
          </p>
          <p class="mt-5 text-xs text-white/60">{{ t('physics') }} · {{ t('teacherName') }}</p>
          <h2 class="mt-2 text-2xl font-semibold sm:text-3xl">{{ t('electricFields') }}</h2>
          <p class="mt-3 max-w-xs text-sm leading-relaxed text-slate-300">
            {{ t('nextLessonCopy') }}
          </p>
          <div class="mt-6 flex flex-wrap gap-x-5 gap-y-2 text-xs text-slate-300">
            <span class="inline-flex items-center gap-1.5"
              ><Clock3 class="size-3.5" aria-hidden="true" />{{ t('lessonTime') }}</span
            ><span class="inline-flex items-center gap-1.5"
              ><MapPin class="size-3.5" aria-hidden="true" />{{ t('roomOne') }}</span
            >
          </div>
          <Button class="mt-7" @click="previewOpen = true"
            >{{ t('mySchedule') }}<ArrowUpRight class="size-4 rtl:-rotate-90"
          /></Button>
        </div>
        <OrbitIllustration
          class="pointer-events-none absolute -end-16 top-4 w-44 opacity-35 sm:-end-8 sm:w-64 sm:opacity-80"
        />
      </section>
      <section class="panel flex flex-col justify-center p-6 sm:p-7">
        <span
          class="mb-5 flex size-11 items-center justify-center rounded-xl bg-warning-soft text-warning"
          ><Lightbulb class="size-5" aria-hidden="true"
        /></span>
        <h2 class="text-xl leading-snug font-semibold">{{ t('learningFocus') }}</h2>
        <p class="mt-3 text-sm leading-relaxed text-muted-foreground">
          {{ t('learningFocusCopy') }}
        </p>
        <span class="mt-6 inline-flex items-center gap-2 text-xs font-medium text-success"
          ><CheckCheck class="size-4" aria-hidden="true" />{{ t('onTrack') }}</span
        >
      </section>
    </div>
    <TaskList student group-id="g1" />
    <section id="grades"><GradeHistory student-id="01" /></section>
    <ExamList student group-id="g1" student-id="01" />
    <div class="grid items-start gap-6 lg:grid-cols-[1.4fr_1fr]">
      <div class="space-y-6"><LessonList group-id="g1" /><AttendanceHistory student-id="01" /></div>
      <StudentIdCard :student="demoStudents[0]!" />
    </div>
    <PreviewOverlay
      v-model:open="previewOpen"
      :title="t('mySchedule')"
      :description="t('wsSessionCopy')"
      ><LessonList group-id="g1"
    /></PreviewOverlay>
  </StudentLayout>
</template>
