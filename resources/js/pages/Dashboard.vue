<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import {
  ArrowUpRight,
  CalendarDays,
  ClipboardCheck,
  ListTodo,
  Users,
  UserCheck,
} from '@lucide/vue';
import DashboardLayout from '@/layouts/DashboardLayout.vue';
import PageHeader from '@/components/PageHeader.vue';
import StatCard from '@/components/StatCard.vue';
import AttendanceChart from '@/components/AttendanceChart.vue';

import StudentTable from '@/components/StudentTable.vue';
import WorkspaceSection from '@/components/WorkspaceSection.vue';
import { usePreferences } from '@/composables/usePreferences';
import { useDemoData } from '@/composables/useDemoData';
import GradeHistory from '@/components/workspace/GradeHistory.vue';
import LessonList from '@/components/workspace/LessonList.vue';
import DemoBanner from '@/components/workspace/DemoBanner.vue';
import { demoStudents, demoExams, demoTasks } from '@/data/workspace';
import type { Section } from '@/types';
withDefaults(defineProps<{ section?: Section }>(), { section: 'overview' });
const { t, number } = usePreferences();
const { percent } = useDemoData();
const titles = computed(() => ({
  attendance: t('attendance'),
  overview: t('hello'),
  students: t('studentsTitle'),
  groups: t('groupsTitle'),
  schedule: t('scheduleTitle'),
  exams: t('examsTitle'),
  tasks: t('tasksTitle'),
  grades: t('gradesTitle'),
}));
const descriptions = computed(() => ({
  attendance: t('wsAttendanceCopy'),
  overview: t('todaySubtitle'),
  students: t('studentsCopy'),
  groups: t('groupsCopy'),
  schedule: t('scheduleCopy'),
  exams: t('examsCopy'),
  tasks: t('tasksCopy'),
  grades: t('gradesCopy'),
}));
</script>
<template>
  <Head :title="t(section)" /><DashboardLayout :active="section" :title="t(section)"
    ><div class="space-y-7">
      <DemoBanner />
      <PageHeader :title="titles[section]" :description="descriptions[section]"
        ><span
          class="inline-flex min-h-11 items-center gap-2 rounded-xl border bg-card px-3 text-xs text-muted-foreground"
          ><CalendarDays class="size-4" aria-hidden="true" />{{ t('date') }}</span
        ></PageHeader
      >
      <template v-if="section === 'overview'">
        <div class="grid grid-cols-1 gap-4 min-[420px]:grid-cols-2 xl:grid-cols-4">
          <StatCard
            :label="t('activeStudents')"
            :value="number(demoStudents.filter((s) => s.teacherId === 't1').length)"
            :hint="t('wsPreviewOnly')"
            :icon="Users"
            trend
          /><StatCard
            :label="t('attendanceRate')"
            :value="percent(94)"
            :hint="t('wsPreviewOnly')"
            :icon="UserCheck"
            tone="success"
            trend
          /><StatCard
            :label="t('upcomingExams')"
            :value="number(demoExams.filter((e) => e.status === 'upcoming').length)"
            :hint="t('examsHint')"
            :icon="ClipboardCheck"
            tone="warning"
          /><StatCard
            :label="t('reviewTasks')"
            :value="number(demoTasks.filter((task) => !task.completed).length)"
            :hint="t('tasksHint')"
            :icon="ListTodo"
            tone="neutral"
          />
        </div>
        <div class="grid gap-5 xl:grid-cols-[1.55fr_1fr]"><LessonList /><AttendanceChart /></div>
        <div class="flex flex-wrap gap-4 text-xs">
          <Link href="/demo/dashboard/students" class="text-link">{{ t('wsAddStudent') }}</Link
          ><Link href="/demo/exams/builder" class="text-link">{{ t('wsNewExam') }}</Link
          ><Link href="/demo/dashboard/attendance" class="text-link">{{ t('wsScanner') }}</Link>
        </div>
        <GradeHistory management />
        <section class="panel overflow-hidden">
          <div class="flex flex-wrap items-center justify-between gap-3 px-5 py-5 sm:px-6">
            <div>
              <h2 class="font-semibold">{{ t('recentStudents') }}</h2>
              <p class="mt-1 text-xs text-muted-foreground">{{ t('studentsSubtitle') }}</p>
            </div>
            <Link href="/demo/dashboard/students" class="text-link text-xs"
              >{{ t('viewAll') }}<ArrowUpRight class="size-4 rtl:-rotate-90" aria-hidden="true"
            /></Link>
          </div>
          <StudentTable />
        </section>
      </template>
      <WorkspaceSection v-else :section="section" /></div
  ></DashboardLayout>
</template>
