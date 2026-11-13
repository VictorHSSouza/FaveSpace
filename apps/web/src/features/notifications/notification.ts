import type { SocialNotification } from '../../types/api';
export function notificationPath(item: SocialNotification): string | undefined {
  const data = item.data;
  if (data.action === 'close_friend_invitation') return '/configuracoes?aba=amigos';
  if (data.review_id && ['franchise', 'anime'].includes(data.review_kind ?? ''))
    return `/reviews/${data.review_kind}/${data.review_id}`;
  const list = data.franchise_list_id ?? data.catalog_list_id;
  if (list) return `/listas/${list}`;
  return undefined;
}
export function notificationLabel(item: SocialNotification) {
  return item.data.action === 'close_friend_invitation'
    ? 'Convite para amigos próximos'
    : item.data.action === 'comment'
      ? 'Novo comentário na sua review'
      : item.data.action === 'like'
        ? 'Sua review recebeu uma curtida'
        : item.data.action === 'share'
          ? 'Sua review foi compartilhada'
          : item.data.action === 'favorite' || item.data.type === 'list_favorited'
            ? 'Sua lista foi favoritada'
            : 'Nova atividade';
}
