<script setup lang="ts">
import DashboardLayout from '@/layouts/DashboardLayout.vue';
import StudentLayout from '@/layouts/StudentLayout.vue';
import type { ManagementContext } from '@/types/management';
defineProps<{ staff: boolean; management: ManagementContext; title: string }>();
</script>
<template>
  <component
    :is="staff ? DashboardLayout : StudentLayout"
    active="assessments"
    :admin="management.admin"
    :title="title"
    ><div class="space-y-6"><slot /></div
  ></component>
</template>
