import type { Bilingual } from '@/types';
export interface TeamMember {
  id: number;
  name: Bilingual;
  mobile: string | null;
  username: string;
  status: 'active' | 'suspended' | 'archived';
  archived: boolean;
  version: number;
  students_count: number;
}
export interface TeamStudent {
  id: number;
  name: Bilingual;
  teacher_id: number | null;
  teacher_name: Bilingual | null;
}
export interface TeamTeacher {
  id: number;
  name: Bilingual;
}
