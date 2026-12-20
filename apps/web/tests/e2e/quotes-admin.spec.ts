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
  await page.getByRole('button', { name: 'Nova citação' }).click();
  const editor = page.getByRole('dialog', { name: 'Nova citação' });
  await editor.getByPlaceholder('Buscar pelo nome…').fill('Integration');
  await editor.getByRole('button', { name: /Integration character/ }).click();
  await editor.getByLabel('Citação').fill('Eu nunca volto atrás na minha palavra.');
  await editor.getByRole('button', { name: 'Salvar' }).click();
  await expect(editor).toBeHidden();
  await expect(page.getByText('Citação cadastrada.', { exact: true })).toBeVisible();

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

test('importar citações em lote mostra a prévia antes de gravar', async ({ page }) => {
  seedBrowser();
  await page.goto('/entrar');
  await page
    .getByLabel('E-mail ou nome de usuário', { exact: true })
    .fill('admin@integration.example.test');
  await page.getByLabel('Senha', { exact: true }).fill('integration-password123');
  await page.getByRole('button', { name: 'Entrar', exact: true }).click();
  await expect(page).toHaveURL((url) => url.pathname === '/', { timeout: 20000 });

  await page.goto('/admin/citacoes');
  await page.getByRole('button', { name: 'Importar em lote' }).click();
  const dialog = page.getByRole('dialog', { name: 'Importar citações em lote' });
  await dialog
    .getByLabel('JSON do lote')
    .fill('{"items": [{"character_mal_id": 987654321, "text": "Ninguém tem esta fala."}]}');
  await dialog.getByRole('button', { name: 'Ver prévia' }).click();
  await expect(dialog.getByRole('heading', { name: 'Prévia' })).toBeVisible();
  await expect(dialog.getByText('Personagem não encontrado').first()).toBeVisible();
  await expect(dialog.getByRole('button', { name: 'Importar', exact: true })).toBeDisabled();
});
