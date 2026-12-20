import { expect, test, type Page } from '@playwright/test';
import { artisan, seedBrowser } from './setup';

async function signIn(page: Page, who: string) {
  await page.goto('/entrar');
  await page
    .getByLabel('E-mail ou nome de usuário', { exact: true })
    .fill(`${who}@integration.example.test`);
  await page.getByLabel('Senha', { exact: true }).fill('integration-password123');
  await page.getByRole('button', { name: 'Entrar', exact: true }).click();
  await expect(page).toHaveURL((url) => url.pathname === '/', { timeout: 20000 });
}

/** Pedido à API com a sessão e o token CSRF da página. */
async function api(page: Page, method: string, path: string, body: unknown) {
  return page.evaluate(
    async ({ method, path, body }) => {
      const token = decodeURIComponent(document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1] ?? '');
      const response = await fetch(`/api/v1${path}`, {
        method,
        credentials: 'include',
        headers: {
          Accept: 'application/json',
          'Content-Type': 'application/json',
          'X-XSRF-TOKEN': token,
        },
        body: JSON.stringify(body),
      });
      return { status: response.status, json: await response.json().catch(() => null) };
    },
    { method, path, body },
  );
}

test('desafios: o destaque esconde quem lidera até o voto, e o encerrado mostra quem venceu', async ({
  browser,
}) => {
  const fixtures = seedBrowser();
  const admin = await (await browser.newContext()).newPage();
  await signIn(admin, 'admin');
  const featured = await api(admin, 'POST', '/moderation/challenges', {
    title: 'Melhor vilão',
    group_size: 1,
    status: 'active',
    featured: true,
  });
  expect(featured.status).toBe(201);
  const other = await api(admin, 'POST', '/moderation/challenges', {
    title: 'Melhor rival',
    group_size: 2,
    status: 'active',
  });
  expect(other.status).toBe(201);

  const member = await (await browser.newContext()).newPage();
  await signIn(member, 'member');
  await member.goto('/desafios');
  const spotlight = member.getByRole('region', { name: 'Melhor vilão' });
  await expect(spotlight).toContainText('Desafio da semana');
  await expect(spotlight).toContainText('Vote para ver quem lidera');
  await expect(member.getByRole('button', { name: 'Ainda não votei (1)' })).toBeVisible();

  const vote = await api(member, 'PUT', '/challenges/melhor-vilao/entry', {
    picks: [{ character_ids: [fixtures.character_id] }],
  });
  expect(vote.status).toBe(201);
  await member.reload();
  const podium = spotlight.getByRole('list', { name: 'Quem lidera agora' });
  await expect(podium).toContainText('Integration character');
  await expect(podium).toContainText('100%');
  await expect(spotlight.getByRole('link', { name: 'Ver ranking' })).toBeVisible();
  await expect(member.getByRole('region', { name: 'Seus Tops' })).toContainText(
    '1º Integration character',
  );

  const close = await api(admin, 'PATCH', `/moderation/challenges/${featured.json.data.id}`, {
    status: 'closed',
  });
  expect(close.status).toBe(200);
  await member.reload();
  await expect(member.getByRole('region', { name: 'Encerrados' })).toContainText(
    'Venceu Integration character, com 100%',
  );
  await expect(member.getByRole('region', { name: 'Abertos' })).toContainText('Melhor rival');
});

test('desafio de trio no celular: o Top, o ranking e o destaque cabem na tela', async ({
  browser,
}) => {
  seedBrowser();
  const names = ['Gon Freecss', 'Killua Zoldyck', 'Kurapika Kurta'];
  const output = artisan(
    'tinker',
    '--execute',
    `echo json_encode(App\\Models\\Character::factory()->count(3)->sequence(fn ($s) => ["source" => "jikan", "name" => ${JSON.stringify(names).replaceAll('"', "'")}[$s->index]])->create()->pluck("id"));`,
  );
  const ids = JSON.parse(output.trim().split('\n').pop()!) as number[];
  const admin = await (await browser.newContext()).newPage();
  await signIn(admin, 'admin');
  await api(admin, 'POST', '/moderation/challenges', {
    title: 'Melhor trio',
    group_size: 3,
    status: 'active',
    featured: true,
  });

  const member = await (
    await browser.newContext({ viewport: { width: 390, height: 844 } })
  ).newPage();
  await signIn(member, 'member');
  const vote = await api(member, 'PUT', '/challenges/melhor-trio/entry', {
    picks: [{ character_ids: ids }],
  });
  expect(vote.status).toBe(201);
  const overflow = () =>
    member.evaluate(
      () => document.documentElement.scrollWidth - document.documentElement.clientWidth,
    );

  await member.goto('/desafios/melhor-trio');
  await expect(member.getByRole('heading', { name: 'Meu Top' })).toBeVisible();
  await expect(
    member.getByText('Gon Freecss & Killua Zoldyck & Kurapika Kurta').first(),
  ).toBeVisible();
  expect(await overflow()).toBe(0);

  await member.goto('/desafios');
  const podium = member.getByRole('list', { name: 'Quem lidera agora' });
  await expect(podium.getByRole('img', { name: 'Kurapika Kurta' })).toBeVisible();
  expect(await overflow()).toBe(0);
});
