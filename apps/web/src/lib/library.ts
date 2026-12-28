import type { RouteLocationRaw } from 'vue-router';
import type { LibraryEntry, LibrarySort, ReviewSocial } from '@/api/types';
import { completionLabel } from './completion';
import { formatDate, plural, statusLabel, workTitle } from './format';

/**
 * Páginas de detalhe: as minhas ficam em /biblioteca e /personagens; as de outra pessoa,
 * dentro do perfil dela (`userId`).
 */
export const entryRoute = (id: number, userId?: number): RouteLocationRaw =>
  userId ? { name: 'user-entry', params: { userId, id } } : { name: 'entry', params: { id } };

/** Página de uma temporada (filme, OVA...) dentro da entrada, minha ou de outra pessoa. */
export const seasonRoute = (listId: number, seasonId: number, userId?: number): RouteLocationRaw =>
  userId
    ? { name: 'user-season', params: { userId, id: listId, seasonId } }
    : { name: 'season', params: { id: listId, seasonId } };

/** Página do anime no catálogo (quem já tem a franquia é levado à própria biblioteca). */
export const animeRoute = (franchiseId: number): RouteLocationRaw => ({
  name: 'anime',
  params: { id: franchiseId },
});

/**
 * Para onde a página do catálogo leva quem já tem a franquia: a própria entrada, a menos que
 * ela tenha acabado de ser removida (aguardando o "Desfazer").
 */
export const ownedEntryRoute = (listId: number | null | undefined, hidden: ReadonlySet<number>) =>
  listId && !hidden.has(listId) ? entryRoute(listId) : undefined;

export const characterRoute = (id: number, userId?: number): RouteLocationRaw =>
  userId
    ? { name: 'user-character', params: { userId, id } }
    : { name: 'character', params: { id } };

/** Ordenações pela data em que a pessoa começou ou terminou de assistir. */
export const isWatchSort = (sort?: LibrarySort): sort is 'started_at' | 'completed_at' =>
  sort === 'started_at' || sort === 'completed_at';

/** "Começou em 10/01/2024" / "Terminou em 01/03/2024 às 21:40", ou vazio sem a data. */
export function watchDateLabel(entry: LibraryEntry, sort: 'started_at' | 'completed_at') {
  if (sort === 'completed_at') return completionLabel(entry);
  const date = formatDate(entry.started_at);
  return date && `Começou em ${date}`;
}

/**
 * Dados de apresentação de uma entrada da biblioteca, compartilhados pelos três modos.
 * Com `userId`, os links levam à entrada dentro do perfil dessa pessoa. Com `sort` por data,
 * a linha de metadados traz a data e `numbered` diz se a entrada entra na contagem "#N".
 */
export function entryView(
  entry: LibraryEntry,
  options: { userId?: number; sort?: LibrarySort } = {},
) {
  const review = entry.reviews?.find((item) => item.is_current) ?? entry.reviews?.[0];
  const seasons = entry.seasons?.length ?? 0;
  const watchSort = isWatchSort(options.sort) ? options.sort : null;
  const watched = watchSort ? watchDateLabel(entry, watchSort) : '';
  return {
    id: entry.id,
    title: workTitle(entry.franchise),
    image: entry.franchise.image,
    score: entry.score,
    tier: entry.tier ?? null,
    status: entry.status?.status ?? null,
    favorite: entry.favorite || !!entry.viewer_favorited,
    review: review?.review ?? '',
    /** Resenha marcada como spoiler e quem a escreveu (que a vê sem o aviso). */
    reviewSpoiler: !!review?.contains_spoilers,
    ownerId: entry.user_id,
    franchiseId: entry.franchise_id,
    addedAt: formatDate(entry.created_at),
    /** Linha de metadados: status pessoal e temporadas acompanhadas. */
    meta: [
      statusLabel(entry.status?.status),
      watched,
      seasons ? plural(seasons, 'temporada', 'temporadas') : '',
    ]
      .filter(Boolean)
      .join(' · '),
    /** Sem a data da ordenação escolhida, a entrada fica no fim e sem número. */
    numbered: !watchSort || !!watched,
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

/** Texto do botão que abre a avaliação de um item que já está na lista. */
export const rateLabel = (entry: { score?: unknown; reviews?: { is_current?: boolean }[] }) =>
  entry.score != null || entry.reviews?.some((review) => review.is_current)
    ? 'Editar avaliação'
    : 'Avaliar';
