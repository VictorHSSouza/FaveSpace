import { describe, expect, it } from 'vitest';
import type { AppNotification } from '@/api/types';
import { describeNotification, isSystemNotification } from '@/lib/notifications';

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
