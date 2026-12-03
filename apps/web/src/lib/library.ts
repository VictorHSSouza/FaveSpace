import type { RouteLocationRaw } from 'vue-router';
import type { LibraryEntry, ReviewSocial } from '@/api/types';
import { formatDate, plural, statusLabel, workTitle } from './format';

/**
 * Páginas de detalhe: as minhas ficam em /biblioteca e /personagens; as de outra pessoa,
 * dentro do perfil dela (`userId`).
 */
export const entryRoute = (id: number, userId?: number): RouteLocationRaw =>
  userId ? { name: 'user-entry', params: { userId, id } } : { name: 'entry', params: { id } };

export const characterRoute = (id: number, userId?: number): RouteLocationRaw =>
  userId
    ? { name: 'user-character', params: { userId, id } }
    : { name: 'character', params: { id } };

/**
 * Dados de apresentação de uma entrada da biblioteca, compartilhados pelos três modos.
 * Com `userId`, os links levam à entrada dentro do perfil dessa pessoa.
 */
export function entryView(entry: LibraryEntry, options: { userId?: number } = {}) {
  const review = entry.reviews?.find((item) => item.is_current) ?? entry.reviews?.[0];
  const seasons = entry.seasons?.length ?? 0;
  return {
    id: entry.id,
    title: workTitle(entry.franchise),
    image: entry.franchise.image,
    score: entry.score,
    tier: entry.tier?.name ?? null,
    status: entry.status?.status ?? null,
    favorite: entry.favorite || !!entry.viewer_favorited,
    review: review?.review ?? '',
    addedAt: formatDate(entry.created_at),
    /** Linha de metadados: status pessoal e temporadas acompanhadas. */
    meta: [
      statusLabel(entry.status?.status),
      seasons ? plural(seasons, 'temporada', 'temporadas') : '',
    ]
      .filter(Boolean)
      .join(' · '),
    to: entryRoute(entry.id, options.userId),
  };
}

export type EntryView = ReturnType<typeof entryView>;

/** Contadores e estado do leitor de uma resenha, no formato da barra de curtir/comentar. */
export const reviewSocial = (review: {
  likes_count?: number;
  comments_count?: number;
  viewer_liked?: boolean;
  viewer_favorited?: boolean;
}): ReviewSocial => ({
  likes: review.likes_count ?? 0,
  comments: review.comments_count ?? 0,
  liked: !!review.viewer_liked,
  saved: !!review.viewer_favorited,
});
