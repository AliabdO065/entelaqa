import type { Bilingual } from '@/types';
export interface IdentityRecord {
  id: number;
  name: Bilingual;
  url?: string | null;
}
export interface PrivateRecord {
  id: number;
  title: Bilingual;
  value?: string;
  status?: 'authPresent' | 'authLate' | 'authAbsent' | 'authExcused';
  date?: string | null;
}
export interface PrivatePaginator {
  data: IdentityRecord[];
  prev_page_url: string | null;
  next_page_url: string | null;
}
