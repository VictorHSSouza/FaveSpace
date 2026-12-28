import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { completionFields, completionLabel, completionValue, localFields } from '@/lib/completion';

/** O Node relê `TZ` a cada mudança: dá para conferir a mesma conclusão em fusos diferentes. */
const inZone = (zone: string) => vi.stubEnv('TZ', zone);

beforeEach(() => inZone('America/Sao_Paulo'));
afterEach(() => vi.unstubAllEnvs());

const late = { completed_at: '2026-12-01', completed_time: '2026-12-01T03:30:00Z' };

describe('conclusão com hora', () => {
  it('mostra o dia e a hora no fuso do aparelho', () => {
    expect(completionLabel(late)).toBe('Terminou em 01/12/2026 às 00:30');
    inZone('America/Manaus');
    expect(completionLabel(late)).toBe('Terminou em 30/11/2026 às 23:30');
    inZone('Europe/Lisbon');
    expect(completionFields(late)).toEqual({ day: '2026-12-01', time: '03:30' });
  });

  it('envia o instante certo em cada fuso e volta ao mesmo valor', () => {
    const fields = { day: '2026-12-28', time: '21:40' };
    expect(completionValue(fields)).toBe('2026-12-29T00:40:00.000Z');
    inZone('America/Manaus');
    const value = completionValue(fields)!;
    expect(value).toBe('2026-12-29T01:40:00.000Z');
    expect(localFields(new Date(value))).toEqual(fields);
  });

  it('sem hora, o dia não muda com o fuso', () => {
    for (const zone of ['America/Sao_Paulo', 'Asia/Tokyo', 'Pacific/Honolulu']) {
      inZone(zone);
      expect(completionValue({ day: '2024-03-01', time: '' })).toBe('2024-03-01');
      expect(completionLabel({ completed_at: '2024-03-01', completed_time: null })).toBe(
        'Terminou em 01/03/2024',
      );
    }
    expect(completionValue({ day: '', time: '10:00' })).toBeNull();
    expect(completionLabel({ completed_at: null })).toBe('');
  });
});
