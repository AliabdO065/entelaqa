import type { Bilingual } from '@/types';
export interface WorkspacePresentation {
  expected_fingerprint: string;
  public_enabled: boolean;
  public_contact_phone: string;
  public_contact_email: string;
  public_address_ar: string;
  public_address_en: string;
  experience_ar: string;
  experience_en: string;
  brand_color: 'indigo' | 'emerald';
  default_appearance: 'light' | 'dark';
  specializations: Bilingual[];
  public_grade_levels: Bilingual[];
}
