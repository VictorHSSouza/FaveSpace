import { expect, test, type Page } from '@playwright/test';
import { seedBrowser } from './setup';

async function signIn(page: Page, who: string) {
  await page.goto('/entrar');
  await page.getByLabel('E-mail', { exact: true }).fill(`${who}@integration.example.test`);
  await page.getByLabel('Senha', { exact: true }).fill('integration-password123');
  await page.getByRole('button', { name: 'Entrar', exact: true }).click();
  await expect(page).toHaveURL((url) => url.pathname === '/', { timeout: 20000 });
}

test('coleção seguida avisa do anime novo; conquista fica guardada nos avisos', async ({
  browser,
}) => {
  const fixtures = seedBrowser();
  const owner = await (await browser.newContext()).newPage();
  await signIn(owner, 'owner');
  // A primeira conquista aparece na hora e fica guardada já lida.
  await expect(owner.getByText(/desbloque/).first()).toBeVisible();
  await owner.goto('/notificacoes');
  const unlocked = owner
    .getByRole('main')
    .getByRole('listitem')
    .filter({ hasText: /desbloque/ });
  await expect(unlocked).toHaveCount(1);
  await unlocked.getByRole('link').click();
  await expect(owner).toHaveURL(/perfil#conquistas$/);

  await owner.goto('/colecoes');
  await owner
    .getByRole('button', { name: /(Nova|Criar) coleção/ })
    .first()
    .click();
  const dialog = owner.getByRole('dialog');
  await dialog.getByRole('textbox').first().fill('Para chorar');
  await dialog.getByRole('button', { name: /^(Criar|Salvar)/ }).click();
  await expect(owner).toHaveURL(/colecoes\/\d+$/);
  const path = new URL(owner.url()).pathname;

  const member = await (await browser.newContext()).newPage();
  await signIn(member, 'member');
  await member.goto(path);
  await member.getByRole('button', { name: 'Seguir coleção' }).click();
  await expect(member.getByText('Você será avisado quando esta coleção')).toBeVisible();

  await owner.goto(`/anime/${fixtures.franchise_id}`);
  await owner.getByRole('button', { name: /^Mais opções de/ }).click();
  await owner.getByRole('menuitem', { name: 'Adicionar a uma coleção' }).click();
  await owner.getByRole('dialog').getByRole('button', { name: 'Adicionar', exact: true }).click();
  await expect(owner.getByText('Integration anime entrou em “Para chorar”.')).toBeVisible();

  await member.goto('/notificacoes');
  const notice = member.getByRole('main').getByRole('listitem').filter({ hasText: 'à coleção' });
  await expect(notice).toContainText('adicionou Integration anime à coleção Para chorar');
  await notice.getByRole('link').first().click();
  await expect(member).toHaveURL((url) => url.pathname === path);

  await member.goto('/configuracoes/notificacoes');
  await expect(member.getByLabel(/^Coleções que você segue/)).toBeChecked();
  await expect(member.getByLabel(/^Conquistas/)).toBeChecked();
});
