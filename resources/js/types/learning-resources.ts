export interface LearningResource {
  id: number;
  title: string;
  description: string | null;
  filename: string;
  mime: string;
  size: number;
  created_at: string;
  archived: boolean;
  download_url: string;
}
