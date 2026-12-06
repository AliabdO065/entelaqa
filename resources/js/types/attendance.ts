import type { Bilingual } from '@/types';
export type AttendanceStatus = 'present' | 'absent' | 'late' | 'excused';
export interface AttendanceSessionData {
  id: number;
  title: Bilingual;
  group: Bilingual;
  starts_at: string;
  ends_at: string;
  status: string;
  location: string | null;
  open: boolean;
  closes_at: string | null;
  url: string;
}
export interface AttendanceValue {
  id: number;
  status: AttendanceStatus;
  revision: number;
  marked_at?: string;
}
export interface AttendanceRow {
  id: number;
  name: Bilingual;
  eligible: boolean;
  profile_url: string;
  attendance: AttendanceValue | null;
}
export interface AttendancePreview {
  ticket: string;
  student: { id: number; name: Bilingual; profile_url: string; photo_url: string | null };
  existing: AttendanceValue | null;
}
export interface StudentCardData {
  name: Bilingual;
  workspace: Bilingual;
  qr_url: string;
  identifier: string;
  profile_url: string;
  photo_url: string | null;
  active: boolean;
}
