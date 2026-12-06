import type { Bilingual } from '@/types';
export type CommunityStatus = 'going' | 'interested' | 'declined';
export interface CommunityPost {
  id: number;
  kind: 'announcement' | 'activity' | 'poll' | 'challenge';
  closes_at: string | null;
  poll: {
    results_visible: boolean;
    vote: { poll_option_id: number; revision: number } | null;
    options: { id: number; label: Bilingual; count: number | null }[];
  } | null;
  challenge: {
    submission: {
      status: 'submitted' | 'completed' | 'needs_work';
      feedback: string | null;
      revision: number;
    } | null;
    submission_count: number | null;
  } | null;
  status: 'draft' | 'published' | 'archived';
  title: Bilingual;
  body: Bilingual;
  location: Bilingual;
  starts_at: string | null;
  capacity: number | null;
  going_count: number;
  revision: number;
  updated_at: string;
  response: { status: CommunityStatus; revision: number } | null;
}
export interface CommunityParticipant {
  id: number;
  name: Bilingual;
  status: CommunityStatus;
  inactive: boolean;
  updated_at: string;
}
