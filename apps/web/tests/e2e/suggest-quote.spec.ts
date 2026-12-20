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

test('sugerir citação pela tela inicial, com o personagem já escolhido', async ({ browser }) => {
  seedBrowser();
  const admin = await (await browser.newContext()).newPage();
  await signIn(admin, 'admin');
  await admin.goto('/admin/citacoes');
  await admin.getByRole('button', { name: 'Nova citação' }).click();
  const editor = admin.getByRole('dialog', { name: 'Nova citação' });
  await editor.getByPlaceholder('Buscar pelo nome…').fill('Integration');
  await editor.getByRole('button', { name: /Integration character/ }).click();
  await editor.getByLabel('Citação').fill('Eu nunca volto atrás na minha palavra.');
  await editor.getByRole('button', { name: 'Salvar' }).click();
  await expect(editor).toBeHidden();
  await expect(admin.getByText('Citação cadastrada.', { exact: true })).toBeVisible();

  const page = await (await browser.newContext()).newPage();
  await signIn(page, 'member');
  const card = page.locator('figure').filter({ hasText: 'Eu nunca volto atrás' });
  await card.getByRole('button', { name: 'Sugerir citação' }).click();
  // O título acompanha o personagem escolhido.
  const dialog = page.getByRole('dialog');
  await expect(dialog).toHaveAccessibleName('Uma frase de Integration character');
  await expect(page).toHaveURL((url) => url.pathname === '/');

  // Trocar tira o personagem; enviar fica bloqueado até escolher de novo.
  await dialog.getByRole('button', { name: 'Trocar personagem' }).click();
  await expect(dialog).toHaveAccessibleName('Qual personagem disse?');
  await dialog
    .getByRole('textbox', { name: 'Citação' })
    .fill('Acreditar em si mesmo é o primeiro passo.');
  await expect(dialog.getByRole('button', { name: 'Enviar' })).toBeDisabled();
  await dialog.getByPlaceholder('Buscar pelo nome…').fill('Integration');
  await dialog.getByRole('button', { name: /Integration character/ }).click();
  await dialog.getByRole('button', { name: 'Enviar' }).click();
  await expect(
    page.getByText(
      'Citação enviada! Ela aparece na página de Integration character quando a moderação aprovar.',
    ),
  ).toBeVisible();
  await expect(dialog).toBeHidden();

  await admin.goto('/admin/citacoes');
  await admin.getByRole('tab', { name: /Sugestões/ }).click();
  await expect(admin.getByText('Acreditar em si mesmo é o primeiro passo.')).toBeVisible();
});
