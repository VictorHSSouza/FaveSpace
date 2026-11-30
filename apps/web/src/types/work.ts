export interface WorkView {
  id: number;
  kind: 'anime' | 'franchise' | 'list';
  title: string;
  originalTitle?: string;
  image?: string | null;
  synopsis?: string | null;
  metadata: string[];
  genres: string[];
  globalScore?: number | null;
}
