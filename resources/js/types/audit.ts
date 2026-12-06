import type { Bilingual } from '.';
export interface StaffDashboard {
  attendance: { rate: string | null; marked: number; days: number } | null;
  lessons: { id: number; title: Bilingual; group: Bilingual | null; date: string; url: string }[];
  grades: {
    id: number;
    title: Bilingual;
    name: Bilingual | null;
    mark: string;
    maximum: string;
    published: boolean;
    url: string;
  }[];
  activity: {
    id: string;
    category: string;
    date: string;
    url: string;
    workspace: Bilingual | null;
  }[];
}
