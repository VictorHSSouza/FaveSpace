import { expect, test, type Page } from '@playwright/test';
import { seedBrowser, type Fixtures } from './setup';
let fixtures: Fixtures;
async function login(page: Page, role = 'owner') {
  await page.goto('/entrar');
  await page.getByLabel('E-mail', { exact: true }).fill(`${role}@integration.example.test`);
  await page.getByLabel('Senha', { exact: true }).fill('integration-password123');
  await page.getByRole('button', { name: 'Entrar', exact: true }).click();
  await expect(page).toHaveURL(/\/inicio$/);
}
async function editor(page: Page) {
  await page.goto(`/listas/${fixtures.list_id}`);
  await page.getByRole('button', { name: 'Atualizar lista', exact: true }).click();
}
async function save(page: Page) {
  await page.getByRole('button', { name: 'Salvar', exact: true }).click();
  await expect(page.getByRole('dialog')).not.toBeVisible();
}
test.beforeEach(() => {
  fixtures = seedBrowser();
});
test('cookies, CSRF, restauração e encerramento de sessão', async ({ page, context }) => {
  let csrf = false;
  page.on('request', (request) => {
    if (request.url().endsWith('/api/v1/login')) csrf = Boolean(request.headers()['x-xsrf-token']);
  });
  await login(page);
  expect(csrf).toBe(true);
  expect((await context.cookies()).some((cookie) => cookie.name === 'XSRF-TOKEN')).toBe(true);
  await page.reload();
  await expect(page.getByRole('heading', { name: 'Início', exact: true })).toBeVisible();
  await page.getByRole('button', { name: 'Sair da conta', exact: true }).click();
  await expect(page).toHaveURL(/\/entrar$/);
  await page.goto('/minha-lista');
  await expect(page).toHaveURL(/\/entrar\?redirect=/);
});
test('catálogo busca pela URL e lista persiste nota e nova versão', async ({ page }) => {
  await login(page);
  await page.goto('/explorar');
  await page.getByRole('searchbox', { name: 'Buscar no catálogo' }).fill('Integration');
  await expect(page).toHaveURL(/q=Integration/);
  await expect(page.getByRole('heading', { name: 'Integration anime' })).toBeVisible();
  await editor(page);
  await page.getByLabel('Nota pessoal', { exact: true }).fill('8.5');
  const text = 'Review do navegador. <script>window.injected = true</script>';
  await page.getByLabel('Review', { exact: true }).fill(text);
  await save(page);
  await page.reload();
  await expect(page.getByText(text, { exact: true })).toBeVisible();
  expect(await page.evaluate(() => 'injected' in window)).toBe(false);
  await page.getByRole('link', { name: /Ver review · versão/ }).click();
  await expect(page.getByText('Versão 2 · Atual', { exact: false })).toBeVisible();
});
test('conflito entre abas preserva rascunho e exige revisão', async ({ page, browser }) => {
  await login(page);
  await editor(page);
  await page.getByLabel('Review', { exact: true }).fill('Rascunho da primeira aba');
  const context = await browser.newContext({ baseURL: 'http://localhost:3079' });
  try {
    const other = await context.newPage();
    await login(other);
    await editor(other);
    await other.getByLabel('Review', { exact: true }).fill('Versão da segunda aba');
    await save(other);
    await page.getByRole('button', { name: 'Salvar', exact: true }).click();
    await expect(page.getByText('Seu rascunho foi preservado.', { exact: false })).toBeVisible();
    await expect(page.getByLabel('Review', { exact: true })).toHaveValue(
      'Rascunho da primeira aba',
    );
    await page.getByRole('button', { name: 'Recarregar dados para revisar' }).click();
    await expect(
      page.getByText('Dados atualizados. Revise os campos antes de salvar novamente.'),
    ).toBeVisible();
    await save(page);
    await expect(page.getByText('Rascunho da primeira aba', { exact: true })).toBeVisible();
  } finally {
    await context.close();
  }
});
test('audiência privada remove acesso de outra conta', async ({ page, browser }) => {
  await login(page, 'member');
  await page.goto(`/listas/${fixtures.list_id}`);
  await expect(page.getByText('Initial opinion', { exact: true })).toBeVisible();
  const context = await browser.newContext({ baseURL: 'http://localhost:3079' });
  try {
    const owner = await context.newPage();
    await login(owner);
    await editor(owner);
    await owner.getByLabel('Audiência da lista', { exact: true }).selectOption('private');
    await save(owner);
    await page.reload();
    await expect(page.getByText('Initial opinion', { exact: true })).not.toBeVisible();
    await expect(page.getByRole('alert')).toBeVisible();
  } finally {
    await context.close();
  }
});
test('convite direcional é aceito sem criar follow', async ({ page, browser }) => {
  await login(page);
  await page.goto(`/perfil/${fixtures.member_id}`);
  await page.getByRole('button', { name: 'Convidar para minha audiência' }).click();
  await expect(
    page.getByText('Convite enviado para sua audiência de amigos próximos.'),
  ).toBeVisible();
  const context = await browser.newContext({ baseURL: 'http://localhost:3079' });
  try {
    const member = await context.newPage();
    await login(member, 'member');
    await member.goto('/configuracoes?aba=amigos');
    await member.getByRole('tab', { name: 'Recebidos' }).click();
    await member.getByRole('button', { name: 'Aceitar', exact: true }).click();
    await member.goto(`/perfil/${fixtures.owner_id}`);
    await expect(
      member.getByText('Você faz parte da audiência de amigos próximos desta pessoa.'),
    ).toBeVisible();
    await expect(member.getByRole('button', { name: 'Seguir', exact: true })).toBeVisible();
  } finally {
    await context.close();
  }
});
test('temas, navegação e largura responsiva', async ({ page }) => {
  await login(page);
  await page.goto('/configuracoes?aba=aparencia');
  await page.getByLabel('Tema', { exact: true }).selectOption('dark');
  await expect(page.locator('html')).toHaveAttribute('data-theme', 'dark');
  await page.reload();
  await expect(page.locator('html')).toHaveAttribute('data-theme', 'dark');
  for (const width of [320, 390, 768, 1440]) {
    await page.setViewportSize({ width, height: 900 });
    await page.goto('/explorar');
    await expect(page.getByRole('heading', { name: 'Explorar', exact: true })).toBeVisible();
    expect(
      await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth),
    ).toBe(true);
  }
  await page.setViewportSize({ width: 390, height: 844 });
  await page
    .getByRole('navigation', { name: 'Principal no celular' })
    .getByRole('link', { name: 'Início', exact: true })
    .click();
  await expect(page.getByRole('heading', { name: 'Início', exact: true })).toBeVisible();
  await expect(page.getByText('Nenhuma atividade por aqui', { exact: true })).toBeVisible();
  await page.screenshot({ path: 'test-results/mobile-feed.png', fullPage: true });
});
test('moderação não é exposta sem permissão', async ({ page }) => {
  await login(page);
  await page.goto('/moderacao');
  await expect(page).toHaveURL(/\/inicio$/);
  await expect(page.getByRole('link', { name: 'Moderação', exact: true })).not.toBeVisible();
});
