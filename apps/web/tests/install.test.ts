import { describe, expect, it } from 'vitest';
import { isIos } from '@/composables/useInstall';

describe('isIos', () => {
  it('reconhece iPhone e o iPad que se apresenta como Mac', () => {
    expect(isIos('Mozilla/5.0 (iPhone; CPU iPhone OS 18_4 like Mac OS X)', 5)).toBe(true);
    expect(isIos('Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7)', 5)).toBe(true);
  });

  it('não confunde com Mac, Android e Windows com tela de toque', () => {
    expect(isIos('Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7)', 0)).toBe(false);
    expect(isIos('Mozilla/5.0 (Linux; Android 16; Pixel 9)', 5)).toBe(false);
    expect(isIos('Mozilla/5.0 (Windows NT 10.0; Win64; x64)', 10)).toBe(false);
  });
});
