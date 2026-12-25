import type { Bilingual } from '@/types';
export type AcademicKind = 'school_years' | 'terms' | 'grade_levels' | 'subjects';
export interface AcademicOption {
  id: number;
  name: Bilingual;
  school_year_id?: number;
  starts_on?: string;
  ends_on?: string;
}
export type AcademicOptions = Record<AcademicKind | 'groups' | 'teachers', AcademicOption[]>;
export interface AcademicDefinition {
  id: number;
  name_ar: string;
  name_en: string;
  code?: string;
  position?: number;
  school_year_id?: number;
  starts_on?: string;
  ends_on?: string;
  archived: boolean;
}
export interface AcademicGroup extends AcademicDefinition {
  school_year_id: number;
  term_id: number | null;
  subject_id: number;
  grade_level_id: number;
  teacher_id: number | null;
  capacity: number | null;
  location: string | null;
  description_ar: string | null;
  description_en: string | null;
  status: string;
  count: number;
  url: string;
  subject: Bilingual | null;
  grade_level: Bilingual | null;
  school_year: Bilingual | null;
  term: Bilingual | null;
  private?: boolean;
  teacher: Bilingual | null;
}
export interface AcademicLesson {
  meeting_url?: string | null;
  join_url?: string | null;
  attendance_url?: string;
  id: number;
  group_id: number;
  group: Bilingual;
  title_ar: string;
  title_en: string;
  starts_at: string;
  ends_at: string;
  timezone: string;
  location: string | null;
  status: 'scheduled' | 'completed' | 'cancelled';
  cancel_reason: string | null;
}
export interface AcademicSchedule {
  meeting_url?: string | null;
  id: number;
  weekday: number;
  local_start: string;
  local_end: string;
  effective_from: string;
  effective_until: string;
  timezone: string;
  location: string | null;
  topic_ar: string;
  topic_en: string;
}

export interface AcademicStructureLayer {
  on: boolean;
  one: { ar: string; en: string };
  many: { ar: string; en: string };
}
export interface AcademicStructure {
  preset: string;
  layers: Record<
    'school_years' | 'terms' | 'grade_levels' | 'subjects' | 'groups',
    AcademicStructureLayer
  >;
}
