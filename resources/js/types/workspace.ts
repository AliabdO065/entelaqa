import type { Bilingual } from '@/types';
export type DemoRole = 'admin' | 'teacher' | 'student';
export type ViewState = 'ready' | 'empty' | 'loading' | 'error' | 'forbidden';
export interface StudentRecord {
  id: string;
  name: Bilingual;
  initials: Bilingual;
  teacherId: string;
  groupId: string;
  reference: string;
  mobile: string;
  attendance: number;
  average: number;
  status: 'active' | 'needsAttention';
}
export interface TeacherRecord {
  id: string;
  name: Bilingual;
  workspace: Bilingual;
  subject: Bilingual;
  status: 'active' | 'draft';
  students: number;
}
export interface GroupRecord {
  id: string;
  teacherId: string;
  name: Bilingual;
  days: Bilingual;
  room: Bilingual;
}
export interface LessonRecord {
  id: string;
  groupId: string;
  title: Bilingual;
  startsAt: string;
  endsAt: string;
  room: Bilingual;
}
export interface GradeRecord {
  id: string;
  studentId: string;
  title: Bilingual;
  date: string;
  score: number;
  maximum: number;
  released: boolean;
}
export type AttendanceStatus = 'present' | 'late' | 'absent' | 'excused' | 'unmarked';
export interface AttendanceRecord {
  id: string;
  studentId: string;
  title: Bilingual;
  date: string;
  status: AttendanceStatus;
}
export interface TaskRecord {
  id: string;
  title: Bilingual;
  instructions: Bilingual;
  groupId: string;
  dueAt: string;
  submitted: number;
  assigned: number;
  completed: boolean;
}
export interface ActivityRecord {
  id: string;
  actor: Bilingual;
  description: Bilingual;
  time: Bilingual;
  kind: 'account' | 'grade' | 'attendance';
}
export interface ExamOption {
  id: string;
  label: Bilingual;
}
// Student-facing questions intentionally have no answer key or grading method.
export interface ExamQuestion {
  id: string;
  type: 'single_choice' | 'true_false';
  prompt: Bilingual;
  points: number;
  options: ExamOption[];
}
export interface ExamRecord {
  id: string;
  title: Bilingual;
  groupId: string;
  duration: number;
  date: string;
  status: 'upcoming' | 'draft' | 'completed';
  maximum: number;
}
export interface ExamResultRecord {
  examId: string;
  studentId: string;
  score: number;
  maximum: number;
  released: boolean;
}
export interface QuestionDraft extends ExamQuestion {
  answerOptionId: string;
}
export interface TableFilter {
  key: string;
  label: string;
}
