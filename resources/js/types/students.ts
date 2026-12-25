import type { Bilingual } from '@/types';
import type { NewCredentials } from './management';
export interface StudentOption {
  id: number;
  name: Bilingual;
}
export interface StudentOptions {
  groups: StudentOption[];
  grade_levels: StudentOption[];
}
export interface ManagedStudent {
  card_url: string;
  private_class_url?: string | null;
  id: number;
  name: Bilingual;
  mobile: string | null;
  username: string;
  portfolio_url?: string | null;
  portfolio_published?: boolean;
  slug: string;
  status: 'active' | 'suspended' | 'archived';
  archived: boolean;
  grade_level_id: number | null;
  grade_level: Bilingual | null;
  groups: StudentOption[];
  workspace: Bilingual;
  url: string;
  manage_url: string | null;
  photo_url: string | null;
  biography: string | null;
  guardian_name?: string | null;
  guardian_mobile?: string | null;
  teacher_notes?: string | null;
  must_change_password: boolean;
  created_at: string;
}
export interface StudentCredentials extends NewCredentials {
  name: string;
}
export interface ImportPreview {
  rows: { line: number; data: { name_ar: string; mobile: string | null }; errors: string[] }[];
  valid: boolean;
  preview_token: string;
}
export type StudentSection =
  'overview' | 'grades' | 'exams' | 'attendance' | 'schedule' | 'tasks' | 'account';
export interface StudentTimeline {
  url?: string | null;
  id: number;
  title: Bilingual;
  value: string | null;
  status: string | null;
  date: string | null;
  join_url?: string | null;
}
