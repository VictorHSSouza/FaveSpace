import { describe, expect, it } from 'vitest';
import { boardHeight, boardRows, type TierBoard } from '@/lib/tierExport';

const board: TierBoard = {
  heading: 'Minha TierList',
  tiers: [
    { id: 2, name: 'A', rank: 2 },
    { id: 1, name: 'S', rank: 1 },
    { id: 3, name: 'B', rank: 3 },
  ],
  items: [
    { id: 10, title: 'Um', tierId: 1 },
    { id: 11, title: 'Dois', tierId: 2 },
    { id: 12, title: 'Três', tierId: null },
  ],
};

describe('tier board', () => {
  it('ordena as faixas e põe o "sem tier" no fim', () => {
    expect(boardRows(board).map((row) => row.name)).toEqual(['S', 'A', 'B', '—']);
  });

  it('no modo compacto tira as faixas vazias', () => {
    expect(boardRows(board, true).map((row) => row.name)).toEqual(['S', 'A', '—']);
  });

  it('cresce uma linha a cada 12 itens', () => {
    const many: TierBoard = {
      ...board,
      items: Array.from({ length: 13 }, (_, id) => ({ id, title: `${id}`, tierId: 1 })),
    };
    const rows = boardRows(many, true);
    expect(boardHeight(rows)).toBe(110 + 2 * 160 + 16);
  });
});
