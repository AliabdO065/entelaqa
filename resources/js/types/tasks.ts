import type { Bilingual } from '@/types';
export type TaskProgress = 'todo' | 'in_progress' | 'done';
export interface TaskPerson {
  id: number;
  name: Bilingual;
}
export interface TaskAssignmentData {
  id: number;
  status: TaskProgress;
  revision: number;
  completed_at: string | null;
  name?: Bilingual;
  revoked?: boolean;
}
export interface TaskData {
  id: number;
  title: Bilingual;
  description: Bilingual;
  instructions: Bilingual;
  priority: 'low' | 'normal' | 'high';
  status: 'draft' | 'published' | 'archived';
  revision: number;
  due_at: string | null;
  url: string;
  total?: number;
  done?: number;
  assignment?: TaskAssignmentData;
}
export interface DashboardData {
  available_count: number;
  average: string | null;
  graded_count: number;
  grades: {
    id: number;
    title: Bilingual;
    mark: string;
    maximum: string;
    percent: number | null;
    date: string;
    url: string;
  }[];
  exams: { id: number; title: Bilingual; date: string; url: string }[];
  history: { id: number; title: Bilingual; status: string; number: number; url: string }[];
  lessons: {
    join_url?: string | null;
    id: number;
    title: Bilingual;
    group: Bilingual;
    date: string;
    location: string | null;
  }[];
  attendance: Partial<Record<'present' | 'late' | 'absent' | 'excused', number>>;
  progress: Partial<Record<TaskProgress, number>>;
  tasks: {
    id: number;
    title: Bilingual;
    status: TaskProgress;
    priority: string;
    date: string | null;
    url: string;
  }[];
  qr: string | null;
  profile_url: string;
}
