import { beforeEach, describe, expect, it, vi } from 'vitest';

let systemDark = false;
const listeners: ((event: { matches: boolean }) => void)[] = [];
vi.stubGlobal('matchMedia', () => ({
  get matches() {
    return systemDark;
  },
  addEventListener: (_: string, listener: (event: { matches: boolean }) => void) =>
    listeners.push(listener),
}));

async function load(saved?: string) {
  vi.resetModules();
  localStorage.clear();
  if (saved) localStorage.setItem('favespace.theme', saved);
  const module = await import('@/lib/theme');
  module.initTheme();
  return module;
}

describe('tema', () => {
  beforeEach(() => {
    systemDark = false;
    listeners.length = 0;
  });

  it('segue o aparelho enquanto a pessoa não escolhe', async () => {
    const { theme, isDark } = await load();
    expect(theme.value).toBe('system');
    expect(isDark.value).toBe(false);
    listeners[0]!({ matches: true });
    expect(isDark.value).toBe(true);
  });

  it('a escolha vale mais que o aparelho e fica guardada', async () => {
    const { setTheme, isDark } = await load();
    setTheme('dark');
    listeners[0]!({ matches: false });
    expect(isDark.value).toBe(true);
    expect(localStorage.getItem('favespace.theme')).toBe('dark');
  });

  it('volta a seguir o aparelho', async () => {
    const { setTheme, theme, isDark } = await load('dark');
    expect(theme.value).toBe('dark');
    setTheme('system');
    expect(isDark.value).toBe(false);
    expect(localStorage.getItem('favespace.theme')).toBeNull();
  });

  it('o atalho do topo alterna entre claro e escuro', async () => {
    const { toggleTheme, theme } = await load('light');
    toggleTheme();
    expect(theme.value).toBe('dark');
    toggleTheme();
    expect(theme.value).toBe('light');
  });
});

describe('tela de entrada em avaliação', () => {
  it('começa na minimalista, guarda a escolha e ignora valor desconhecido', async () => {
    const { loginStyle, setLoginStyle } = await load();
    expect(loginStyle.value).toBe('minimal');
    setLoginStyle('immersive');
    expect(localStorage.getItem('favespace.login-style')).toBe('immersive');
    setLoginStyle('minimal');
    expect(localStorage.getItem('favespace.login-style')).toBeNull();

    vi.resetModules();
    localStorage.setItem('favespace.login-style', 'mosaic');
    expect((await import('@/lib/theme')).loginStyle.value).toBe('mosaic');
    vi.resetModules();
    localStorage.setItem('favespace.login-style', 'outra');
    expect((await import('@/lib/theme')).loginStyle.value).toBe('minimal');
  });
});
