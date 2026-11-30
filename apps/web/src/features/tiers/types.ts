export type TierCategory = 'franchise' | 'anime' | 'character';
export interface PersonalTier {
  id: number;
  name: string;
  minimum_score: number;
  rank: number;
}
export interface TierSetting {
  id: number;
  revision: number;
  tiers: PersonalTier[];
}
export interface TierState {
  tier_id?: number | null;
  tier_mode?: 'automatic' | 'manual';
  tier_position?: number;
  tier?: PersonalTier | null;
}
export interface TierItem extends TierState {
  id: number;
  title: string;
  image?: string | null;
}
