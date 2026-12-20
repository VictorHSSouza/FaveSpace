import limeImmersive from '@/assets/login/lime-immersive.webp';
import limeMosaic from '@/assets/login/lime-mosaic.webp';
import limeSplit from '@/assets/login/lime-split.webp';
import purpleImmersive from '@/assets/login/purple-immersive.webp';
import purpleMosaic from '@/assets/login/purple-mosaic.webp';
import purpleSplit from '@/assets/login/purple-split.webp';
import type { LoginStyle, Palette } from './theme';

type Art = Record<Exclude<LoginStyle, 'minimal'>, string>;

/**
 * Ilustrações das telas de entrada em avaliação (etapa I), feitas para o FaveSpace: uma de cada
 * versão para cada cor da marca.
 */
export const loginArt: Record<Palette, Art> = {
  lime: { split: limeSplit, immersive: limeImmersive, mosaic: limeMosaic },
  purple: { split: purpleSplit, immersive: purpleImmersive, mosaic: purpleMosaic },
};
