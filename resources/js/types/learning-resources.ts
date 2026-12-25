export interface LearningResource {
  id: number;
  title: string;
  description: string | null;
  filename: string;
  mime: string;
  size: number;
  created_at: string;
  archived: boolean;
  audience?: {
    type: 'group' | 'students' | 'teacher' | 'all';
    name: { ar: string; en: string } | null;
    count: number | null;
  } | null;
  download_url: string;
}
