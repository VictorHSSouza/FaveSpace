import { expect, test } from '@playwright/test';
import { confirmEmail, emailChangeLink, seedBrowser } from './setup';

const password = 'integration-password123';

test('sem e-mail confirmado, o site é só a tela de confirmação; trocar o e-mail confirma pelo novo', async ({
  page,
}) => {
  seedBrowser();
  await page.goto('/entrar');
  await page
    .getByLabel('E-mail ou nome de usuário', { exact: true })
    .fill('newcomer@integration.example.test');
  await page.getByLabel('Senha', { exact: true }).fill(password);
  await page.getByRole('button', { name: 'Entrar', exact: true }).click();

  const heading = page.getByRole('heading', { name: 'Confirme seu e-mail' });
  await expect(heading).toBeVisible({ timeout: 20000 });
  await expect(page.getByText('newcomer@integration.example.test')).toBeVisible();
  // Outra página do site também cai na tela, sem menu.
  await page.goto('/explorar');
  await expect(heading).toBeVisible();
  await expect(page.getByRole('navigation', { name: 'Principal' })).toHaveCount(0);

  await page.getByRole('button', { name: 'Reenviar e-mail' }).click();
  await expect(page.getByRole('button', { name: 'E-mail reenviado' })).toBeDisabled();
  await page.getByRole('button', { name: 'Já confirmei' }).click();
  await expect(page.getByText('Ainda não recebemos a confirmação.')).toBeVisible();

  // Endereço errado no cadastro: troca e confirma pelo link que vai para o novo.
  await page.getByRole('button', { name: 'Trocar e-mail' }).click();
  const dialog = page.getByRole('dialog', { name: 'Trocar e-mail' });
  await dialog.getByLabel('E-mail novo').fill('nina.certo@integration.example.test');
  await dialog.getByLabel('Senha').fill(password);
  await dialog.getByRole('button', { name: 'Enviar link' }).click();
  await expect(dialog).toBeHidden();
  await expect(page.getByText('Trocando para')).toContainText(
    'nina.certo@integration.example.test',
  );

  await page.goto(emailChangeLink('newcomer@integration.example.test'));
  await expect(page.getByRole('heading', { name: 'E-mail trocado!' })).toBeVisible();
  await page.getByRole('link', { name: 'Ir para o FaveSpace' }).click();
  await expect(heading).toHaveCount(0);
  await expect(page.getByRole('dialog', { name: 'Vamos montar o seu FaveSpace.' })).toBeVisible({
    timeout: 20000,
  });
});

test('em Conta, a troca de e-mail fica esperando o link e pode ser cancelada', async ({ page }) => {
  seedBrowser();
  confirmEmail('member@integration.example.test');
  await page.goto('/entrar');
  await page
    .getByLabel('E-mail ou nome de usuário', { exact: true })
    .fill('member@integration.example.test');
  await page.getByLabel('Senha', { exact: true }).fill(password);
  await page.getByRole('button', { name: 'Entrar', exact: true }).click();
  await expect(page).toHaveURL((url) => url.pathname === '/', { timeout: 20000 });

  await page.goto('/configuracoes/conta');
  await page.getByRole('button', { name: 'Trocar e-mail' }).click();
  const dialog = page.getByRole('dialog', { name: 'Trocar e-mail' });
  await dialog.getByLabel('E-mail novo').fill('owner@integration.example.test');
  await dialog.getByLabel('Senha').fill(password);
  await dialog.getByRole('button', { name: 'Enviar link' }).click();
  await expect(dialog.getByText('Este e-mail já tem conta no FaveSpace.')).toBeVisible();

  await dialog.getByLabel('E-mail novo').fill('membro.novo@integration.example.test');
  await dialog.getByRole('button', { name: 'Enviar link' }).click();
  await expect(dialog).toBeHidden();
  await expect(page.getByText('trocando para membro.novo@integration.example.test')).toBeVisible();
  await page.getByRole('button', { name: 'Cancelar troca' }).click();
  await expect(page.getByText('Troca de e-mail cancelada.')).toBeVisible();
  await expect(page.getByText('trocando para')).toHaveCount(0);
});
