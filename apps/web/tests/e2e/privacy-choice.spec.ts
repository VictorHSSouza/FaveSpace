import { expect, test, type Page } from '@playwright/test';
import { artisan, confirmEmail, seedBrowser } from './setup';

const newcomer = 'newcomer@integration.example.test';

async function signIn(page: Page, email: string) {
  await page.goto('/entrar');
  await page.getByLabel('E-mail ou nome de usuário', { exact: true }).fill(email);
  await page.getByLabel('Senha', { exact: true }).fill('integration-password123');
  await page.getByRole('button', { name: 'Entrar', exact: true }).click();
  await expect(page).toHaveURL((url) => url.pathname === '/', { timeout: 20000 });
}

const audienceOf = (email: string) =>
  artisan(
    'tinker',
    `--execute=$u = App\\Models\\User::where('email', '${email}')->firstOrFail(); echo json_encode([$u->default_visibility, $u->franchiseLists()->pluck('visibility')->unique()->values()]);`,
  ).trim();

test('conta nova escolhe quem vê antes de concluir, e os animes já nascem assim', async ({
  page,
}) => {
  seedBrowser();
  confirmEmail(newcomer);
  // O mínimo da escolha inicial são três animes; o banco de teste tem dois.
  artisan(
    'tinker',
    `--execute=App\\Models\\Anime::factory()->create(['source' => 'jikan', 'title' => 'Integration third', 'type' => 'TV']); App\\Models\\Franchise::refreshListed();`,
  );
  await signIn(page, newcomer);
  const dialog = page.getByRole('dialog', { name: 'Vamos montar o seu FaveSpace.' });
  await dialog.getByLabel('Buscar um anime…').fill('Integration');
  for (const title of ['Integration anime', 'Integration sequel', 'Integration third']) {
    const cover = dialog.locator('.cover-grid button').filter({ hasText: title });
    await expect(async () => {
      if ((await cover.getAttribute('aria-pressed')) !== 'true') await cover.click();
      await expect(cover).toHaveAttribute('aria-pressed', 'true', { timeout: 1000 });
    }).toPass({ timeout: 15000 });
  }
  for (let step = 1; step <= 3; step++)
    await dialog.getByRole('button', { name: 'Continuar' }).click();

  // Nada vem marcado, e concluir espera a escolha. Atualizar a página não a perde.
  const finish = dialog.getByRole('button', { name: 'Concluir' });
  await expect(dialog.getByRole('radio')).toHaveCount(3);
  await expect(dialog.getByRole('radio', { checked: true })).toHaveCount(0);
  await expect(finish).toBeDisabled();
  await dialog.getByRole('radio', { name: /^Todo mundo/ }).check();
  await page.reload();
  await expect(dialog.getByRole('radio', { name: /^Todo mundo/ })).toBeChecked({ timeout: 20000 });
  await finish.click();
  await expect(page).toHaveURL(/\/explorar/);
  expect(audienceOf(newcomer)).toBe('["public",["public"]]');

  await page.goto('/');
  await expect(page.getByRole('heading', { level: 1 })).toBeVisible();
  await expect(page.getByText('Quem pode ver o que você salva?')).toHaveCount(0);
});

test('quem pula ou já tinha conta escolhe pela tela inicial, sem mudar o que já existe', async ({
  page,
  browser,
}) => {
  seedBrowser();
  confirmEmail(newcomer);
  await signIn(page, newcomer);
  await page.getByRole('button', { name: 'Pular por agora' }).click();
  await expect(page.getByRole('dialog')).toHaveCount(0);
  expect(audienceOf(newcomer)).toBe('[null,[]]');
  const card = page.getByRole('region', { name: 'Quem pode ver o que você salva?' });
  await card.getByRole('button', { name: 'Agora não' }).click();
  await expect(card).toHaveCount(0);
  await page.reload();
  await expect(page.getByRole('heading', { level: 1 })).toBeVisible();
  await expect(card).toHaveCount(0);

  // Conta antiga, com um anime em "Todo mundo": escolher "Só eu" vale só para os próximos.
  const old = await (await browser.newContext()).newPage();
  await signIn(old, 'owner@integration.example.test');
  const oldCard = old.getByRole('region', { name: 'Quem pode ver o que você salva?' });
  await oldCard.getByRole('button', { name: 'Escolher' }).click();
  const dialog = old.getByRole('dialog');
  await expect(dialog.getByRole('button', { name: 'Salvar' })).toBeDisabled();
  await expect(dialog.getByRole('checkbox')).not.toBeChecked();
  await dialog.getByRole('radio', { name: /^Só eu/ }).check();
  await dialog.getByRole('button', { name: 'Salvar' }).click();
  await expect(old.getByText('fica visível só para você')).toBeVisible();
  await expect(oldCard).toHaveCount(0);
  expect(audienceOf('owner@integration.example.test')).toBe('["private",["public"]]');
});
