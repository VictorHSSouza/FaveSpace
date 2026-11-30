export interface Folder {
  id: number;
  name: string;
  favorites_count: number;
}

export interface CatalogFavorite {
  id: number;
  type: 'anime' | 'franchise' | 'list';
  folder_id: number | null;
  target: { id: number; title: string; image?: string | null } | null;
}

export interface SavedText {
  id: number;
  type: 'franchise_review' | 'anime_review' | 'character_review' | 'comment';
  target: { id: number; text: string; contains_spoilers: boolean } | null;
}
