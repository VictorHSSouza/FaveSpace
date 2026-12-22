import { expect, test } from '@playwright/test';
import { seedBrowser } from './setup';

test('favoritar um personagem fica salvo e aparece em "Meus personagens"', async ({ page }) => {
  const fixtures = seedBrowser();
  await page.goto('/entrar');
  await page
    .getByLabel('E-mail ou nome de usuário', { exact: true })
    .fill('owner@integration.example.test');
  await page.getByLabel('Senha', { exact: true }).fill('integration-password123');
  await page.getByRole('button', { name: 'Entrar', exact: true }).click();
  await expect(page).toHaveURL((url) => url.pathname === '/', { timeout: 20000 });

  await page.goto(`/personagens/${fixtures.character_id}`);
  await page.getByRole('button', { name: 'Favoritar personagem' }).click();
  await expect(page.getByRole('button', { name: 'Remover dos favoritos' })).toBeVisible();
  await page.getByRole('button', { name: 'Adicionar aos meus personagens' }).click();
  await page.getByRole('button', { name: 'Salvar', exact: true }).click();
  await expect(page.getByText('Nos meus personagens')).toBeVisible();

  await page.goto('/personagens');
  await expect(page.getByRole('img', { name: 'Favorito', exact: true })).toBeVisible();
  await page.goto(`/personagens/${fixtures.character_id}`);
  await page.getByRole('button', { name: 'Remover dos favoritos' }).click();
  await expect(page.getByRole('button', { name: 'Favoritar personagem' })).toBeVisible();
});
