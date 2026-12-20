import { describe, expect, it } from 'vitest';
import type { AppNotification } from '@/api/types';
import {
  describeNotification,
  followerNames,
  groupFollowers,
  isSystemNotification,
  systemIcon,
} from '@/lib/notifications';

const base: AppNotification = {
  id: 'a',
  kind: 'review_like',
  action: 'like',
  read_at: null,
  created_at: '2026-12-01T10:00:00Z',
  actor: { id: 7, name: 'Marina', username: 'marina', avatar: null },
  target: { type: 'entry', id: 40, owner_id: 1 },
  excerpt: null,
  follow_request_id: null,
};

describe('describeNotification', () => {
  it('fala da minha resenha e leva à minha entrada', () => {
    expect(describeNotification(base, 1)).toEqual({
      text: 'curtiu sua resenha',
      to: { name: 'entry', params: { id: 40 } },
    });
  });

  it('leva à entrada dentro do perfil de quem é dono da resenha', () => {
    const item = { ...base, kind: 'review_comment' as const };
    expect(describeNotification(item, 2)).toEqual({
      text: 'comentou em uma resenha',
      to: { name: 'user-entry', params: { userId: 1, id: 40 } },
    });
  });

  it('comentários e marcações abrem a tela da resenha', () => {
    const review = { kind: 'franchise' as const, id: 12 };
    expect(describeNotification({ ...base, kind: 'review_mention', review }, 2)).toEqual({
      text: 'marcou você em um comentário',
      to: { name: 'review', params: { tipo: 'anime', id: '12' } },
    });
    expect(describeNotification({ ...base, kind: 'review_comment', review }, 1).to).toEqual({
      name: 'review',
      params: { tipo: 'anime', id: '12' },
    });
  });

  it('abre personagens e perfis', () => {
    const character = { ...base, target: { type: 'character' as const, id: 9, owner_id: 1 } };
    expect(describeNotification(character, 1).to).toEqual({ name: 'character', params: { id: 9 } });
    const request = {
      ...base,
      kind: 'follow_requested' as const,
      target: { type: 'profile' as const, id: 7, owner_id: null },
    };
    expect(describeNotification(request, 1)).toEqual({
      text: 'pediu para seguir você',
      to: { name: 'profile', params: { id: 7 } },
    });
  });
});

describe('aviso de estreia', () => {
  it('fala da temporada e leva à entrada, sem autor', () => {
    const item: AppNotification = {
      ...base,
      kind: 'season_premiere',
      action: 'premiere',
      actor: null,
      target: { type: 'entry', id: 120, owner_id: 1 },
      anime: {
        id: 9,
        title: 'Sousou no Frieren 3rd Season',
        title_english: 'Frieren Season 3',
        start_date: '2027-10-01',
      },
    };
    expect(describeNotification(item, 1)).toEqual({
      text: 'Frieren Season 3 estreia em 01/10/2027',
      to: { name: 'entry', params: { id: 120 } },
    });
    expect(isSystemNotification(item)).toBe(true);
    expect(isSystemNotification(base)).toBe(false);
  });
});

describe('coleções e conquistas', () => {
  const item = {
    ...base,
    kind: 'collection_item' as const,
    target: { type: 'profile' as const, id: 7, owner_id: null },
    collection: { id: 3, name: 'Para chorar', title: 'Sousou', title_english: 'Frieren', more: 0 },
  };
  const text = (patch: Partial<typeof item.collection>) =>
    describeNotification({ ...item, collection: { ...item.collection, ...patch } }, 1).text;

  it('diz o que entrou e leva à coleção', () => {
    expect(describeNotification(item, 1)).toEqual({
      text: 'adicionou Frieren à coleção Para chorar',
      to: { name: 'collection', params: { id: 3 } },
    });
    expect(text({ more: 1 })).toBe('adicionou Frieren e mais 1 item à coleção Para chorar');
    expect(text({ title: null as never })).toBe('atualizou a coleção Para chorar');
  });

  it('conquista é aviso do sistema e abre a seção do perfil', () => {
    const earned: AppNotification = {
      ...base,
      kind: 'achievement',
      actor: null,
      target: null,
      achievement: { name: 'Influente', icon: 'heart', count: 1 },
    };
    expect(isSystemNotification(earned)).toBe(true);
    expect(describeNotification(earned, 1)).toEqual({
      text: 'Conquista desbloqueada: Influente',
      to: { name: 'profile', hash: '#conquistas' },
    });
    earned.achievement!.count = 3;
    expect(describeNotification(earned, 1).text).toBe('Você desbloqueou 3 conquistas');
  });
});

