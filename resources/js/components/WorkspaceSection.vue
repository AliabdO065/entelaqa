<script setup lang="ts">
import StudentDirectory from '@/components/workspace/StudentDirectory.vue';
import GroupsSchedule from '@/components/workspace/GroupsSchedule.vue';
import ExamList from '@/components/workspace/ExamList.vue';
import GradeHistory from '@/components/workspace/GradeHistory.vue';
import AttendanceWorkspace from '@/components/workspace/AttendanceWorkspace.vue';
import TaskList from '@/components/workspace/TaskList.vue';
import type { Section } from '@/types';
defineProps<{ section: Section }>();
</script>
<template>
  <StudentDirectory v-if="section === 'students'" /><GroupsSchedule
    v-else-if="section === 'groups' || section === 'schedule'"
    :schedule="section === 'schedule'"
  /><ExamList v-else-if="section === 'exams'" /><GradeHistory
    v-else-if="section === 'grades'"
    management
  /><AttendanceWorkspace v-else-if="section === 'attendance'" /><TaskList
    v-else-if="section === 'tasks'"
  />
</template>
