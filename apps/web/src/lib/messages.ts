import type { RouteLocationRaw } from 'vue-router';
import type {
  ChatMessage,
  Conversation,
  MessageAttachment,
  MessageAttachmentType,
} from '@/api/types';
import { characterRoute, animeRoute } from './library';
import { reviewRoute } from './feed';
import { ApiError, errorMessage } from './http';

const attachmentNouns: Record<MessageAttachmentType, string> = {
  franchise: 'um anime',
  character: 'um personagem',
  review: 'uma resenha',
  tiers: 'uma tier list',
};

const tierTabs = { franchise: undefined, anime: 'temporadas', character: 'personagens' } as const;

/** Texto da conversa na lista: a última mensagem, ou o que ela levou. */
export function conversationPreview(conversation: Conversation, viewerId: number): string {
  const last = conversation.last_message;
  if (!last) return '';
  const mine = last.sender_id === viewerId ? 'Você: ' : '';
  if (last.status === 'deleted') return `${mine}Mensagem apagada`;
  if (last.status === 'hidden') return 'Mensagem removida pela moderação';
  if (last.preview) return `${mine}${last.preview}`;
  return last.attachment_type ? `${mine}Enviou ${attachmentNouns[last.attachment_type]}` : '';
}

/**
 * A última mensagem minha que a outra pessoa já leu: só ela ganha o "Visto", como nos
 * aplicativos de conversa.
 */
export function seenMessageId(
  messages: ChatMessage[],
  viewerId: number,
  otherLastRead: number | null,
): number | null {
  if (!otherLastRead) return null;
  for (let index = messages.length - 1; index >= 0; index--) {
    const message = messages[index];
    if (message.sender_id === viewerId && message.id <= otherLastRead) return message.id;
  }
  return null;
}

/** Junta páginas de mensagens sem repetir e em ordem. */
export function mergeMessages(current: ChatMessage[], incoming: ChatMessage[]): ChatMessage[] {
  const byId = new Map(current.map((message) => [message.id, message]));
  for (const message of incoming) byId.set(message.id, message);
  return [...byId.values()].sort((a, b) => a.id - b.id);
}

/** Separador de dia ("Hoje", "Ontem" ou a data) antes da primeira mensagem de cada dia. */
export function dayLabel(value: string, now = new Date()): string {
  const date = new Date(value);
  const start = (day: Date) => new Date(day.getFullYear(), day.getMonth(), day.getDate()).getTime();
  const days = Math.round((start(now) - start(date)) / 86_400_000);
  if (days === 0) return 'Hoje';
  if (days === 1) return 'Ontem';
  return new Intl.DateTimeFormat('pt-BR', {
    day: 'numeric',
    month: 'long',
    ...(date.getFullYear() === now.getFullYear() ? {} : { year: 'numeric' }),
  }).format(date);
}

export const timeOfDay = (value: string) =>
  new Intl.DateTimeFormat('pt-BR', { hour: '2-digit', minute: '2-digit' }).format(new Date(value));

export interface MessageRow {
  message: ChatMessage;
  /** Separador de dia antes da mensagem; vazio quando é o mesmo dia da anterior. */
  day: string;
  /** Início e fim de uma sequência da mesma pessoa, com até 5 minutos entre as mensagens. */
  first: boolean;
  last: boolean;
}

/** Junta mensagens seguidas da mesma pessoa: foto e hora aparecem uma vez por sequência. */
export function messageRows(messages: ChatMessage[], now = new Date()): MessageRow[] {
  const day = (message: ChatMessage) => dayLabel(message.created_at, now);
  const together = (a?: ChatMessage, b?: ChatMessage) =>
    !!a &&
    !!b &&
    a.sender_id === b.sender_id &&
    day(a) === day(b) &&
    Date.parse(b.created_at) - Date.parse(a.created_at) <= 5 * 60_000;
  return messages.map((message, index) => {
    const previous = messages[index - 1];
    return {
      message,
      day: !previous || day(previous) !== day(message) ? day(message) : '',
      first: !together(previous, message),
      last: !together(message, messages[index + 1]),
    };
  });
}

/** Para onde leva o cartão de um anexo (nada quando está indisponível). */
export function attachmentRoute(attachment: MessageAttachment): RouteLocationRaw | null {
  if (!attachment.available) return null;
  switch (attachment.type) {
    case 'franchise':
      return animeRoute(attachment.id);
    case 'character':
      return characterRoute(attachment.id);
    case 'review':
      return reviewRoute(attachment.kind, attachment.id);
    case 'tiers': {
      const aba = tierTabs[attachment.kind];
      return { name: 'user-tiers', params: { id: attachment.owner.id }, query: aba ? { aba } : {} };
    }
  }
}

export const attachmentLabel = (type: MessageAttachmentType) => attachmentNouns[type];

/** O motivo que a API deu (quem não pode receber, limite do dia...) ou a mensagem padrão. */
export function messageError(error: unknown): string {
  if (error instanceof ApiError && error.status === 422) {
    const first = Object.values(error.fields)[0]?.[0];
    if (first) return first;
    if (error.body.message) return error.body.message;
  }
  return errorMessage(error);
}
