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
  // O primeiro login acorda o servidor PHP recém-iniciado (hash da senha, caches): pode passar de 5 s.
  await expect(page).toHaveURL((url) => url.pathname === '/', { timeout: 20000 });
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
  await page.keyboard.press('Escape');

  // As estatísticas refletem a nota salva: 0,1 cai na faixa da nota 1.
  await page.goto('/perfil/estatisticas');
  await expect(page.getByRole('heading', { name: 'Estatísticas' })).toBeVisible();
  const average = page.locator('dl > div', { hasText: 'nota média' });
  await expect(average.locator('dd')).toHaveText('0.1');
  await expect(page.getByRole('img', { name: /Animes por nota: 1: 1,/ })).toBeVisible();

  // Ordem assistida: concluir com uma data antiga e ordenar pela conclusão.
  await page.goto(entryPath);
  await page.getByTitle('Editar avaliação').click();
  await page.locator('#entry-status').selectOption({ label: 'Completo' });
  await page.locator('#entry-completed').fill('2024-03-01');
  const review = page.locator('#entry-review');
  if (!(await review.inputValue()).trim()) await review.fill('Terminei e gostei.');
  await page.getByRole('button', { name: 'Salvar', exact: true }).click();
  await expect(page.getByRole('dialog')).not.toBeVisible();

  await page.goto('/biblioteca?sort=completed_at');
  await expect(page.getByText('Terminou em 01/03/2024')).toBeVisible();
  await expect(page.getByRole('combobox', { name: 'Ordem mais antigos primeiro' })).toHaveValue(
    'asc',
  );

  // Spoiler: a marcação fica salva e o autor continua vendo a própria resenha sem aviso.
  await page.goto(entryPath);
  await page.getByTitle('Editar avaliação').click();
  await page.locator('#entry-spoiler').check();
  await page.getByRole('button', { name: 'Salvar', exact: true }).click();
  await expect(page.getByRole('dialog')).not.toBeVisible();
  await page.reload();
  await expect(page.getByRole('button', { name: 'Contém spoiler · mostrar' })).toHaveCount(0);
  await page.getByTitle('Editar avaliação').click();
  await expect(page.locator('#entry-spoiler')).toBeChecked();
  await page.keyboard.press('Escape');

  // A preferência de leitura fica na conta.
  await page.goto('/configuracoes/privacidade');
  const spoilers = page.getByRole('checkbox', { name: /Mostrar spoilers sem aviso/ });
  await spoilers.check();
  await expect(page.getByText('Spoilers aparecem sem aviso.')).toBeVisible();
  await page.reload();
  await expect(spoilers).toBeChecked();
});
