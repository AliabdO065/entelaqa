import type { Bilingual } from '@/types';
export interface ManagementContext {
  avatar_url?: string | null;
  student_base?: string | null;
  admin: boolean;
  base: string;
  name: Bilingual;
}
export interface ManagedWorkspace {
  team_enabled?: boolean;
  community_enabled?: boolean;
  study_tools?: string[];
  id: number;
  slug: string;
  name_ar: string;
  name_en: string;
  status: 'active' | 'suspended' | 'archived';
  archived: boolean;
  published: boolean;
  owner: {
    name_ar: string;
    name_en: string;
    mobile: string | null;
    username: string;
    email: string | null;
    status: 'active' | 'suspended';
  } | null;
  bio_ar?: string | null;
  bio_en?: string | null;
  headline_ar?: string | null;
  headline_en?: string | null;
  introduction_ar?: string | null;
  introduction_en?: string | null;
  experience_ar?: string | null;
  experience_en?: string | null;
  specializations: Bilingual[] | null;
  public_grade_levels: Bilingual[] | null;
  public_contact_phone: string | null;
  public_contact_email?: string | null;
  public_address_ar?: string | null;
  public_address_en?: string | null;
  brand_color?: 'indigo' | 'emerald';
  default_appearance?: 'light' | 'dark';
  avatar_url: string | null;
  students_count: number;
  groups_count: number;
}
export interface ServerPage<T> {
  data: T[];
  current_page: number;
  last_page: number;
  total: number;
  prev_page_url: string | null;
  next_page_url: string | null;
}
export interface ManagedRecord {
  id: number;
  name: Bilingual;
  value: string | null;
  url: string | null;
}
export interface NewCredentials {
  mobile: string | null;
  username: string;
  password: string;
  login_url: string;
}
