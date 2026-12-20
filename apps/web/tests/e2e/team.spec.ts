import { expect, test, type Page } from '@playwright/test';
import { seedBrowser } from './setup';

async function signIn(page: Page, who: string) {
  await page.goto('/entrar');
  await page
    .getByLabel('E-mail ou nome de usuário', { exact: true })
    .fill(`${who}@integration.example.test`);
  await page.getByLabel('Senha', { exact: true }).fill('integration-password123');
  await page.getByRole('button', { name: 'Entrar', exact: true }).click();
  await expect(page).toHaveURL((url) => url.pathname === '/', { timeout: 20000 });
}

test('admin torna alguém moderador, que vê as denúncias mas não a equipe', async ({ browser }) => {
  seedBrowser();
  const admin = await (await browser.newContext()).newPage();
  await signIn(admin, 'admin');
  await admin.goto('/admin/equipe');
  await expect(admin.getByRole('heading', { name: 'Equipe', exact: true })).toBeVisible();

  await admin.getByLabel('Novo moderador').fill('@ninguem_aqui');
  await admin.getByRole('button', { name: 'Tornar moderador' }).click();
  await expect(admin.getByText('Nenhuma conta com esse nome de usuário.')).toBeVisible();

  await admin.getByLabel('Novo moderador').fill('@member_test');
  await admin.getByRole('button', { name: 'Tornar moderador' }).click();
  const row = admin.getByRole('listitem').filter({ hasText: '@member_test' });
  await expect(row).toContainText('Moderador');

  const moderator = await (await browser.newContext()).newPage();
  await signIn(moderator, 'member');
  await moderator.goto('/admin/denuncias');
  await expect(moderator.getByRole('heading', { name: 'Denúncias' })).toBeVisible();
  await expect(moderator.getByRole('link', { name: 'Equipe' })).toHaveCount(0);
  await moderator.goto('/admin/equipe');
  await expect(moderator).toHaveURL((url) => url.pathname === '/');

  await row.getByRole('button', { name: 'Tirar moderação' }).click();
  await admin.getByRole('dialog').getByRole('button', { name: 'Tirar moderação' }).click();
  await expect(row).toHaveCount(0);
});
