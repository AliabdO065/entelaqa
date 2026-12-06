import type { Bilingual } from '@/types';
export interface WorkspaceBrand {
  name: Bilingual;
  label: string;
  imageUrl: string | null;
  href: string;
}
