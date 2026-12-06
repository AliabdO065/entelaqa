import { computed } from 'vue';
import { usePreferences } from '@/composables/usePreferences';
import { useWorkspaceData } from '@/composables/useWorkspaceData';
import type { TableRow } from '@/types';
export function useDemoData() {
  const { t, locale, number } = usePreferences();
  const percent = (n: number) => number(n / 100, { style: 'percent', maximumFractionDigits: 0 });
  const { studentRows } = useWorkspaceData();
  const students = computed(() => studentRows.value.filter((s) => s.teacherId === 't1'));
  const sessions = computed(() => [
    {
      id: '1',
      title: t('sessionOne'),
      group: t('groupA'),
      room: t('roomOne'),
      count: 24,
      time: locale.value === 'ar' ? '٤:٠٠' : '16:00',
      end: locale.value === 'ar' ? '٥:٣٠ م' : '17:30',
      accent: 'primary',
    },
    {
      id: '2',
      title: t('sessionTwo'),
      group: t('groupB'),
      room: t('roomTwo'),
      count: 18,
      time: locale.value === 'ar' ? '٦:٠٠' : '18:00',
      end: locale.value === 'ar' ? '٧:٣٠ م' : '19:30',
      accent: 'success',
    },
    {
      id: '3',
      title: t('sessionThree'),
      group: t('groupC'),
      room: t('roomOne'),
      count: 22,
      time: locale.value === 'ar' ? '٨:٠٠' : '20:00',
      end: locale.value === 'ar' ? '٩:٣٠ م' : '21:30',
      accent: 'warning',
    },
  ]);
  const tasks = computed(() => [
    { id: '1', title: t('taskOne'), due: t('dueTomorrow'), status: t('assigned'), done: false },
    { id: '2', title: t('taskTwo'), due: t('dueMonday'), status: t('assigned'), done: false },
    { id: '3', title: t('taskThree'), due: t('doneYesterday'), status: t('completed'), done: true },
  ]);
  const grades = computed<TableRow[]>(() => [
    {
      id: '1',
      title: t('gradeOne'),
      score: `${number(18)} / ${number(20)}`,
      status: t('released'),
    },
    {
      id: '2',
      title: t('gradeTwo'),
      score: `${number(47)} / ${number(50)}`,
      status: t('released'),
    },
    {
      id: '3',
      title: t('gradeThree'),
      score: `${number(20)} / ${number(20)}`,
      status: t('released'),
    },
  ]);
  return { students, sessions, tasks, grades, percent };
}
