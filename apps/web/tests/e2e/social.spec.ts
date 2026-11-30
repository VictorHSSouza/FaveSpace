import { test, expect, type Page } from '@playwright/test';
import { seedBrowser, type Fixtures } from './setup';
import { browserOrigin } from './environment';
let fixtures: Fixtures;
async function login(page: Page, role = 'owner') {
  await page.goto('/entrar');
  await page.getByLabel('E-mail', { exact: true }).fill(`${role}@integration.example.test`);
  await page.getByLabel('Senha', { exact: true }).fill('integration-password123');
  await page.getByRole('button', { name: 'Entrar', exact: true }).click();
  await expect(page).toHaveURL(/\/inicio$/);
}
async function write(page: Page, method: string, path: string, data?: unknown) {
  const cookie = (await page.context().cookies()).find((cookie) => cookie.name === 'XSRF-TOKEN');
  const response = await page.request.fetch('/api/v1' + path, {
    method,
    data,
    headers: {
      Accept: 'application/json',
      Origin: browserOrigin,
      'X-XSRF-TOKEN': decodeURIComponent(cookie!.value),
    },
  });
  expect(response.ok(), await response.text()).toBe(true);
  return response.json();
}
async function reviewId(page: Page) {
  const response = await page.request.get(`/api/v1/anime/lists/${fixtures.list_id}`, {
    headers: { Accept: 'application/json', Origin: browserOrigin },
  });
  expect(response.ok()).toBe(true);
  const result = await response.json();
  return result.data.reviews[0].id as number;
}
test.beforeEach(() => {
  fixtures = seedBrowser();
});
test('comentários com spoiler e salvamento privado de texto', async ({ page }) => {
  await login(page, 'member');
  const id = await reviewId(page);
  await page.goto(`/reviews/franchise/${id}`);
  await page.getByRole('button', { name: 'Salvar review privadamente', exact: true }).click();
  await expect(
    page.getByRole('button', { name: 'Salvar review privadamente', exact: true }),
  ).toHaveAttribute('aria-pressed', 'true');
  await page.getByLabel('Seu comentário', { exact: true }).fill('Comentário protegido por spoiler');
  await page.getByLabel('Contém spoiler', { exact: true }).check();
  await page.getByRole('button', { name: 'Publicar comentário', exact: true }).click();
  await expect(page.getByLabel('Seu comentário', { exact: true })).toHaveValue('');
  await expect(
    page.getByText('Comentário protegido por spoiler', { exact: true }),
  ).not.toBeVisible();
  await page.getByRole('button', { name: 'Mostrar comentário com spoiler' }).click();
  await expect(page.getByText('Comentário protegido por spoiler', { exact: true })).toBeVisible();
  await page.goto('/favoritos');
  await page.getByRole('tab', { name: 'Textos salvos', exact: true }).click();
  await expect(page.getByText('Initial opinion', { exact: true })).toBeVisible();
});
test('pastas privadas preservam listas favoritadas após exclusão', async ({ page }) => {
  await login(page, 'member');
  await page.goto(`/listas/${fixtures.list_id}`);
  await page.getByRole('button', { name: /^Favoritar lista/ }).click();
  await page.goto('/favoritos');
  await page.getByRole('button', { name: 'Nova pasta', exact: true }).click();
  await page.getByLabel('Nome da pasta', { exact: true }).fill('Para rever');
  await page.getByRole('button', { name: 'Salvar pasta', exact: true }).click();
  await expect(page.getByRole('dialog')).not.toBeVisible();
  await page
    .getByRole('combobox', { name: 'Organizar em pasta', exact: true })
    .selectOption({ label: 'Para rever' });
  await page.getByRole('tab', { name: 'Pastas', exact: true }).click();
  await expect(page.getByText('1 listas acessíveis', { exact: true })).toBeVisible();
  await page.getByRole('button', { name: 'Excluir', exact: true }).click();
  await page.getByRole('button', { name: 'Excluir pasta', exact: true }).click();
  await expect(page.getByRole('dialog')).not.toBeVisible();
  await page.getByRole('tab', { name: 'Catálogo e listas', exact: true }).click();
  await expect(page.getByRole('heading', { name: 'Integration anime' })).toBeVisible();
  await expect(page.getByRole('combobox', { name: 'Organizar em pasta', exact: true })).toHaveValue(
    '',
  );
});
test('cinco audiências respeitam follows, perfil e amigos próximos diretos', async ({
  page,
  browser,
}) => {
  test.setTimeout(120000);
  await login(page);
  const context = await browser.newContext({ baseURL: browserOrigin });
  try {
    const member = await context.newPage();
    await login(member, 'member');
    const assertAccess = async (allowed: boolean) => {
      await member.goto(`/listas/${fixtures.list_id}`);
      if (allowed) {
        await member.getByRole('tab', { name: 'Avaliação', exact: true }).click();
        await expect(member.getByText('Initial opinion', { exact: true })).toBeVisible();
      } else {
        await expect(member.getByRole('alert')).toBeVisible();
        await expect(member.getByText('Initial opinion', { exact: true })).not.toBeVisible();
      }
    };
    await assertAccess(true);
    await write(page, 'PUT', '/profile/me', { visibility: 'private' });
    await assertAccess(false);
    const requested = await write(member, 'POST', `/users/${fixtures.owner_id}/follow`);
    expect(requested.data.status).toBe('requested');
    await write(page, 'PATCH', `/follow-requests/${requested.data.follow_request_id}`, {
      decision: 'accepted',
    });
    await assertAccess(true);
    await write(page, 'PUT', '/profile/me', { visibility: 'public' });
    await write(page, 'PATCH', `/anime/lists/${fixtures.list_id}`, { visibility: 'friends' });
    await assertAccess(false);
    await write(page, 'POST', `/users/${fixtures.member_id}/follow`);
    await write(member, 'POST', `/users/${fixtures.owner_id}/follow`);
    await assertAccess(true);
    await write(page, 'PATCH', `/anime/lists/${fixtures.list_id}`, { visibility: 'close_friends' });
    await assertAccess(false);
    await write(page, 'POST', `/users/${fixtures.member_id}/close-friends`);
    await assertAccess(true);
    await write(page, 'PATCH', `/anime/lists/${fixtures.list_id}`, { visibility: 'private' });
    await assertAccess(false);
    await page.goto(`/listas/${fixtures.list_id}`);
    await page.getByRole('tab', { name: 'Minha avaliação', exact: true }).click();
    await expect(page.getByText('Initial opinion', { exact: true })).toBeVisible();
  } finally {
    await context.close();
  }
});
test('histórico privado não oculta a atual nem oferece versão antiga como fallback', async ({
  page,
  browser,
}) => {
  await login(page);
  const oldId = await reviewId(page);
  const result = await write(page, 'PATCH', `/anime/lists/${fixtures.list_id}`, {
    review: 'Review atual acessível',
    expected_review_id: oldId,
    history_visibility: 'private',
  });
  const currentId = result.data.reviews[0].id;
  const context = await browser.newContext({ baseURL: browserOrigin });
  try {
    const member = await context.newPage();
    await login(member, 'member');
    await member.goto(`/reviews/franchise/${currentId}`);
    await expect(member.getByText('Review atual acessível', { exact: true })).toBeVisible();
    await member.goto(`/reviews/franchise/${oldId}`);
    await expect(member.getByText('Initial opinion', { exact: true })).not.toBeVisible();
    await expect(member.getByRole('alert')).toBeVisible();
    await write(member, 'POST', `/users/${fixtures.owner_id}/follow`);
    await write(page, 'PATCH', `/anime/lists/${fixtures.list_id}`, {
      review_visibility: 'private',
    });
    await member.goto('/atividades');
    await expect(member.getByText('Initial opinion', { exact: true })).not.toBeVisible();
    await expect(member.getByText('Review atual acessível', { exact: true })).not.toBeVisible();
  } finally {
    await context.close();
  }
});
test('feed real e bloqueio removem acesso sem restaurar vínculo ao desbloquear', async ({
  page,
}) => {
  await login(page, 'member');
  await page.goto(`/perfil/${fixtures.owner_id}`);
  await page.getByRole('button', { name: 'Seguir', exact: true }).click();
  await page.goto('/atividades');
  await expect(page.getByText('Initial opinion', { exact: true })).toBeVisible();
  await page.setViewportSize({ width: 1440, height: 1000 });
  await page.screenshot({ path: 'test-results/desktop-feed.png', fullPage: true });
  await page.setViewportSize({ width: 390, height: 844 });
  await page.screenshot({ path: 'test-results/mobile-feed-populated.png', fullPage: true });
  await page.setViewportSize({ width: 1440, height: 1000 });
  await page.goto(`/perfil/${fixtures.owner_id}`);
  await page.getByRole('button', { name: 'Bloquear', exact: true }).click();
  await page.getByRole('dialog').getByRole('button', { name: 'Bloquear', exact: true }).click();
  await expect(page).toHaveURL(/\/inicio$/);
  await page.goto('/atividades');
  await expect(page.getByText('Initial opinion', { exact: true })).not.toBeVisible();
  await page.goto('/configuracoes?aba=bloqueios');
  await page.getByRole('button', { name: 'Desbloquear', exact: true }).click();
  await page.goto(`/perfil/${fixtures.owner_id}`);
  await expect(page.getByRole('button', { name: 'Seguir', exact: true })).toBeVisible();
});
test('contrato do perfil confirma o follow gravado', async ({ page }) => {
  await login(page, 'member');
  await write(page, 'POST', `/users/${fixtures.owner_id}/follow`);
  const response = await page.request.get(`/api/v1/profile/${fixtures.owner_id}`, {
    headers: { Accept: 'application/json', Origin: browserOrigin },
  });
  expect(response.ok()).toBe(true);
  const result = await response.json();
  expect(result.data.followers_count).toBe(1);
  expect(
    result.data.viewer_follows,
    'Backend: o perfil deve confirmar o follow já persistido',
  ).toBe(true);
});
