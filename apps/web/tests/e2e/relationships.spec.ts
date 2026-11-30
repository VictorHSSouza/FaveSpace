import { expect, test, type Page } from '@playwright/test';
import { seedBrowser, type Fixtures } from './setup';
import { browserOrigin } from './environment';
let fixtures: Fixtures;
async function login(page: Page, role: 'owner' | 'member') {
  await page.goto('/entrar');
  await page.getByLabel('E-mail', { exact: true }).fill(`${role}@integration.example.test`);
  await page.getByLabel('Senha', { exact: true }).fill('integration-password123');
  await page.getByRole('button', { name: 'Entrar', exact: true }).click();
  await expect(page).toHaveURL(/\/inicio$/);
}
async function privacy(page: Page, value: 'public' | 'private') {
  await page.goto('/configuracoes?aba=perfil');
  await page.getByLabel('Privacidade do perfil', { exact: true }).selectOption(value);
  await page.getByRole('button', { name: 'Salvar perfil', exact: true }).click();
  const dialog = page.getByRole('dialog');
  await expect(dialog).toBeVisible();
  await expect(dialog).toContainText(
    value === 'private' ? 'seguidores atuais' : 'pedidos de follow pendentes',
  );
  await dialog.getByRole('button', { name: 'Confirmar alteração' }).click();
  await expect(dialog).not.toBeVisible();
}
async function get(page: Page, path: string) {
  const response = await page.request.get('/api/v1' + path, {
    headers: { Accept: 'application/json', Origin: browserOrigin },
  });
  expect(response.ok()).toBe(true);
  return response.json();
}
test.beforeEach(() => {
  fixtures = seedBrowser();
});
test('solicitar, cancelar, recusar, aceitar e remover seguidor revoga conteúdo e amigos próximos', async ({
  page,
  browser,
}) => {
  test.setTimeout(180000);
  await login(page, 'owner');
  await privacy(page, 'private');
  const context = await browser.newContext({ baseURL: browserOrigin });
  try {
    const member = await context.newPage();
    await login(member, 'member');
    const request = async () => {
      await member.goto(`/perfil/${fixtures.owner_id}`);
      await member.getByRole('button', { name: 'Seguir', exact: true }).click();
      await expect(
        member.getByRole('button', { name: 'Solicitado — cancelar', exact: true }),
      ).toBeVisible();
    };
    await request();
    await member.getByRole('button', { name: 'Solicitado — cancelar', exact: true }).click();
    await expect(member.getByRole('button', { name: 'Seguir', exact: true })).toBeVisible();
    await request();
    await page.goto('/notificacoes');
    await page.getByRole('button', { name: /Nova solicitação para seguir você/ }).click();
    await expect(page).toHaveURL(/aba=solicitacoes/);
    await page.getByRole('button', { name: 'Recusar', exact: true }).click();
    await expect(page.getByText('Nenhuma solicitação pendente', { exact: true })).toBeVisible();
    await request();
    await member.goto(`/listas/${fixtures.list_id}`);
    await expect(member.getByText('Initial opinion', { exact: true })).not.toBeVisible();
    await page.goto('/configuracoes?aba=solicitacoes');
    await page.getByRole('button', { name: 'Aceitar', exact: true }).click();
    await expect(page.getByText('Nenhuma solicitação pendente', { exact: true })).toBeVisible();
    await member.goto('/notificacoes');
    await member.getByRole('button', { name: /Sua solicitação para seguir foi aceita/ }).click();
    await expect(member).toHaveURL(new RegExp(`/perfil/${fixtures.owner_id}$`));
    await member.goto(`/listas/${fixtures.list_id}`);
    await member.getByRole('tab', { name: 'Avaliação', exact: true }).click();
    await expect(member.getByText('Initial opinion', { exact: true })).toBeVisible();
    await page.goto('/configuracoes?aba=amigos');
    await page.getByRole('tab', { name: 'Adicionar seguidores' }).click();
    await page.getByRole('button', { name: 'Adicionar', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Remover da minha audiência' })).toBeVisible();
    await member.goto(`/perfil/${fixtures.owner_id}`);
    await expect(
      member.getByText('Você faz parte da audiência de amigos próximos desta pessoa.'),
    ).toBeVisible();
    await page.goto(`/perfil/${fixtures.owner_id}`);
    await page.getByRole('tab', { name: 'Seguidores', exact: true }).click();
    await page.getByRole('button', { name: 'Remover seguidor', exact: true }).click();
    await page
      .getByRole('dialog')
      .getByRole('button', { name: 'Remover seguidor', exact: true })
      .click();
    await expect(page.getByRole('dialog')).not.toBeVisible();
    await member.reload();
    await expect(
      member.getByText('Você faz parte da audiência de amigos próximos desta pessoa.'),
    ).not.toBeVisible();
    await member.goto(`/listas/${fixtures.list_id}`);
    await expect(member.getByRole('alert')).toBeVisible();
    await page.goto('/configuracoes?aba=amigos');
    await expect(page.getByText('Nenhum amigo próximo', { exact: true })).toBeVisible();
  } finally {
    await context.close();
  }
});
test('abrir perfil aceita pedidos e converte audiências sem criar versões', async ({
  page,
  browser,
}) => {
  test.setTimeout(120000);
  await login(page, 'owner');
  const before = (await get(page, `/anime/lists/${fixtures.list_id}`)).data;
  await privacy(page, 'private');
  const restricted = (await get(page, `/anime/lists/${fixtures.list_id}`)).data;
  expect(restricted.visibility).toBe('followers');
  expect(restricted.reviews[0].id).toBe(before.reviews[0].id);
  expect(restricted.reviews[0].visibility).toBe('followers');
  const context = await browser.newContext({ baseURL: browserOrigin });
  try {
    const member = await context.newPage();
    await login(member, 'member');
    await member.goto(`/perfil/${fixtures.owner_id}`);
    await member.getByRole('button', { name: 'Seguir', exact: true }).click();
    await expect(member.getByRole('button', { name: 'Solicitado — cancelar' })).toBeVisible();
    await privacy(page, 'public');
    const after = (await get(page, `/anime/lists/${fixtures.list_id}`)).data;
    expect(after.visibility).toBe('public');
    expect(after.reviews[0].id).toBe(before.reviews[0].id);
    expect(after.reviews[0].visibility).toBe('public');
    expect((await get(page, '/me/follow-requests')).data).toEqual([]);
    expect((await get(page, `/profile/${fixtures.owner_id}`)).data.followers_count).toBe(1);
    await member.goto(`/listas/${fixtures.list_id}`);
    await member.getByRole('tab', { name: 'Avaliação', exact: true }).click();
    await expect(member.getByText('Initial opinion', { exact: true })).toBeVisible();
  } finally {
    await context.close();
  }
});
test('mudança de privacidade em outra sessão preserva o editor e exige audiências válidas', async ({
  page,
  browser,
}) => {
  test.setTimeout(120000);
  await login(page, 'owner');
  await page.goto(`/listas/${fixtures.list_id}`);
  await page.getByRole('button', { name: 'Atualizar lista', exact: true }).click();
  await page
    .getByLabel('Review', { exact: true })
    .fill('Rascunho preservado após mudança de perfil');
  const context = await browser.newContext({ baseURL: browserOrigin });
  try {
    const other = await context.newPage();
    await login(other, 'owner');
    await privacy(other, 'private');
    await page.getByRole('button', { name: 'Salvar', exact: true }).click();
    await expect(page.getByRole('dialog')).toContainText('A privacidade do perfil mudou');
    await expect(page.getByLabel('Review', { exact: true })).toHaveValue(
      'Rascunho preservado após mudança de perfil',
    );
    for (const label of ['Audiência da lista', 'Audiência da review', 'Audiência do histórico'])
      await page.getByLabel(label, { exact: true }).selectOption('followers');
    await page.getByRole('button', { name: 'Salvar', exact: true }).click();
    await expect(page.getByRole('dialog')).not.toBeVisible();
    await page.getByRole('tab', { name: 'Minha avaliação', exact: true }).click();
    await expect(
      page.getByText('Rascunho preservado após mudança de perfil', { exact: true }),
    ).toBeVisible();
  } finally {
    await context.close();
  }
});
