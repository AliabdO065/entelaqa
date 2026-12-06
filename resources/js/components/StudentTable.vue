<script setup lang="ts">
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import { KeyRound, Pencil } from '@lucide/vue';
import DataTable from '@/components/DataTable.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { useWorkspaceData } from '@/composables/useWorkspaceData';
import { demoStudents } from '@/data/workspace';
import type { StudentRecord } from '@/types/workspace';
import { usePreferences } from '@/composables/usePreferences';
const { t } = usePreferences();
const props = withDefaults(defineProps<{ admin?: boolean; management?: boolean }>(), {
  admin: false,
  management: false,
});
const emit = defineEmits<{ edit: [student: StudentRecord]; reset: [student: StudentRecord] }>();
const { studentRows } = useWorkspaceData();
const students = computed(() =>
  studentRows.value.filter((row) => props.admin || row.teacherId === 't1'),
);
function act(id: string | number, action: 'edit' | 'reset') {
  const student = demoStudents.find((s) => s.id === String(id));
  if (student) {
    if (action === 'edit') emit('edit', student);
    else emit('reset', student);
  }
}
const filters = computed(() => [
  { key: 'group', label: t('allGroups') },
  { key: 'status', label: t('wsAllStatuses') },
  ...(props.admin ? [{ key: 'workspace', label: t('wsAllTeachers') }] : []),
]);
const columns = computed(() => [
  { key: 'name', label: t('name') },
  ...(props.admin ? [{ key: 'workspace', label: t('wsWorkspace') }] : []),
  { key: 'group', label: t('group') },
  { key: 'attendance', label: t('attendance') },
  { key: 'average', label: t('average') },
  { key: 'status', label: t('status') },
  ...(props.management ? [{ key: 'actions', label: t('wsActions') }] : []),
]);
const avatarColors = [
  'bg-primary-soft text-primary-ink',
  'bg-success-soft text-success',
  'bg-warning-soft text-warning',
  'bg-muted text-muted-foreground',
];
</script>
<template>
  <DataTable :columns="columns" :rows="students" :caption="t('students')" :filters="filters"
    ><template #cell-name="{ row }"
      ><span class="flex items-center gap-3"
        ><span
          :class="[
            'flex size-9 shrink-0 items-center justify-center rounded-full text-[11px] font-semibold',
            avatarColors[Number(row.id) % 4],
          ]"
          >{{ row.initials }}</span
        ><span
          ><Link
            :href="`/demo/${admin ? 'admin' : 'dashboard'}/students/${row.id}`"
            class="block font-medium hover:text-primary-ink hover:underline"
            >{{ row.name }}</Link
          ><span class="block text-[10px] text-muted-foreground" dir="ltr"
            >ST-{{ String(row.id).padStart(4, '0') }}</span
          ></span
        ></span
      ></template
    ><template #cell-status="{ row }"
      ><StatusBadge
        :label="String(row.status)"
        :tone="row.tone === 'success' ? 'success' : 'warning'" /></template
    ><template #cell-average="{ value }"
      ><bdi dir="ltr" class="numeric-value font-medium tabular-nums">{{ value }}</bdi></template
    ><template #cell-actions="{ row }"
      ><div class="flex gap-1">
        <button
          class="icon-button"
          :aria-label="`${t('wsEditStudent')}: ${row.name}`"
          @click="act(row.id, 'edit')"
        >
          <Pencil class="size-4" /></button
        ><button
          class="icon-button"
          :aria-label="`${t('wsResetPassword')}: ${row.name}`"
          @click="act(row.id, 'reset')"
        >
          <KeyRound class="size-4" />
        </button></div></template
  ></DataTable>
</template>
