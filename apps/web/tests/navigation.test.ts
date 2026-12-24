import { describe, expect, it } from 'vitest';
import {
  countBadge,
  isActivePath,
  mainNavigation,
  shortcutNavigation,
} from '@/components/layout/navigation';
import { isKeyboardOpen } from '@/lib/keyboard';

describe('atalhos do celular', () => {
  it('são cinco telas do menu, com nome curto', () => {
    expect(shortcutNavigation.map((item) => item.label)).toEqual([
      'Home',
      'Explorar',
      'Biblioteca',
      'Feed',
      'Mensagens',
    ]);
    const menu = mainNavigation.map((item) => item.to);
    expect(shortcutNavigation.every((item) => menu.includes(item.to))).toBe(true);
  });

  it('marca a tela aberta e as que ficam dentro dela', () => {
    expect(isActivePath('/', '/')).toBe(true);
    expect(isActivePath('/', '/feed')).toBe(false);
    expect(isActivePath('/mensagens', '/mensagens/3')).toBe(true);
    expect(isActivePath('/admin/denuncias', '/admin/equipe')).toBe(true);
  });

  it('mostra o número só quando há algo, até 99', () => {
    expect([0, 3, 99, 100].map(countBadge)).toEqual(['', '3', '99', '99+']);
  });
});

describe('teclado do celular', () => {
  it('conta como aberto só com um campo em foco e a tela bem menor', () => {
    expect(isKeyboardOpen(true, 780, 460)).toBe(true);
    expect(isKeyboardOpen(false, 780, 460)).toBe(false);
    // A barra de endereço do navegador some e volta ao rolar.
    expect(isKeyboardOpen(true, 780, 720)).toBe(false);
  });
});
