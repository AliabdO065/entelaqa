import type { Bilingual } from '@/types';
export interface PublicCourse {
  id: string;
  kind: 'course' | 'review';
  title: Bilingual;
  description: Bilingual;
  level: Bilingual;
  focus: Bilingual;
}
export interface PublicTeacher {
  contactEmail?: string | null;
  address?: Bilingual;
  brandColor?: 'indigo' | 'emerald';
  defaultAppearance?: 'light' | 'dark';
  slug: string;
  avatarUrl?: string | null;
  contactPhone?: string | null;
  isTemplate: boolean;
  displayName: Bilingual;
  headline: Bilingual;
  introduction: Bilingual;
  biography: Bilingual;
  experience: Bilingual | null;
  subjects: Bilingual[];
  levels: Bilingual[];
  courses: PublicCourse[];
}
export type MockOutcome = 'success' | 'error';
export type PublicTeacherIdentity = Pick<PublicTeacher, 'slug' | 'displayName'> & {
  hasPublicPage: boolean;
};
export type SubmissionState = 'idle' | 'loading' | 'success' | 'error';
export interface PublicSiteSettings {
  baseUrl: string;
  name: Bilingual;
  subtitle: Bilingual;
  bio: Bilingual;
  contactPhone: string | null;
  contactEmail: string | null;
  address: Bilingual;
  subjects: Bilingual[];
  photoUrl: string | null;
  brandColor: 'indigo' | 'emerald';
  defaultAppearance: 'light' | 'dark';
}
