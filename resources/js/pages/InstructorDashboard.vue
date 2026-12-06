<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Users, BookOpen, ListTodo } from '@lucide/vue';
import DashboardLayout from '@/layouts/DashboardLayout.vue';
import PageHeader from '@/components/PageHeader.vue';
import StatCard from '@/components/StatCard.vue';
import StaffOverview from '@/components/management/StaffOverview.vue';
import { Button } from '@/components/ui/button';
import { usePreferences } from '@/composables/usePreferences';
import type { Bilingual } from '@/types';
import type { ManagementContext } from '@/types/management';
import type { StaffDashboard } from '@/types/audit';
defineProps<{
  counts: { students: number; groups: number; tasks: number };
  name: Bilingual;
  management: ManagementContext;
  summary: StaffDashboard;
  timezone: string;
}>();
const { t, locale, number } = usePreferences();
</script>
<template>
  <Head :title="t('overview')" />
  <DashboardLayout active="overview" :title="t('overview')">
    <div class="space-y-6">
      <PageHeader
        :title="name[locale]"
        :description="t('tmAssignedOnly')"
        :eyebrow="management.name[locale]"
      />
      <div class="grid gap-4 sm:grid-cols-3">
        <StatCard :label="t('students')" :value="number(counts.students)" :icon="Users" /><StatCard
          :label="t('groups')"
          :value="number(counts.groups)"
          :icon="BookOpen"
        /><StatCard :label="t('tasks')" :value="number(counts.tasks)" :icon="ListTodo" />
      </div>
      <nav class="flex flex-wrap gap-2" :aria-label="t('navigation')">
        <Button
          v-for="section in ['students', 'groups', 'exams', 'attendance', 'tasks'] as const"
          :key="section"
          as-child
          variant="outline"
          ><Link view-transition preserve-scroll :href="`${management.base}/${section}`">{{
            t(section)
          }}</Link></Button
        >
      </nav>
      <StaffOverview :summary="summary" :timezone="timezone" />
    </div>
  </DashboardLayout>
</template>
