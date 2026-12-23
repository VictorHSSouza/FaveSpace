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

test('favoritos aparecem como coleção, abrem por aba e saem com "Desfazer"', async ({ page }) => {
  const fixtures = seedBrowser();
  await signIn(page, 'member');

  // Sem nada marcado, a coleção automática já existe e explica como usar.
  await page.goto('/colecoes');
  await expect(page.getByText('Marque o coração em um anime ou personagem.')).toBeVisible();

  // Anime e personagem: o aviso leva à aba certa.
  await page.goto(`/anime/${fixtures.franchise_id}`);
  await page.getByRole('button', { name: 'Favoritar anime' }).click();
  await page.getByRole('button', { name: 'Ver', exact: true }).click();
  await expect(page).toHaveURL(/\/colecoes\/favoritos$/);
  await expect(page.getByRole('button', { name: /^Tirar .* dos favoritos$/ })).toHaveCount(1);
  await page.goto(`/personagens/${fixtures.character_id}`);
  await page.getByRole('button', { name: 'Favoritar personagem' }).click();
  await page.getByRole('button', { name: 'Ver', exact: true }).click();
  await expect(page.getByRole('tab', { name: 'Personagens 1' })).toHaveAttribute(
    'aria-selected',
    'true',
  );

  // Resenha: salvar, achar, abrir.
  await page.goto('/feed');
  const card = page.getByRole('article').filter({ hasText: 'Initial opinion' });
  await card.getByRole('button', { name: 'Salvar', exact: true }).click();
  await page.getByRole('button', { name: 'Ver', exact: true }).click();
  await expect(page).toHaveURL(/aba=resenhas/);
  const saved = page.getByRole('article').filter({ hasText: 'Initial opinion' });
  await expect(saved.getByText('por', { exact: false }).first()).toBeVisible();
  await saved.getByRole('heading').getByRole('link').click();
  await expect(page).toHaveURL(/\/resenha\/anime\//);
  await page.goBack();

  // Desfazer devolve o item; deixar o aviso sair tira de verdade.
  await saved.getByRole('button', { name: /^Tirar dos salvos/ }).click();
  await expect(saved).toHaveCount(0);
  await page.getByRole('button', { name: 'Desfazer' }).click();
  await expect(saved).toBeVisible();
  await saved.getByRole('button', { name: /^Tirar dos salvos/ }).click();
  const deleted = page.waitForResponse(
    (response) => response.request().method() === 'DELETE' && response.url().includes('/favorite'),
  );
  await page
    .getByRole('status')
    .filter({ hasText: 'Resenha removida dos salvos.' })
    .last()
    .getByRole('button', { name: 'Fechar aviso' })
    .click();
  expect((await deleted).ok()).toBe(true);
  await page.reload();
  await expect(page.getByText('Nenhuma resenha salva ainda.')).toBeVisible();

  // O cartão e a Home mostram o que sobrou.
  await page.goto('/colecoes');
  await expect(page.getByText('1 anime · 1 personagem')).toBeVisible();
  await page.goto('/');
  await page.getByRole('link', { name: 'favoritos', exact: true }).click();
  await expect(page.getByRole('heading', { name: 'Favoritos', level: 1 })).toBeVisible();
});

test('compartilhar favoritos usa o link dos animes e não mexe na privacidade', async ({
  page,
  browser,
}) => {
  const fixtures = seedBrowser();
  await signIn(page, 'member');
  await page.goto(`/anime/${fixtures.franchise_id}`);
  await page.getByRole('button', { name: 'Favoritar anime' }).click();
  await page.getByRole('button', { name: 'Ver', exact: true }).click();
  await expect(page.getByText('Só você vê')).toBeVisible();

  // Compartilhar mostra chat e link, e só avisa que ainda ninguém consegue abrir.
  await page.getByRole('button', { name: 'Compartilhar', exact: true }).click();
  const share = page.getByRole('dialog');
  await expect(share.getByText('Seus favoritos estão em “Só eu”.', { exact: false })).toBeVisible();
  const link = await share.getByLabel('Link', { exact: true }).inputValue();
  expect(link).toMatch(/\/perfil\/\d+\/favoritos$/);
  await page.keyboard.press('Escape');
  await expect(page.getByText('Só você vê')).toBeVisible();

  const reader = await (await browser.newContext()).newPage();
  await signIn(reader, 'owner');
  await reader.goto(link);
  await expect(reader.getByText('Não encontramos este conteúdo')).toBeVisible();

  // Privacidade, nos três pontinhos. No celular o botão cai no meio da linha: o menu cabe na tela.
  const choose = async (audience: RegExp) => {
    await page.getByRole('button', { name: 'Mais opções' }).click();
    await expect(page.getByRole('menu')).toBeInViewport({ ratio: 1 });
    await page.getByRole('menuitem', { name: /^Privacidade/ }).click();
    await page.getByRole('dialog').getByRole('button', { name: audience }).click();
  };
  await page.setViewportSize({ width: 390, height: 844 });
  await choose(/^Todo mundo/);
  await expect(page.getByText('Visível: Todo mundo')).toBeVisible();
  expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(390);

  // Outra pessoa abre: sem resenhas e sem os botões de tirar. No perfil, o cartão aparece.
  await reader.goto(link);
  await expect(reader.getByRole('heading', { level: 1 })).toContainText('mais ama');
  await expect(reader.getByRole('tab', { name: 'Animes 1' })).toBeVisible();
  await expect(reader.getByRole('tab', { name: /Resenhas/ })).toHaveCount(0);
  await expect(reader.getByRole('button', { name: /^Tirar / })).toHaveCount(0);
  await reader.goto(link.replace('/favoritos', ''));
  await reader.getByRole('main').getByRole('link', { name: 'Favoritos', exact: true }).click();
  await expect(reader).toHaveURL(/\/favoritos$/);

  // De volta a "Só eu", o link fecha para os outros.
  await choose(/^Só eu/);
  await expect(page.getByText('Agora só você vê seus favoritos.')).toBeVisible();
  await reader.goto(link);
  await expect(reader.getByText('Não encontramos este conteúdo')).toBeVisible();
});
