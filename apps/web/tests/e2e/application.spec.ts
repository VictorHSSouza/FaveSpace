import { expect, test } from '@playwright/test';
import { seedBrowser } from './setup';

test('sessão Sanctum e edição persistida na biblioteca', async ({ page, context }) => {
  const fixtures = seedBrowser();
  await page.goto('/entrar');
  await page.getByLabel('E-mail', { exact: true }).fill('owner@integration.example.test');
  await page.getByLabel('Senha', { exact: true }).fill('integration-password123');
  const login = page.waitForRequest((request) => request.url().endsWith('/api/v1/login'));
  await page.getByRole('button', { name: 'Entrar', exact: true }).click();
  expect((await login).headers()['x-xsrf-token']).toBeTruthy();
  await expect(page).toHaveURL((url) => url.pathname === '/');
  expect((await context.cookies()).some((cookie) => cookie.name === 'XSRF-TOKEN')).toBe(true);
  await page.reload();
  await expect(page).toHaveURL((url) => url.pathname === '/');

  const entryPath = `/biblioteca/${fixtures.list_id}`;
  await page.goto(entryPath);
  await page.getByTitle('Editar avaliação').click();
  const score = page.locator('#entry-score');
  await score.press('Home');
  await score.press('ArrowRight');
  await page.getByRole('button', { name: 'Salvar', exact: true }).click();
  await expect(page.getByRole('dialog')).not.toBeVisible();
  await page.reload();
  await page.getByTitle('Editar avaliação').click();
  await expect(score).toHaveValue('0.1');
});

test('PATCH parcial e conflito de resenha entre abas', async ({ page, context }) => {
  const fixtures = seedBrowser();
  await page.goto('/entrar');
  await page.getByLabel('E-mail', { exact: true }).fill('owner@integration.example.test');
  await page.getByLabel('Senha', { exact: true }).fill('integration-password123');
  await page.getByRole('button', { name: 'Entrar', exact: true }).click();
  await expect(page).toHaveURL((url) => url.pathname === '/');

  const path = `/biblioteca/${fixtures.list_id}`;
  const second = await context.newPage();
  const open = async (tab: typeof page) => {
    await tab.goto(path);
    await tab.getByTitle('Editar avaliação').click();
  };
  const save = (tab: typeof page) => tab.getByRole('button', { name: 'Salvar', exact: true });
  const review = (tab: typeof page) => tab.locator('#entry-review');

  await open(page);
  await open(second);
  const score = page.locator('#entry-score');
  await score.press('End');
  await score.press('Home');
  const scorePatch = page.waitForRequest((request) => request.method() === 'PATCH');
  await save(page).click();
  expect((await scorePatch).postDataJSON()).toEqual({ score: 0 });
  await expect(page.getByRole('dialog')).not.toBeVisible();
  await review(second).fill('Resenha salva sem alterar a nota.');
  const reviewPatch = second.waitForRequest((request) => request.method() === 'PATCH');
  await save(second).click();
  expect((await reviewPatch).postDataJSON()).toEqual({
    review: 'Resenha salva sem alterar a nota.',
    expected_review_id: expect.any(Number),
  });
  await expect(second.getByRole('dialog')).not.toBeVisible();

  await open(page);
  await open(second);
  await expect(score).toHaveValue('0');
  await review(page).fill('Versão publicada na primeira aba.');
  await review(second).fill('Rascunho preservado da segunda aba.');
  await save(page).click();
  await expect(page.getByRole('dialog')).not.toBeVisible();
  await save(second).click();
  await expect(
    second.getByText('Versão publicada na primeira aba.', { exact: true }),
  ).toBeVisible();
  await expect(review(second)).toHaveValue('Rascunho preservado da segunda aba.');
  await expect(save(second)).toBeDisabled();
  await second.getByRole('button', { name: 'Revisei a versão atual' }).click();
  await save(second).click();
  await expect(second.getByRole('dialog')).not.toBeVisible();
  await open(second);
  await expect(review(second)).toHaveValue('Rascunho preservado da segunda aba.');
});
