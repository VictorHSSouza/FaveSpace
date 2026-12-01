import type { RouteLocationRaw } from 'vue-router';
import type { AppNotification } from '@/api/types';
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
      case 'list_favorite':
        return 'salvou um anime da sua biblioteca';
      case 'follow_requested':
        return 'pediu para seguir você';
      case 'follow_accepted':
        return 'aceitou seu pedido para seguir';
      case 'close_friend_invitation':
        return 'convidou você para os amigos próximos';
      default:
        return 'interagiu com você';
    }
  })();
  const ownerId = mine ? undefined : (target?.owner_id ?? undefined);
  let to: RouteLocationRaw | undefined;
  if (target?.type === 'entry') to = entryRoute(target.id, ownerId);
  else if (target?.type === 'character') to = characterRoute(target.id, ownerId);
  else if (target?.type === 'profile') to = { name: 'profile', params: { id: target.id } };
  return { text, to };
}
