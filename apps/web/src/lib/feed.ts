import type { RouteLocationRaw } from 'vue-router';
import type { FeedCard, FeedItem, FeedKind, FeedReason, FeedTab, ReviewKind } from '@/api/types';
import { workTitle } from '@/lib/format';
import { characterRoute, entryRoute } from '@/lib/library';

const VERBS: Record<FeedKind, string> = {
  reviewed: 'escreveu sobre',
  completed: 'concluiu',
  scored: 'avaliou',
  challenge: 'montou o Top de',
};
// Na frase, a ação mais forte vem primeiro: "concluiu e avaliou", "escreveu sobre e avaliou".
const ORDER: FeedKind[] = ['completed', 'reviewed', 'scored', 'challenge'];

/** "concluiu e avaliou", a partir do que aconteceu com o item ou o grupo. */
export function feedAction(kinds: FeedKind[]): string {
  const verbs = ORDER.filter((kind) => kinds.includes(kind)).map((kind) => VERBS[kind]);
  if (verbs.length <= 1) return verbs[0] ?? 'atualizou';
  return `${verbs.slice(0, -1).join(', ')} e ${verbs.at(-1)}`;
}

const REASONS: Record<FeedReason, string> = {
  following: 'Você segue',
  taste: 'Gosto parecido com o seu',
  trending: 'Em alta na comunidade',
  community: 'Da comunidade',
};

/** Motivo discreto do cartão. "Você segue" fica de fora: é o óbvio na maioria dos cartões. */
export const feedReason = (reason: FeedReason | null) =>
  reason && reason !== 'following' ? REASONS[reason] : null;

const isCharacter = (entry: FeedItem) => entry.type === 'character_review_update';

/** "5 animes", "2 personagens" ou "3 itens" para o cartão de grupo. */
export function feedGroupNoun(card: Pick<FeedCard, 'items' | 'items_total'>): string {
  const characters = card.items.filter((item) => isCharacter(item.entry)).length;
  const noun =
    characters === card.items.length
      ? ['personagem', 'personagens']
      : characters === 0
        ? ['anime', 'animes']
        : ['item', 'itens'];
  return `${card.items_total} ${card.items_total === 1 ? noun[0] : noun[1]}`;
}

/** Título, capa e destino do item, para as capas do cartão de grupo. */
export function feedSubject(entry: FeedItem): {
  title: string;
  image?: string | null;
  to: RouteLocationRaw;
} {
  const owner = entry.user.id;
  if (entry.type === 'character_review_update')
    return {
      title: entry.character.name,
      image: entry.character.image,
      to: characterRoute(entry.character.id, owner),
    };
  if (entry.type === 'season_review_update')
    return {
      title: workTitle(entry.anime),
      image: entry.anime.image ?? entry.franchise.image,
      to: entryRoute(entry.franchise_list_id, owner),
    };
  if (entry.type === 'challenge_entry')
    return {
      title: entry.challenge.title,
      image: null,
      to: { name: 'challenge', params: { slug: entry.challenge.slug } },
    };
  return {
    title: entry.franchise.title,
    image: entry.franchise.image,
    to: entryRoute(entry.id, owner),
  };
}

/** Junta páginas sem repetir cartão (a chave vem da API). */
export function appendCards(current: FeedCard[], next: FeedCard[]): FeedCard[] {
  const seen = new Set(current.map((card) => card.key));
  return [...current, ...next.filter((card) => !seen.has(card.key))];
}

/** Na URL da resenha, o tipo vai em português: anime, temporada ou personagem. */
const reviewSlugs: Record<ReviewKind, string> = {
  franchise: 'anime',
  anime: 'temporada',
  character: 'personagem',
};

/** Tela própria de uma resenha, com o texto inteiro e os comentários. */
export function reviewRoute(kind: ReviewKind, id: number): RouteLocationRaw {
  return { name: 'review', params: { tipo: reviewSlugs[kind], id: String(id) } };
}

export function reviewKindFromSlug(slug: string): ReviewKind | null {
  const found = Object.entries(reviewSlugs).find(([, value]) => value === slug);
  return found ? (found[0] as ReviewKind) : null;
}

/**
 * O feed lembra os cartões carregados ao sair, para voltar ao mesmo ponto da rolagem
 * ao abrir uma resenha e retornar. Vale por 10 minutos, dentro dos 15 de "Para você".
 */
interface FeedMemory {
  tab: FeedTab;
  cards: FeedCard[];
  cursor: string | null;
  at: number;
}
const MEMORY_MS = 10 * 60 * 1000;
let memory: FeedMemory | null = null;

export function rememberFeed(state: Omit<FeedMemory, 'at'>, now = Date.now()): void {
  memory = { ...state, at: now };
}

/** Devolve a lembrança uma única vez, se for da mesma aba e ainda valer. */
export function recallFeed(tab: FeedTab, now = Date.now()): FeedMemory | null {
  const found = memory;
  memory = null;
  return found && found.tab === tab && now - found.at < MEMORY_MS ? found : null;
}
