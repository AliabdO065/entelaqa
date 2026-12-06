import type { Bilingual } from '@/types';
export interface PortfolioInterest {
  category: 'hobby' | 'sport' | 'game' | 'talent';
  name: Bilingual;
}
export interface PortfolioData {
  interests?: PortfolioInterest[];
  team?: { name: string; role: string; imageUrl: string | null }[];
  name: Bilingual;
  headline: Bilingual;
  bio: Bilingual;
  skills: Bilingual[];
  services: { title: Bilingual; description: Bilingual }[];
  brandMode: 'photo' | 'logo' | 'text';
  brandLabel: string;
  imageUrl: string | null;
  kind: 'teacher' | 'student';
  path: string;
  loginUrl: string;
  accent?: 'indigo' | 'emerald';
  defaultAppearance?: 'light' | 'dark';
}
