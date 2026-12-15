import { describe, expect, it } from 'vitest';
import type { ChatMessage, Conversation } from '@/api/types';
import {
  attachmentRoute,
  conversationPreview,
  dayLabel,
  mergeMessages,
  messageRows,
  seenMessageId,
} from '@/lib/messages';

const message = (id: number, sender: number, extra: Partial<ChatMessage> = {}): ChatMessage => ({
  id,
  conversation_id: 1,
  sender_id: sender,
  body: `m${id}`,
  status: 'sent',
  attachment: null,
  created_at: '2026-12-15T12:00:00Z',
  ...extra,
});

const conversation = (last: Conversation['last_message']): Conversation => ({
  id: 1,
  other: { id: 2, name: 'Bia', username: null, avatar: null },
  state: 'active',
  blocked: false,
  can_send: true,
  send_blocker: null,
  unread_count: 0,
  other_last_read_message_id: null,
  last_message: last,
  last_message_at: '2026-12-15T12:00:00Z',
});

describe('mensagens', () => {
  it('mostra "Visto" só na última mensagem minha que a outra pessoa leu', () => {
    const list = [message(1, 7), message(2, 2), message(3, 7), message(4, 7)];
    expect(seenMessageId(list, 7, 3)).toBe(3);
    expect(seenMessageId(list, 7, 4)).toBe(4);
    expect(seenMessageId(list, 7, 2)).toBe(1);
    expect(seenMessageId(list, 7, null)).toBeNull();
    expect(seenMessageId([message(5, 2)], 7, 5)).toBeNull();
  });

  it('junta páginas sem repetir e troca a versão apagada', () => {
    const merged = mergeMessages(
      [message(2, 7), message(3, 7)],
      [message(1, 2), message(3, 7, { status: 'deleted', body: null })],
    );
    expect(merged.map((item) => item.id)).toEqual([1, 2, 3]);
    expect(merged[2].status).toBe('deleted');
  });

  it('agrupa mensagens seguidas da mesma pessoa', () => {
    const at = (time: string) => ({ created_at: `2026-12-15T${time}:00Z` });
    const rows = messageRows([
      message(1, 7, at('12:00')),
      message(2, 7, at('12:03')),
      message(3, 2, at('12:04')),
      message(4, 2, at('12:20')),
    ]);
    expect(rows.map(({ first, last }) => [first, last])).toEqual([
      [true, false],
      [false, true],
      [true, true],
      [true, true],
    ]);
    expect(rows.map(({ day }) => !!day)).toEqual([true, false, false, false]);
  });

  it('descreve a última mensagem da lista', () => {
    const base = { id: 9, created_at: '', attachment_type: null, status: 'sent' as const };
    expect(conversationPreview(conversation({ ...base, sender_id: 7, preview: 'Oi' }), 7)).toBe(
      'Você: Oi',
    );
    expect(
      conversationPreview(
        conversation({ ...base, sender_id: 2, preview: null, attachment_type: 'review' }),
        7,
      ),
    ).toBe('Enviou uma resenha');
    expect(
      conversationPreview(
        conversation({ ...base, sender_id: 2, preview: null, status: 'deleted' }),
        7,
      ),
    ).toBe('Mensagem apagada');
    expect(conversationPreview(conversation(null), 7)).toBe('');
  });

  it('separa os dias como Hoje, Ontem ou a data', () => {
    const now = new Date(2026, 11, 15, 10);
    expect(dayLabel(new Date(2026, 11, 15, 1).toISOString(), now)).toBe('Hoje');
    expect(dayLabel(new Date(2026, 11, 14, 23).toISOString(), now)).toBe('Ontem');
    expect(dayLabel(new Date(2026, 10, 2).toISOString(), now)).toBe('2 de novembro');
    expect(dayLabel(new Date(2025, 10, 2).toISOString(), now)).toBe('2 de novembro de 2025');
  });

  it('leva cada cartão para a página certa', () => {
    expect(attachmentRoute({ type: 'review', available: false })).toBeNull();
    expect(
      attachmentRoute({
        type: 'tiers',
        available: true,
        kind: 'character',
        owner: { id: 4, name: 'Ana', avatar: null },
      }),
    ).toEqual({ name: 'user-tiers', params: { id: 4 }, query: { aba: 'personagens' } });
    expect(
      attachmentRoute({
        type: 'review',
        available: true,
        kind: 'anime',
        id: 8,
        author: null,
        title: null,
        image: null,
        excerpt: null,
        contains_spoilers: false,
      }),
    ).toEqual({ name: 'review', params: { tipo: 'temporada', id: '8' } });
  });
});
