import { describe, expect, it } from 'vitest';
import { boardHeight, boardRows, fitLabel, type TierBoard } from '@/lib/tierExport';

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

describe('nome do tier na imagem', () => {
  // Cada caractere ocupa 0,6 do tamanho da fonte.
  const fake = { font: 'bold 44px system-ui' };
  const measureText = (text: string) => ({
    width: text.length * 0.6 * Number(/(\d+)px/.exec(fake.font)![1]),
  });
  const ctx = Object.assign(fake, { measureText }) as unknown as CanvasRenderingContext2D;

  it('nomes curtos ficam grandes numa linha', () => {
    expect(fitLabel(ctx, 'S', 96, 144)).toEqual({ size: 44, lines: ['S'] });
  });

  it('nomes longos diminuem e quebram por palavra', () => {
    const label = fitLabel(ctx, 'Obra-prima absoluta', 96, 144);
    expect(label.size).toBeLessThan(44);
    expect(label.lines.length).toBeGreaterThan(1);
    expect(label.lines.join(' ').replace(/\s+/g, ' ')).toContain('absoluta');
  });

  it('o que não cabe nem no menor tamanho termina em reticências', () => {
    const label = fitLabel(ctx, 'palavra '.repeat(30).trim(), 96, 40);
    expect(label.size).toBe(14);
    expect(label.lines.at(-1)?.endsWith('…')).toBe(true);
  });
});
