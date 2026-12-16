import { expect, test, type Page } from '@playwright/test';
import { seedBrowser } from './setup';

async function signIn(page: Page, who: string) {
  await page.goto('/entrar');
  await page.getByLabel('E-mail', { exact: true }).fill(`${who}@integration.example.test`);
  await page.getByLabel('Senha', { exact: true }).fill('integration-password123');
  await page.getByRole('button', { name: 'Entrar', exact: true }).click();
  await expect(page).toHaveURL((url) => url.pathname === '/', { timeout: 20000 });
}

test('seguir avisa a pessoa, que segue de volta; o sininho do perfil fica ligado', async ({
  browser,
}) => {
  const fixtures = seedBrowser();
  const member = await (await browser.newContext()).newPage();
  await signIn(member, 'member');
  await member.goto(`/perfil/${fixtures.owner_id}`);
  const bell = member.getByRole('button', { name: /^Avis(ar novidades|os ligados)$/ });
  const follow = member.getByRole('button', { name: /^Segui(r|r de volta|ndo)$/ });
  await expect(follow).toBeVisible();
  if ((await follow.textContent())?.trim() === 'Seguindo') {
    await follow.click();
    await expect(follow).not.toHaveText('Seguindo');
  }
  // Só aparece para quem eu sigo.
  await expect(bell).toHaveCount(0);
  await follow.click();
  await expect(follow).toHaveText('Seguindo');
  await expect(bell).toHaveAttribute('aria-pressed', 'false');
  await bell.click();
  await expect(bell).toHaveText('Avisos ligados');
  await member.reload();
  await expect(bell).toHaveAttribute('aria-pressed', 'true');

  // No celular, o painel do sininho cabe inteiro na tela.
  const owner = await (
    await browser.newContext({ viewport: { width: 375, height: 740 } })
  ).newPage();
  await signIn(owner, 'owner');
  await owner.getByRole('button', { name: /^Notificações/ }).click();
  const panel = owner.getByRole('dialog', { name: 'Notificações' });
  const notice = panel.getByRole('listitem').filter({ hasText: 'começou a seguir você' });
  await expect(notice).toHaveCount(1);
  const box = (await panel.boundingBox())!;
  expect(box.x).toBeGreaterThanOrEqual(0);
  expect(box.x + box.width).toBeLessThanOrEqual(375);
  await notice.getByRole('button', { name: 'Seguir de volta' }).click();
  await expect(notice.getByRole('button', { name: /Seguindo|Solicitado/ })).toBeVisible();
});