describe('desafios e resumo da semana', () => {
  const challenge = (
    kind: AppNotification['kind'],
    extra: Partial<NonNullable<AppNotification['challenge']>> = {},
    action: string | null = kind,
  ): AppNotification => ({
    ...base,
    kind,
    action,
    actor: null,
    target: null,
    challenge: {
      slug: 'melhor-mentor',
      title: 'Melhor mentor',
      more: 0,
      winner: [],
      rank: null,
      ...extra,
    },
  });

  it('são avisos do sistema, com ícone, e abrem o desafio', () => {
    const opened = challenge('challenge_opened', {}, 'opened');
    expect(isSystemNotification(opened)).toBe(true);
    expect(systemIcon(opened)).toBe('flag');
    expect(describeNotification(opened, 1)).toEqual({
      text: 'Desafio novo: Melhor mentor',
      to: { name: 'challenge', params: { slug: 'melhor-mentor' } },
    });
    expect(describeNotification(challenge('challenge_opened', { more: 2 }, 'opened'), 1)).toEqual({
      text: 'Novos desafios: Melhor mentor e mais 2 desafios',
      to: { name: 'challenges' },
    });
    expect(describeNotification(challenge('challenge_ending', {}, 'ending'), 1).text).toBe(
      'Falta 1 dia para o desafio Melhor mentor acabar',
    );
  });

  it('o resultado diz o 1º lugar e, se for outro, onde ficou o meu', () => {
    const won = challenge('challenge_results', { winner: ['Jiraiya'], rank: 1 }, 'results');
    expect(describeNotification(won, 1).text).toBe(
      'Resultado do desafio Melhor mentor: Jiraiya em 1º',
    );
    const lost = challenge('challenge_results', { winner: ['Ana', 'Bia'], rank: 3 }, 'results');
    expect(describeNotification(lost, 1).text).toBe(
      'Resultado do desafio Melhor mentor: Ana & Bia em 1º. Seu 1º ficou em 3º',
    );
    expect(describeNotification(challenge('challenge_suggestion', {}, 'rejected'), 1).text).toBe(
      'Sua sugestão de desafio Melhor mentor não entrou desta vez.',
    );
    const reason = { reason: 'Já existe um desafio parecido.' };
    expect(
      describeNotification(challenge('challenge_suggestion', reason, 'rejected'), 1).text,
    ).toBe(
      'Sua sugestão de desafio Melhor mentor não entrou desta vez. Motivo: Já existe um desafio parecido.',
    );
    expect(describeNotification(challenge('challenge_suggestion', {}, 'approved'), 1).text).toBe(
      'Sua sugestão de desafio foi aprovada: Melhor mentor',
    );
  });

  it('a resposta à citação sugerida agradece e só a aprovada leva ao personagem', () => {
    const quote = (action: string): AppNotification => ({
      ...base,
      kind: 'quote_suggestion',
      action,
      actor: null,
      target: null,
      quote: { id: 9, character_id: 42, character_name: 'Naruto Uzumaki' },
    });
    const approved = quote('approved');
    expect(isSystemNotification(approved)).toBe(true);
    expect(systemIcon(approved)).toBe('quote');
    expect(describeNotification(approved, 1)).toEqual({
      text: 'Sua citação de Naruto Uzumaki foi aprovada. Obrigado por ajudar o FaveSpace!',
      to: { name: 'character', params: { id: 42 } },
    });
    expect(describeNotification(quote('rejected'), 1)).toEqual({
      text: 'Sua sugestão de citação de Naruto Uzumaki não entrou desta vez. Obrigado por contribuir — você pode sugerir outras quando quiser.',
      to: undefined,
    });
  });

  it('o resumo da semana diz só o que aconteceu e abre a página da semana', () => {
    const summary: AppNotification = {
      ...base,
      kind: 'weekly_summary',
      action: 'weekly_summary',
      actor: null,
      target: null,
      weekly: {
        week_start: '2026-12-07',
        completed_count: 2,
        episodes: 40,
        reviews_count: 0,
        new_followers: 1,
        achievements: 1,
      },
    };
    expect(systemIcon(summary)).toBe('chart');
    expect(describeNotification(summary, 1)).toEqual({
      text: 'Sua semana: 2 animes concluídos, 1 seguidor novo e 1 conquista',
      to: { name: 'weekly-recap', params: { date: '2026-12-07' } },
    });
    summary.weekly = { ...summary.weekly!, completed_count: 0, new_followers: 0, achievements: 0 };
    expect(describeNotification(summary, 1).text).toBe('Sua semana: 40 episódios');
  });
});

