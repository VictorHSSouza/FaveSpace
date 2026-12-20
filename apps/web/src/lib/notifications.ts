import type { RouteLocationRaw } from 'vue-router';
import type { AppNotification, NotificationKind } from '@/api/types';
import { formatDate, plural, workTitle } from './format';
import { reviewRoute } from './feed';
import { characterRoute, entryRoute } from './library';
import { icons, type IconName } from '@/components/ui/icons';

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
      case 'challenge_opened':
      case 'challenge_ending':
      case 'challenge_results':
      case 'challenge_suggestion':
        return challengeText(item);
      case 'quote_suggestion':
        return quoteText(item);
      case 'weekly_summary':
        return weeklyText(item);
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
  else if (item.kind?.startsWith('challenge_') && item.challenge)
    to = item.challenge.more
      ? { name: 'challenges' }
      : { name: 'challenge', params: { slug: item.challenge.slug } };
  // Aprovada: abre o personagem, onde a frase já aparece. Recusada fica sem link.
  else if (item.kind === 'quote_suggestion' && item.action === 'approved' && item.quote)
    to = characterRoute(item.quote.character_id);
  else if (item.kind === 'weekly_summary' && item.weekly)
    to = { name: 'weekly-recap', params: { date: item.weekly.week_start } };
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

/** "Desafio novo: Melhor vilão", "Resultado do desafio Melhor mentor: Jiraiya em 1º" */
function challengeText({ kind, action, challenge }: AppNotification) {
  if (!challenge) return 'Um desafio tem novidades';
  const { title, more, winner, rank, reason } = challenge;
  switch (kind) {
    case 'challenge_opened':
      return more
        ? `Novos desafios: ${title} e mais ${plural(more, 'desafio', 'desafios')}`
        : `Desafio novo: ${title}`;
    case 'challenge_ending':
      return `Falta 1 dia para o desafio ${title} acabar`;
    case 'challenge_results': {
      const first = winner.length ? `: ${winner.join(' & ')} em 1º` : '';
      const mine = rank && rank > 1 ? `. Seu 1º ficou em ${rank}º` : '';
      return `Resultado do desafio ${title}${first}${mine}`;
    }
    default:
      return action === 'approved'
        ? `Sua sugestão de desafio foi aprovada: ${title}`
        : `Sua sugestão de desafio ${title} não entrou desta vez.${reason ? ` Motivo: ${reason}` : ''}`;
  }
}

/** Resposta à citação sugerida: agradece nos dois casos e não diz o motivo da recusa. */
function quoteText({ action, quote }: AppNotification) {
  const name = quote?.character_name ?? 'um personagem';
  return action === 'approved'
    ? `Sua citação de ${name} foi aprovada. Obrigado por ajudar o FaveSpace!`
    : `Sua sugestão de citação de ${name} não entrou desta vez. Obrigado por contribuir — você pode sugerir outras quando quiser.`;
}

/** "Sua semana: 2 animes concluídos e 1 seguidor novo" */
function weeklyText({ weekly }: AppNotification) {
  if (!weekly) return 'Seu resumo da semana chegou';
  const parts = [
    weekly.completed_count &&
      plural(weekly.completed_count, 'anime concluído', 'animes concluídos'),
    !weekly.completed_count && weekly.episodes && plural(weekly.episodes, 'episódio', 'episódios'),
    weekly.reviews_count && plural(weekly.reviews_count, 'resenha', 'resenhas'),
    weekly.new_followers && plural(weekly.new_followers, 'seguidor novo', 'seguidores novos'),
    weekly.achievements && plural(weekly.achievements, 'conquista', 'conquistas'),
  ].filter((part): part is string => !!part);
  if (!parts.length) return 'Seu resumo da semana chegou';
  const last = parts.pop()!;
  return `Sua semana: ${parts.length ? `${parts.join(', ')} e ${last}` : last}`;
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
  item.kind === 'season_premiere' ||
  item.kind === 'achievement' ||
  item.kind === 'weekly_summary' ||
  item.kind === 'quote_suggestion' ||
  !!item.kind?.startsWith('challenge_');

/** Ícone dos avisos do sistema sem capa: conquista, desafio, citação e resumo da semana. */
export function systemIcon(item: AppNotification): IconName | null {
  if (item.kind === 'achievement') {
    const icon = item.achievement?.icon ?? '';
    return icon in icons ? (icon as IconName) : 'trophy';
  }
  if (item.kind === 'weekly_summary') return 'chart';
  if (item.kind?.startsWith('challenge_')) return 'flag';
  if (item.kind === 'quote_suggestion') return 'quote';
  return null;
}
