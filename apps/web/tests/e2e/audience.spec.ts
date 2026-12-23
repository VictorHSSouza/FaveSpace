import { expect, test } from '@playwright/test';
import { seedBrowser } from './setup';

test('escolher quem vê um anime e um personagem, ao adicionar e depois', async ({ page }) => {
  const fixtures = seedBrowser();
  await page.goto('/entrar');
  await page
    .getByLabel('E-mail ou nome de usuário', { exact: true })
    .fill('owner@integration.example.test');
  await page.getByLabel('Senha', { exact: true }).fill('integration-password123');
  await page.getByRole('button', { name: 'Entrar', exact: true }).click();
  await expect(page).toHaveURL((url) => url.pathname === '/', { timeout: 20000 });

  // Personagem: a escolha já vai na hora de adicionar.
  await page.goto(`/personagens/${fixtures.character_id}`);
  await page.getByRole('button', { name: 'Adicionar aos meus personagens' }).click();
  const dialog = page.getByRole('dialog');
  await dialog.getByLabel('Privacidade').selectOption('Amigos próximos');
  await dialog.getByLabel('O que você acha dele(a)').fill('Meu favorito.');
  await dialog.getByRole('button', { name: 'Salvar', exact: true }).click();
  // Fora do formulário, a escolha fica nos três pontinhos.
  const menu = page.getByRole('button', { name: /^Mais opções de/ });
  const expectAudience = async (label: string) => {
    await menu.click();
    await expect(
      page.getByRole('menuitem', { name: `Privacidade: ${label}`, exact: true }),
    ).toBeVisible();
    await page.keyboard.press('Escape');
  };
  const choose = async (label: string) => {
    await menu.click();
    await page.getByRole('menuitem', { name: /^Privacidade:/ }).click();
    await dialog.getByRole('button', { name: new RegExp(`^${label}`) }).click();
  };
  await expectAudience('Amigos próximos');

  // Depois, muda direto na página, sem abrir o formulário, e a resenha acompanha.
  const saved = page.waitForResponse((response) => response.request().method() === 'PATCH');
  await choose('Só eu');
  const { data } = await (await saved).json();
  expect(data.visibility).toBe('private');
  expect(data.reviews[0].visibility).toBe('private');
  await expect(page.getByText('Privacidade: Só eu.')).toBeVisible();
  await page.reload();
  await expectAudience('Só eu');

  // Se a API recusar, continua o que estava salvo.
  await page.route('**/character/lists/*', (route) =>
    route.request().method() === 'PATCH'
      ? route.fulfill({ status: 500, body: '{}' })
      : route.fallback(),
  );
  await choose('Todo mundo');
  await expect(page.getByRole('alert')).toBeVisible();
  await expectAudience('Só eu');

  // Anime: escolhido ainda no catálogo, antes de adicionar.
  await page.goto(`/anime/${fixtures.related_franchise_id}`);
  await choose('Amigos próximos');
  await page.getByRole('button', { name: 'Adicionar à biblioteca' }).click();
  await expect(page).toHaveURL(/\/biblioteca\/\d+$/);
  await expectAudience('Amigos próximos');

  // Quem já tem o anime muda na página ou no formulário.
  await page.goto(`/biblioteca/${fixtures.list_id}`);
  await choose('Amigos próximos');
  await expect(page.getByText('Privacidade: Amigos próximos.')).toBeVisible();
  await page.getByRole('button', { name: 'Editar avaliação', exact: true }).click();
  await expect(dialog.getByLabel('Privacidade')).toHaveValue('close_friends');
  await dialog.getByLabel('Privacidade').selectOption('Só eu');
  await dialog.getByRole('button', { name: 'Salvar', exact: true }).click();
  await expectAudience('Só eu');
  await page.reload();
  await expectAudience('Só eu');
});
