import type { RouteLocationRaw } from 'vue-router';
import type { AppNotification, NotificationKind } from '@/api/types';
import { formatDate, plural, workTitle } from './format';
import { reviewRoute } from './feed';
import { characterRoute, entryRoute } from './library';

const opensReview: NotificationKind[] = ['review_comment', 'review_mention', 'followed_activity'];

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
      case 'new_follower':
        return 'começou a seguir você';
      case 'followed_activity':
        return activityText(item);
      case 'close_friend_invitation':
        return 'convidou você para os amigos próximos';
      case 'season_premiere':
        return premiereText(item);
      case 'collection_item':
        return collectionText(item);
      case 'achievement':
        return achievementText(item);
      default:
        return 'interagiu com você';
    }
  })();
  const ownerId = mine ? undefined : (target?.owner_id ?? undefined);
  let to: RouteLocationRaw | undefined;
  // Comentários e marcações abrem a resenha com a conversa.
  // Com mais de uma novidade, abre o perfil, onde estão todas.
  if (item.kind === 'followed_activity' && item.activity?.more && item.actor)
    to = { name: 'profile', params: { id: item.actor.id } };
  else if (item.kind === 'collection_item' && item.collection)
    to = { name: 'collection', params: { id: item.collection.id } };
  else if (item.kind === 'achievement') to = { name: 'profile', hash: '#conquistas' };
  else if (item.review && item.kind && opensReview.includes(item.kind))
    to = reviewRoute(item.review.kind, item.review.id);
  else if (target?.type === 'entry') to = entryRoute(target.id, ownerId);
  else if (target?.type === 'character') to = characterRoute(target.id, ownerId);
  else if (target?.type === 'profile') to = { name: 'profile', params: { id: target.id } };
  return { text, to };
}

/** "publicou uma resenha de Frieren e mais 2 novidades" */
function activityText({ activity }: AppNotification) {
  if (!activity?.title) return 'tem novidades';
  const title = workTitle({ title: activity.title, title_english: activity.title_english });
  const text =
    activity.kind === 'completed' ? `concluiu ${title}` : `publicou uma resenha de ${title}`;
  return activity.more
    ? `${text} e tem mais ${plural(activity.more, 'novidade', 'novidades')}`
    : text;
}

/** "adicionou Frieren e mais 2 itens à coleção Para chorar" */
function collectionText({ collection }: AppNotification) {
  if (!collection) return 'atualizou uma coleção que você segue';
  const { name, title, title_english, more } = collection;
  if (!title) return `atualizou a coleção ${name}`;
  const extra = more ? ` e mais ${plural(more, 'item', 'itens')}` : '';
  return `adicionou ${workTitle({ title, title_english })}${extra} à coleção ${name}`;
}

function achievementText({ achievement }: AppNotification) {
  if (!achievement) return 'Conquista desbloqueada';
  return achievement.count > 1
    ? `Você desbloqueou ${achievement.count} conquistas`
    : `Conquista desbloqueada: ${achievement.name}`;
}

const DAY = 24 * 60 * 60 * 1000;

/**
 * Junta os seguidores novos do mesmo dia numa linha só, no lugar do mais recente. Lidos e não
 * lidos ficam separados. Os outros avisos seguem na ordem, cada um na sua linha.
 */
export function groupFollowers(items: AppNotification[]): AppNotification[][] {
  const groups: AppNotification[][] = [];
  for (const item of items) {
    const group =
      item.kind === 'new_follower' &&
      groups.find(
        ([first]) =>
          first!.kind === 'new_follower' &&
          !first!.read_at === !item.read_at &&
          Date.parse(first!.created_at) - Date.parse(item.created_at) < DAY,
      );
    if (group) group.push(item);
    else groups.push([item]);
  }
  return groups;
}

/** "Ana", "Ana e Bia", "Ana, Bia e mais 3 pessoas" */
export function followerNames(items: AppNotification[]) {
  const names = items.map((item) => item.actor?.name ?? 'Alguém');
  if (names.length < 3) return names.join(' e ');
  return `${names[0]}, ${names[1]} e mais ${plural(names.length - 2, 'pessoa', 'pessoas')}`;
}

/** "Frieren 3rd Season estreia em 01/10/2027" (sem autor: o aviso é do sistema). */
function premiereText(item: AppNotification) {
  if (!item.anime) return 'Uma temporada nova estreia em breve';
  const date = formatDate(item.anime.start_date);
  return `${workTitle(item.anime)} estreia ${date ? `em ${date}` : 'em breve'}`;
}

/** Notificação do sistema, sem pessoa que a fez: mostra a capa ou o ícone e a frase sozinha. */
export const isSystemNotification = (item: AppNotification) =>
  item.kind === 'season_premiere' || item.kind === 'achievement';
