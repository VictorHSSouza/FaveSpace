import immersive from '@/assets/login/lime-immersive.webp';
import mosaic from '@/assets/login/lime-mosaic.webp';
import split from '@/assets/login/lime-split.webp';
import type { LoginStyle } from './theme';

/** Ilustrações das telas de entrada em avaliação (etapa I), feitas para o FaveSpace. */
export const loginArt: Record<Exclude<LoginStyle, 'minimal'>, string> = {
  split,
  immersive,
  mosaic,
};
