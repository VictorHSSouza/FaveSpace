import { test, expect, type Page } from '@playwright/test';
import { seedBrowser, type Fixtures } from './setup';
import { browserOrigin } from './environment';
async function login(page: Page) {
  await page.goto('/entrar');
  await page.getByLabel('E-mail', { exact: true }).fill('owner@integration.example.test');
  await page.getByLabel('Senha', { exact: true }).fill('integration-password123');
  await page.getByRole('button', { name: 'Entrar', exact: true }).click();
  await expect(page).toHaveURL(/\/inicio$/);
}
async function open(page: Page, fixtures: Fixtures) {
  await page.goto(`/personagens/${fixtures.character_id}`);
  await page.getByRole('button', { name: 'Adicionar à minha biblioteca', exact: true }).click();
}
test('personagem real: cadastro, tier automático/manual, review, citações e PNG', async ({
  page,
}) => {
  test.setTimeout(120000);
  const fixtures = seedBrowser();
  await login(page);
  await open(page, fixtures);
  await page.getByLabel('Nota pessoal', { exact: true }).fill('9.2');
  await page.getByLabel('Review', { exact: true }).fill('Minha resenha do personagem');
  await page.getByRole('button', { name: 'Salvar', exact: true }).click();
  await expect(page.getByRole('dialog')).not.toBeVisible();
  await expect(page.getByText('Tier S', { exact: true })).toBeVisible();
  await expect(
    page.getByText('Nenhuma citação cadastrada para este personagem', { exact: true }),
  ).toBeVisible();
  await page.getByRole('link', { name: /Ver review · versão/ }).click();
  await expect(page).toHaveURL(/\/reviews\/character\/\d+$/);
  await expect(page.getByText('Minha resenha do personagem', { exact: true })).toBeVisible();
  await page.goto(`/personagens/${fixtures.character_id}`);
  await page.getByRole('button', { name: 'Editar personagem', exact: true }).click();
  await page.getByLabel('Classificação', { exact: true }).selectOption('manual');
  await page.getByLabel('Tier pessoal', { exact: true }).selectOption({ label: 'A' });
  await page.getByRole('button', { name: 'Salvar', exact: true }).click();
  await expect(page.getByRole('dialog')).not.toBeVisible();
  await expect(page.getByText('Tier A', { exact: true })).toBeVisible();
  for (const width of [320, 390, 768, 1024, 1440]) {
    await page.setViewportSize({ width, height: 1000 });
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(
      true,
    );
  }
  await page.setViewportSize({ width: 1440, height: 1000 });
  await page.screenshot({ path: '.local/html-fidelity-character.png', fullPage: true });
  await page.goto('/tierlist?categoria=character');
  await expect(page.getByText('Integration character', { exact: true })).toBeVisible();
  const downloadPromise = page.waitForEvent('download');
  await page.getByRole('button', { name: 'Baixar minha TierList', exact: true }).click();
  const download = await downloadPromise;
  expect(download.suggestedFilename()).toBe('favespace-tierlist-character.png');
  await page.screenshot({ path: '.local/html-fidelity-tierlist.png', fullPage: true });
  await page.getByRole('button', { name: 'Configurar faixas', exact: true }).click();
  await page.getByLabel('Nome da faixa 1', { exact: true }).fill('Excelente');
  await page.getByRole('button', { name: 'Salvar escala', exact: true }).click();
  await expect(page.getByRole('dialog')).not.toBeVisible();
  await expect(page.getByRole('heading', { name: 'Excelente', exact: true })).toBeVisible();
  await page.goto('/inicio');
  await expect(page.getByRole('link', { name: /Integration character/ })).toBeVisible();
  await page.screenshot({ path: '.local/html-fidelity-home.png', fullPage: true });
  expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
});
test('conflito de review de personagem preserva os outros campos e o rascunho', async ({
  page,
  browser,
}) => {
  test.setTimeout(120000);
  const fixtures = seedBrowser();
  await login(page);
  await open(page, fixtures);
  await page.getByLabel('Review', { exact: true }).fill('Original');
  await page.getByRole('button', { name: 'Salvar', exact: true }).click();
  await expect(page.getByRole('dialog')).not.toBeVisible();
  await page.getByRole('button', { name: 'Editar personagem', exact: true }).click();
  await page.getByLabel('Review', { exact: true }).fill('Rascunho local');
  const context = await browser.newContext({ baseURL: browserOrigin });
  try {
    const other = await context.newPage();
    await login(other);
    await other.goto(`/personagens/${fixtures.character_id}`);
    await other.getByRole('button', { name: 'Editar personagem', exact: true }).click();
    await other.getByLabel('Review', { exact: true }).fill('Outra versão');
    await other.getByRole('button', { name: 'Salvar', exact: true }).click();
    await expect(other.getByRole('dialog')).not.toBeVisible();
    await page.getByRole('button', { name: 'Salvar', exact: true }).click();
    await expect(page.getByRole('dialog')).toContainText('Seu rascunho foi preservado.');
    await expect(page.getByLabel('Review', { exact: true })).toHaveValue('Rascunho local');
    await page.getByRole('button', { name: 'Recarregar dados para revisar', exact: true }).click();
    await expect(page.getByRole('dialog')).toContainText('Revise os campos');
    await page.getByRole('button', { name: 'Salvar', exact: true }).click();
    await expect(page.getByRole('dialog')).not.toBeVisible();
    await expect(page.getByText('Rascunho local', { exact: true })).toBeVisible();
  } finally {
    await context.close();
  }
});
