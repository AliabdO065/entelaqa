import { dateFormatter } from '@/lib/datePresentation';
import { computed } from 'vue';
import { usePreferences } from '@/composables/usePreferences';
import { demoStudents, demoGroups, demoTeachers } from '@/data/workspace';
import type { TableRow } from '@/types';
export function useWorkspaceData() {
  const { locale, t, number } = usePreferences();
  const date = (value: string, withTime = false) =>
    dateFormatter(locale.value === 'ar' ? 'ar-EG' : 'en-GB', {
      timeZone: 'Africa/Cairo',
      day: 'numeric',
      month: 'short',
      ...(withTime ? { hour: '2-digit', minute: '2-digit' } : {}),
    }).format(new Date(value));
  const groupName = (id: string) => demoGroups.find((g) => g.id === id)?.name[locale.value] ?? '—';
  const teacherName = (id: string) =>
    demoTeachers.find((g) => g.id === id)?.workspace[locale.value] ?? '—';
  const studentName = (id: string) =>
    demoStudents.find((s) => s.id === id)?.name[locale.value] ?? '—';
  const percent = (value: number) =>
    number(value / 100, { style: 'percent', maximumFractionDigits: 0 });
  const studentRows = computed<TableRow[]>(() =>
    demoStudents.map((s) => ({
      id: s.id,
      name: s.name[locale.value],
      initials: s.initials[locale.value],
      group: groupName(s.groupId),
      workspace: teacherName(s.teacherId),
      teacherId: s.teacherId,
      reference: s.reference,
      attendance: percent(s.attendance),
      average: `${number(s.average)} / ${number(100)}`,
      status: t(s.status),
      tone: s.status === 'active' ? 'success' : 'warning',
    })),
  );
  return { date, groupName, teacherName, studentName, percent, studentRows };
}
