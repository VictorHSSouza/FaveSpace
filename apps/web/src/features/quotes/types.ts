export interface CharacterQuote {
  id: number;
  character_id: number;
  text: string;
  language: string;
  is_spoiler: boolean;
  created_at?: string;
}

export interface FeaturedQuote extends CharacterQuote {
  character: { id: number; name: string; image?: string | null };
  work?: { id: number; title: string; title_english?: string | null } | null;
}
export type FeaturedQuoteLoader = (options: {
  language: string;
  excludeId?: number;
  signal: AbortSignal;
}) => Promise<FeaturedQuote | null>;
