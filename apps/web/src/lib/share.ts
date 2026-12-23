import type { RouteLocationRaw } from 'vue-router';
import type { AttachmentInput } from '@/api/types';
import { reviewRoute } from './feed';
import { animeRoute, characterRoute } from './library';

const tierTabs = { franchise: undefined, anime: 'temporadas', character: 'personagens' } as const;

/** A página do item: o mesmo destino no cartão do chat e no link compartilhado. */
export function shareRoute({ type, id, kind = 'franchise' }: AttachmentInput): RouteLocationRaw {
  switch (type) {
    case 'franchise':
      return animeRoute(id);
    case 'character':
      return characterRoute(id);
    case 'review':
      return reviewRoute(kind, id);
    case 'favorites':
      return { name: 'user-favorites', params: { id } };
    case 'tiers': {
      const aba = tierTabs[kind];
      return { name: 'user-tiers', params: { id }, query: aba ? { aba } : {} };
    }
  }
}
