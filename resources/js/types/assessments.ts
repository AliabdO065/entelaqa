import type { Bilingual } from '@/types';
export interface ExamOption {
  id?: number;
  label_ar: string;
  label_en: string;
  is_correct?: boolean;
}
export interface ExamQuestion {
  id?: number;
  type: 'mcq' | 'true_false' | 'short_answer';
  prompt_ar: string;
  prompt_en: string;
  maximum_mark: string;
  options: ExamOption[];
}
export interface ExamData {
  id: number;
  title: Bilingual;
  instructions: Bilingual;
  mode: 'online' | 'manual';
  status: string;
  maximum_mark: string;
  duration_minutes: number | null;
  allowed_attempts: number;
  opens_at: string | null;
  closes_at: string | null;
  published: boolean;
  results_published: boolean;
  available: boolean;
  group_id: number | null;
  version: number;
  edit_revision: number;
  url: string;
}
export interface ExamPerson {
  id: number;
  name: Bilingual;
}
export interface ExamAttempt {
  id: number;
  number: number;
  status: string;
  revision: number;
  name: Bilingual;
  deadline_at: string;
  submitted_at: string | null;
  graded: boolean;
  url: string;
}
export interface ExamAnswer {
  question_id: number;
  question_option_id: number | null;
  answer_text: string | null;
  mark?: string | null;
  feedback?: string | null;
}
export interface ExamResult {
  id: number;
  student_id: number;
  name: Bilingual;
  mark: string;
  feedback: string | null;
  published: boolean;
}
