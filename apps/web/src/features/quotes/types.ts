export interface CharacterQuote {
  id: number;
  character_id: number;
  text: string;
  language: string;
  is_spoiler: boolean;
  created_at?: string;
}

export interface RandomQuote extends CharacterQuote {
  character: { id: number; name: string; name_kanji?: string | null };
}
