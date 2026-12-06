<script setup lang="ts">
import { computed } from 'vue';
import DataTable from '@/components/DataTable.vue';
import WorkspaceStatus from './WorkspaceStatus.vue';
import { demoAttendance } from '@/data/workspace';
import { usePreferences } from '@/composables/usePreferences';
import { useWorkspaceData } from '@/composables/useWorkspaceData';
const props = defineProps<{ studentId: string }>();
const { t, locale } = usePreferences();
const { date } = useWorkspaceData();
const columns = computed(() => [
  { key: 'title', label: t('wsLesson') },
  { key: 'date', label: t('wsDate') },
  { key: 'status', label: t('status') },
]);
const rows = computed(() =>
  demoAttendance
    .filter((a) => a.studentId === props.studentId)
    .map((a) => ({ id: a.id, title: a.title[locale.value], date: date(a.date), status: a.status })),
);
</script>
<template>
  <section id="attendance" class="panel overflow-hidden">
    <div class="p-5 sm:p-6">
      <h2 class="font-semibold">{{ t('wsAttendanceRecord') }}</h2>
      <p class="mt-1 text-xs text-muted-foreground">{{ t('wsOwnRecords') }}</p>
    </div>
    <DataTable
      :columns="columns"
      :rows="rows"
      :caption="t('wsAttendanceRecord')"
      :search-placeholder="t('wsLesson')"
      ><template #cell-status="{ value }"><WorkspaceStatus :status="String(value)" /></template
    ></DataTable>
  </section>
</template>
