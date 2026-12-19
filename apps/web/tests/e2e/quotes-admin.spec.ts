import { expect, test } from '@playwright/test';
import { seedBrowser } from './setup';

test('remover uma citação pergunta antes, e "Cancelar" mantém a citação', async ({ page }) => {
  seedBrowser();
  await page.goto('/entrar');
  await page
    .getByLabel('E-mail ou nome de usuário', { exact: true })
    .fill('admin@integration.example.test');
  await page.getByLabel('Senha', { exact: true }).fill('integration-password123');
  await page.getByRole('button', { name: 'Entrar', exact: true }).click();
  await expect(page).toHaveURL((url) => url.pathname === '/', { timeout: 20000 });

  await page.goto('/admin/citacoes');
  await page.getByPlaceholder('Buscar pelo nome…').fill('Integration');
  await page.getByRole('button', { name: /Integration character/ }).click();
  await page.getByLabel('Citação').fill('Eu nunca volto atrás na minha palavra.');
  await page.getByRole('button', { name: 'Salvar' }).click();
  await expect(page.getByText('Citação cadastrada.')).toBeVisible();

  const row = page.getByRole('listitem').filter({ hasText: 'Eu nunca volto atrás' });
  const confirmation = page.getByRole('dialog', { name: 'Remover esta citação?' });
  await row.getByRole('button', { name: 'Remover' }).click();
  await confirmation.getByRole('button', { name: 'Cancelar' }).click();
  await expect(row).toBeVisible();

  await row.getByRole('button', { name: 'Remover' }).click();
  await confirmation.getByRole('button', { name: 'Remover' }).click();
  await expect(page.getByText('Citação de Integration character removida.')).toBeVisible();
  await expect(row).toHaveCount(0);
  await page.reload();
  await expect(page.getByText('Eu nunca volto atrás')).toHaveCount(0);
});
