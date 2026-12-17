import { describe, expect, it } from 'vitest';
import { centeredCrop, clampCrop, sourceRect, zoomAround } from '@/lib/avatarCrop';

// Foto deitada de 1000×500 numa moldura de 200 px: cobre pela altura (escala 0,4).
const W = 1000;
const H = 500;
const FRAME = 200;

describe('recorte da foto de perfil', () => {
  it('começa centrado, cobrindo a moldura', () => {
    const crop = centeredCrop(W, H, FRAME);
    expect(crop).toEqual({ zoom: 1, x: -100, y: 0 });
    expect(sourceRect(crop, W, H, FRAME)).toEqual({ sx: 250, sy: 0, size: 500 });
  });

  it('não deixa a moldura com borda vazia', () => {
    expect(clampCrop({ zoom: 1, x: 50, y: 30 }, W, H, FRAME)).toEqual({ zoom: 1, x: 0, y: 0 });
    expect(clampCrop({ zoom: 1, x: -999, y: -30 }, W, H, FRAME)).toEqual({
      zoom: 1,
      x: -200,
      y: 0,
    });
    expect(clampCrop({ zoom: 9, x: 0, y: 0 }, W, H, FRAME).zoom).toBe(4);
    expect(clampCrop({ zoom: 0.2, x: 0, y: 0 }, W, H, FRAME).zoom).toBe(1);
  });

  it('o zoom mantém no meio o que estava no meio', () => {
    const crop = zoomAround(centeredCrop(W, H, FRAME), 2, W, H, FRAME);
    const { sx, sy, size } = sourceRect(crop, W, H, FRAME);
    expect(size).toBe(250);
    expect(sx + size / 2).toBeCloseTo(W / 2);
    expect(sy + size / 2).toBeCloseTo(H / 2);
  });
});
