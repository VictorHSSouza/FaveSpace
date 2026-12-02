import { describe, expect, it } from 'vitest';
import { TOP_SIZES, rowLayout, topFilename, wrapLines } from '@/lib/challengeExport';

// Cada caractere "mede" 10px.
const measure = (value: string) => value.length * 10;

describe('wrapLines', () => {
  it('quebra por palavras dentro da largura', () => {
    expect(wrapLines('Melhor casal de todos', 120, measure)).toEqual(['Melhor casal', 'de todos']);
  });

  it('corta com reticências quando passa do limite de linhas', () => {
    const lines = wrapLines('um dois tres quatro cinco seis', 80, measure, 2);
    expect(lines).toHaveLength(2);
    expect(lines[1]!.endsWith('…')).toBe(true);
    expect(measure(lines[1]!)).toBeLessThanOrEqual(80);
  });

  it('mantém uma palavra longa sozinha em vez de travar', () => {
    expect(wrapLines('Supercalifragilístico', 50, measure, 3)).toEqual(['Supercalifragilístico']);
  });
});

describe('rowLayout', () => {
  it('cabe entre cabeçalho e rodapé sem sobrepor', () => {
    for (const format of ['feed', 'story'] as const) {
      for (const count of [1, 3, 5]) {
        const rows = rowLayout(format, count, 400, 200);
        expect(rows).toHaveLength(count);
        expect(rows[0]!.y).toBeGreaterThanOrEqual(400);
        const last = rows.at(-1)!;
        expect(last.y + last.height).toBeLessThanOrEqual(TOP_SIZES[format].height - 200 + 1);
        rows
          .slice(1)
          .forEach((row, index) =>
            expect(row.y).toBeGreaterThan(rows[index]!.y + rows[index]!.height),
          );
      }
    }
  });

  it('limita a altura quando há poucas posições', () => {
    expect(rowLayout('feed', 1, 400, 200)[0]!.height).toBe(260);
  });
});

describe('topFilename', () => {
  it('marca a versão para stories', () => {
    expect(topFilename('melhor-casal', 'feed')).toBe('favespace-melhor-casal.png');
    expect(topFilename('melhor-casal', 'story')).toBe('favespace-melhor-casal-stories.png');
  });
});
