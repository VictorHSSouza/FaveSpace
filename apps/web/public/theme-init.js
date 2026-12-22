// Aplica o tema antes da renderização para evitar o flash de tema incorreto.
try {
  const saved = localStorage.getItem('favespace.theme');
  const dark = saved ? saved === 'dark' : matchMedia('(prefers-color-scheme: dark)').matches;
  document.documentElement.classList.toggle('dark', dark);
  // A barra do sistema acompanha o fundo do site (ver src/lib/theme.ts).
  if (dark) document.querySelector('meta[name="theme-color"]').content = '#000000';
} catch {
  // Sem localStorage (modo privado ou bloqueado): fica o tema do sistema.
}
