<script setup lang="ts">
import { computed } from 'vue';
import { GraduationCap, UserCheck, BookOpen } from '@lucide/vue';
import StatCard from '@/components/StatCard.vue';
import GradeHistory from './GradeHistory.vue';
import AttendanceHistory from './AttendanceHistory.vue';
import StudentIdCard from './StudentIdCard.vue';
import LessonList from './LessonList.vue';
import ExamList from './ExamList.vue';
import { demoStudents } from '@/data/workspace';
import { usePreferences } from '@/composables/usePreferences';
import { useWorkspaceData } from '@/composables/useWorkspaceData';
const props = defineProps<{ studentId: string; staff?: boolean }>();
const { t, locale, number } = usePreferences();
const { groupName, teacherName, percent } = useWorkspaceData();
const student = computed(() => demoStudents.find((s) => s.id === props.studentId)!);
</script>
<template>
  <div class="space-y-7">
    <div class="grid gap-4 sm:grid-cols-3">
      <StatCard
        :label="t('averageScore')"
        :value="`${number(student.average)} / ${number(100)}`"
        :hint="t('wsPreviewOnly')"
        :icon="GraduationCap"
      /><StatCard
        :label="t('attendanceRate')"
        :value="percent(student.attendance)"
        :hint="t('wsPreviewOnly')"
        :icon="UserCheck"
        tone="success"
      /><StatCard
        :label="t('wsEnrolled')"
        :value="number(1)"
        :hint="groupName(student.groupId)"
        :icon="BookOpen"
        tone="neutral"
      />
    </div>
    <div class="grid items-start gap-6 lg:grid-cols-[1.4fr_1fr]">
      <div class="space-y-6">
        <section class="panel p-6">
          <h2 class="font-semibold">{{ t('wsContactDetails') }}</h2>
          <dl class="mt-5 space-y-4 text-sm">
            <div class="flex flex-wrap justify-between gap-2">
              <dt class="text-muted-foreground">{{ t('name') }}</dt>
              <dd class="font-medium">{{ student.name[locale] }}</dd>
            </div>
            <div class="flex flex-wrap justify-between gap-2">
              <dt class="text-muted-foreground">{{ t('wsPhone') }}</dt>
              <dd dir="ltr">{{ student.mobile }}</dd>
            </div>
            <div class="flex flex-wrap justify-between gap-2">
              <dt class="text-muted-foreground">{{ t('wsWorkspace') }}</dt>
              <dd>{{ teacherName(student.teacherId) }}</dd>
            </div>
            <div class="flex flex-wrap justify-between gap-2">
              <dt class="text-muted-foreground">{{ t('group') }}</dt>
              <dd>{{ groupName(student.groupId) }}</dd>
            </div>
          </dl>
        </section>
        <LessonList :group-id="student.groupId" />
      </div>
      <StudentIdCard :student="student" />
    </div>
    <GradeHistory :student-id="student.id" :management="staff" /><AttendanceHistory
      :student-id="student.id"
    /><ExamList student :group-id="student.groupId" :student-id="student.id" />
  </div>
</template>
