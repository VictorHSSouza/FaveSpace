import { expect, test, type Page } from '@playwright/test';
import { seedBrowser, type Fixtures } from './setup';
import { DatabaseSync } from 'node:sqlite';
import { browserOrigin, database } from './environment';
let fixtures: Fixtures;
async function login(page: Page, role = 'owner') {
  await page.goto('/entrar');
  await page.getByLabel('E-mail', { exact: true }).fill(`${role}@integration.example.test`);
  await page.getByLabel('Senha', { exact: true }).fill('integration-password123');
  await page.getByRole('button', { name: 'Entrar', exact: true }).click();
  await expect(page).toHaveURL(/\/inicio$/);
}
async function editor(page: Page) {
  const response = await page.request.get(`/api/v1/anime/lists/${fixtures.list_id}`, {
    headers: { Accept: 'application/json', Origin: browserOrigin },
  });
  expect(response.ok()).toBe(true);
  const { data: entry } = await response.json();
  await page.goto(`/franquias/${entry.franchise_id}`);
  await page.getByRole('button', { name: 'Editar minha lista', exact: true }).click();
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
  await expect(
    page.getByRole('heading', { name: 'O que você ama fala por você.', exact: true }),
  ).toBeVisible();
  await page.getByRole('button', { name: 'Sair da conta', exact: true }).click();
  await expect(page).toHaveURL(/\/entrar$/);
  await page.goto('/minha-lista');
  await expect(page).toHaveURL(/\/entrar\?redirect=/);
});
test('franquia persiste nota e resenha', async ({ page }) => {
  await login(page);
  await editor(page);
  await page.getByLabel('Nota pessoal', { exact: true }).fill('8.5');
  const text = 'Review do navegador. <script>window.injected = true</script>';
  await page.getByLabel('Review', { exact: true }).fill(text);
  await save(page);
  await page.reload();
  await page.getByRole('tab', { name: 'Minha resenha', exact: true }).click();
  await expect(page.getByText(text, { exact: true })).toBeVisible();
  expect(await page.evaluate(() => 'injected' in window)).toBe(false);
});
test('conflito entre abas preserva rascunho e exige revisão', async ({ page, browser }) => {
  await login(page);
  await editor(page);
  await page.getByLabel('Review', { exact: true }).fill('Rascunho da primeira aba');
  const context = await browser.newContext({ baseURL: browserOrigin });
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
    await page.getByRole('tab', { name: 'Minha resenha', exact: true }).click();
    await expect(page.getByText('Rascunho da primeira aba', { exact: true })).toBeVisible();
  } finally {
    await context.close();
  }
});
test('menu móvel distingue páginas suspensas e preserva a navegação ativa', async ({ page }) => {
  await login(page);
  await page.setViewportSize({ width: 390, height: 844 });
  await page.getByRole('button', { name: 'Abrir menu' }).click();
  const menu = page.getByRole('dialog');
  await expect(menu.locator('[aria-label="Atividades (indisponível)"]')).toHaveAttribute(
    'aria-disabled',
    'true',
  );
  await menu.getByRole('link', { name: 'Minha lista' }).click();
  await expect(page).toHaveURL(/minha-lista$/);
  await expect(menu).not.toBeVisible();
  await page.goto('/atividades');
  await expect(page.getByText('Página temporariamente indisponível')).toBeVisible();
  await page.getByRole('link', { name: 'Voltar ao Início' }).click();
  await expect(page).toHaveURL(/inicio$/);
});

test('exporta TierList direto da Minha lista', async ({ page }) => {
  await login(page);
  await page.goto('/minha-lista');
  const event = page.waitForEvent('download');
  await page.getByRole('button', { name: 'Baixar minha TierList' }).click();
  expect((await event).suggestedFilename()).toBe('favespace-tierlist-franchise.png');
  await expect(page).toHaveURL(/minha-lista$/);
});

test('sorteia citações em português sem spoiler pelo backend', async ({ page }) => {
  const db = new DatabaseSync(database);
  try {
    const insert = db.prepare(
      'INSERT INTO character_quotes (character_id, text, language, is_spoiler) VALUES (?, ?, ?, ?)',
    );
    insert.run(fixtures.character_id, 'Citação em português', 'pt-BR', 0);
    insert.run(fixtures.character_id, 'Citação com spoiler', 'pt-BR', 1);
    insert.run(fixtures.character_id, 'English quote', 'en', 0);
  } finally {
    db.close();
  }
  await login(page);
  await expect(page.getByText('Citação em português', { exact: true })).toBeVisible();
  await page.getByRole('button', { name: 'Outra citação' }).click();
  await expect(page.getByText('O sorteio retornou a mesma citação.')).toBeVisible();
});
