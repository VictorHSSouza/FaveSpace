import type { RouteLocationRaw } from 'vue-router';
import type { AppNotification } from '@/api/types';
import { formatDate, workTitle } from './format';
import { reviewRoute } from './feed';
import { characterRoute, entryRoute } from './library';

/**
 * Frase e destino de uma notificação. `meId` decide se a resenha é "sua" e se o link
 * abre a minha biblioteca ou a da outra pessoa.
 */
export function describeNotification(item: AppNotification, meId?: number) {
  const target = item.target;
  const mine = !target?.owner_id || target.owner_id === meId;
  const review = mine ? 'sua resenha' : 'uma resenha';
  const text = (() => {
    switch (item.kind) {
      case 'review_like':
        return `curtiu ${review}`;
      case 'review_share':
        return `compartilhou ${review}`;
      case 'review_comment':
        return `comentou em ${review}`;
      case 'review_mention':
        return 'marcou você em um comentário';
      case 'list_favorite':
        return 'salvou um anime da sua biblioteca';
      case 'follow_requested':
        return 'pediu para seguir você';
      case 'follow_accepted':
        return 'aceitou seu pedido para seguir';
      case 'close_friend_invitation':
        return 'convidou você para os amigos próximos';
      case 'season_premiere':
        return premiereText(item);
      default:
        return 'interagiu com você';
    }
  })();
  const ownerId = mine ? undefined : (target?.owner_id ?? undefined);
  let to: RouteLocationRaw | undefined;
  // Comentários e marcações abrem a resenha com a conversa.
  if (item.review && (item.kind === 'review_comment' || item.kind === 'review_mention'))
    to = reviewRoute(item.review.kind, item.review.id);
  else if (target?.type === 'entry') to = entryRoute(target.id, ownerId);
  else if (target?.type === 'character') to = characterRoute(target.id, ownerId);
  else if (target?.type === 'profile') to = { name: 'profile', params: { id: target.id } };
  return { text, to };
}

/** "Frieren 3rd Season estreia em 01/10/2027" (sem autor: o aviso é do sistema). */
function premiereText(item: AppNotification) {
  if (!item.anime) return 'Uma temporada nova estreia em breve';
  const date = formatDate(item.anime.start_date);
  return `${workTitle(item.anime)} estreia ${date ? `em ${date}` : 'em breve'}`;
}

/** Notificação do sistema, sem pessoa que a fez: mostra a capa e a frase sozinha. */
export const isSystemNotification = (item: AppNotification) => item.kind === 'season_premiere';
