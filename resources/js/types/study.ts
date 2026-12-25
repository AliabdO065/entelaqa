export type StudyTool = 'planner' | 'focus' | 'cards' | 'notes' | 'grades';

export interface StudyProgress {
  streak: number;
  longest: number;
  studied_today: boolean;
  total_minutes: number;
  reviews: number;
  done: number;
  badges: { key: string; earned: boolean }[];
}

export interface StudyItem {
  id: number;
  kind: 'goal' | 'task' | 'exam';
  title: string;
  subject: string | null;
  due_on: string | null;
  done: boolean;
  days?: number;
}

export interface StudyDayMinutes {
  day: string;
  minutes: number;
}

export interface StudyCard {
  id: number;
  deck: string;
  front: string;
  back: string;
  box: number;
  due_on: string;
}

export interface StudyNoteSummary {
  id: number;
  subject: string | null;
  title: string;
  updated_at: string;
}

export interface StudyNote {
  id: number;
  subject: string | null;
  title: string;
  body: string;
  revision: number;
}

export interface StudyGrade {
  id: number;
  subject: string;
  title: string;
  score: string;
  max_score: string;
  taken_on: string | null;
}
