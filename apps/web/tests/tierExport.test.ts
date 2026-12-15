import { describe, expect, it, vi } from 'vitest';
import { boardHeight, boardRows, fitLabel, loadCovers, type TierBoard } from '@/lib/tierExport';
import { TIER_PALETTE, isCustomColor, readableInk, tierHex } from '@/lib/format';

const board: TierBoard = {
  heading: 'Minha tier list',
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

describe('cores dos tiers', () => {
  it('usa a cor própria, a da paleta (fúcsia inclusive) ou a da posição', () => {
    const colored: TierBoard = {
      ...board,
      tiers: [
        { id: 1, name: 'S', rank: 0, color: '#1a2b3c' },
        { id: 2, name: 'A', rank: 1, color: 'fuchsia' },
        { id: 3, name: 'B', rank: 2 },
      ],
    };
    expect(boardRows(colored).map((row) => row.color)).toEqual([
      '#1a2b3c',
      TIER_PALETTE.fuchsia.hex,
      // O último tier da escala fica cinza, como a faixa "sem tier".
      TIER_PALETTE.gray.hex,
      TIER_PALETTE.gray.hex,
    ]);
  });

  it('reconhece só cores próprias no formato #rrggbb', () => {
    expect(['#A1b2C3', '#000000'].every(isCustomColor)).toBe(true);
    expect(['red', '#abc', '#12345g', 'url(#a)', null].some(isCustomColor)).toBe(false);
    expect(tierHex(0, 'gold')).toBe(TIER_PALETTE.red.hex);
  });

  it('escreve em preto nas cores claras e em branco nas escuras', () => {
    expect(readableInk('#facc15')).toBe('#000000');
    expect(readableInk('#e879f9')).toBe('#000000');
    expect(readableInk('#1a2b3c')).toBe('#ffffff');
    expect(readableInk('#0000ff')).toBe('#ffffff');
  });
});

describe('capas da imagem', () => {
  it('busca poucas por vez e tenta de novo quando a API pede para esperar', async () => {
    vi.useFakeTimers();
    let active = 0;
    let peak = 0;
    const calls = new Map<string, number>();
    vi.stubGlobal('createImageBitmap', async () => ({ close() {} }));
    vi.stubGlobal('fetch', async (input: string) => {
      const count = (calls.get(input) ?? 0) + 1;
      calls.set(input, count);
      active++;
      peak = Math.max(peak, active);
      await Promise.resolve();
      active--;
      // A primeira capa pede para esperar uma vez; as outras vêm de primeira.
      if (input.includes('cover-0') && count === 1)
        return new Response(null, { status: 429, headers: { 'Retry-After': '1' } });
      return new Response(new Blob(['png']), { status: 200 });
    });
    const items = Array.from({ length: 20 }, (_, id) => ({
      id,
      title: `${id}`,
      image: `https://s4.anilist.co/cover-${id}.png`,
      tierId: 1,
    }));

    const loading = loadCovers(items);
    await vi.advanceTimersByTimeAsync(1500);
    const covers = await loading;

    expect(covers.size).toBe(20);
    expect(peak).toBeLessThanOrEqual(6);
    vi.unstubAllGlobals();
    vi.useRealTimers();
  });
});