describe('seguidores novos e novidades de quem eu acompanho', () => {
  const activity = {
    ...base,
    kind: 'followed_activity' as const,
    review: { kind: 'franchise' as const, id: 12 },
    activity: { kind: 'reviewed' as const, title: 'Frieren', title_english: null, more: 0 },
  };

  it('diz o que a pessoa fez e leva à resenha ou à biblioteca dela', () => {
    expect(describeNotification(activity, 1)).toEqual({
      text: 'publicou uma resenha de Frieren',
      to: { name: 'review', params: { tipo: 'anime', id: '12' } },
    });
    const completed = {
      ...activity,
      review: null,
      target: { type: 'entry' as const, id: 40, owner_id: 7 },
      activity: { ...activity.activity, kind: 'completed' as const },
    };
    expect(describeNotification(completed, 1)).toEqual({
      text: 'concluiu Frieren',
      to: { name: 'user-entry', params: { userId: 7, id: 40 } },
    });
  });

  it('com mais de uma novidade, abre o perfil', () => {
    const more = { ...activity, activity: { ...activity.activity, more: 2 } };
    expect(describeNotification(more, 1)).toEqual({
      text: 'publicou uma resenha de Frieren e tem mais 2 novidades',
      to: { name: 'profile', params: { id: 7 } },
    });
  });

  it('junta os seguidores do mesmo dia, sem misturar lidos e não lidos', () => {
    const follower = (id: string, created_at: string, read_at: string | null = null) => ({
      ...base,
      id,
      created_at,
      read_at,
      kind: 'new_follower' as const,
      actor: { id: 1, name: id, username: null, avatar: null },
    });
    const list = [
      follower('Ana', '2026-12-10T12:00:00Z'),
      base,
      follower('Bia', '2026-12-10T10:00:00Z'),
      follower('Caio', '2026-12-10T09:00:00Z', '2026-12-10T09:30:00Z'),
      follower('Duda', '2026-12-08T09:00:00Z'),
    ];
    expect(groupFollowers(list).map((group) => group.map((item) => item.id))).toEqual([
      ['Ana', 'Bia'],
      ['a'],
      ['Caio'],
      ['Duda'],
    ]);
    const names = (count: number) =>
      followerNames(list.filter((i) => i.id !== 'a').slice(0, count));
    expect([names(1), names(2), names(3), names(4)]).toEqual([
      'Ana',
      'Ana e Bia',
      'Ana, Bia e mais 1 pessoa',
      'Ana, Bia e mais 2 pessoas',
    ]);
  });
});
