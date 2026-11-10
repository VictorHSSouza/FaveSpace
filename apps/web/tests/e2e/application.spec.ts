import { expect, test, type Page } from '@playwright/test';
import { readFileSync } from 'node:fs';
import seedBrowser from './setup';

const fixture = () =>
  JSON.parse(readFileSync('test-results/fixtures.json', 'utf8')) as {
    anime_id: number;
    new_anime_id: number;
    franchise_id: number;
    list_id: number;
    review_id: number;
    author_id: number;
  };
async function login(page: Page, role = 'reader', fresh = false) {
  if (role === 'reader' && !fresh) {
    await page.goto('/inicio');
    const welcome = page.getByRole('heading', { name: /Que bom ter você aqui/ });
    await expect(
      welcome.or(page.getByRole('button', { name: 'Entrar no meu espaço' })),
    ).toBeVisible();
    if (await welcome.isVisible()) return;
  } else {
    await page.context().clearCookies();
    await page.goto('/entrar');
  }
  await page.getByLabel('E-mail', { exact: true }).fill(`${role}@favespace.test`);
  await page.getByLabel('Senha', { exact: true }).fill('BrowserPassword123!');
  await page.getByRole('button', { name: 'Entrar no meu espaço' }).click();
  await expect(
    page.getByRole('link', { name: `Perfil de Browser ${role[0]!.toUpperCase()}${role.slice(1)}` }),
  ).toBeVisible();
  await expect(page).toHaveURL(/\/inicio$/);
}
const errors: string[] = [];
test.beforeEach(async ({ page }) => {
  await seedBrowser();
  await page
    .context()
    .addCookies(JSON.parse(readFileSync('test-results/reader-session.json', 'utf8')).cookies);
  errors.length = 0;
  page.on('pageerror', (error) => errors.push(error.message));
});
test.afterEach(() => {
  expect(errors).toEqual([]);
});

test('Sanctum autentica com CSRF, restaura a sessão e encerra o acesso', async ({
  page,
  context,
}) => {
  let sentCsrf = false;
  page.on('request', (request) => {
    if (request.url().endsWith('/api/v1/login')) sentCsrf = !!request.headers()['x-xsrf-token'];
  });
  await login(page, 'reader', true);
  expect(sentCsrf).toBe(true);
  expect((await context.cookies()).some((cookie) => cookie.name === 'XSRF-TOKEN')).toBe(true);
  await page.reload();
  await expect(page.getByRole('heading', { name: /Que bom ter você aqui/ })).toBeVisible();
  await page
    .getByRole('button', { name: 'Sair da conta', exact: true })
    .filter({ visible: true })
    .click();
  await expect(page).toHaveURL(/\/entrar$/);
  await page.goto('/minha-lista');
  await expect(page).toHaveURL(/\/entrar\?redirect=/);
});

test('catálogo cria e atualiza uma lista com review persistida', async ({ page }) => {
  await login(page);
  await page.goto(`/animes/${fixture().new_anime_id}`);
  await page.getByRole('button', { name: 'Acompanhar franquia' }).click();
  const dialog = page.getByRole('dialog');
  await expect(dialog).toBeVisible();
  await dialog
    .getByRole('combobox', { name: 'Status', exact: true })
    .selectOption({ label: 'Assistindo' });
  await dialog.getByLabel('Nota pessoal').fill('8.5');
  await dialog.getByLabel('Sua primeira review').fill('Uma descoberta que vale compartilhar.');
  await dialog.getByLabel('Tornar minha lista pública').check();
  await dialog.getByRole('button', { name: 'Salvar na minha lista' }).click();
  await expect(page).toHaveURL(/\/listas\/\d+$/);
  await expect(page.getByRole('heading', { name: 'Frieren', exact: true })).toBeVisible();
  await expect(
    page.getByText('Uma descoberta que vale compartilhar.', { exact: true }),
  ).toBeVisible();
  await page.reload();
  await expect(
    page.getByText('Uma descoberta que vale compartilhar.', { exact: true }),
  ).toBeVisible();
  await page.getByRole('button', { name: 'Atualizar lista' }).click();
  await page.getByLabel('Progresso', { exact: true }).fill('3');
  await page.getByRole('button', { name: 'Salvar na minha lista' }).click();
  await expect(
    page.getByRole('status').filter({ hasText: 'Sua lista foi atualizada.' }),
  ).toBeVisible();
});

test('reviews escapam HTML, recebem comentários e são salvas privadamente', async ({ page }) => {
  await login(page);
  await page.goto(`/reviews/franchise/${fixture().review_id}`);
  await expect(
    page.getByText('Uma história incrível. <script>window.injected = true</script>', {
      exact: true,
    }),
  ).toBeVisible();
  expect(await page.evaluate(() => 'injected' in window)).toBe(false);
  await page.getByRole('button', { name: /curtidas/ }).click();
  await expect(page.getByRole('button', { name: '1 curtidas' })).toHaveAttribute(
    'aria-pressed',
    'true',
  );
  await page.getByRole('button', { name: 'Salvar', exact: true }).click();
  await expect(page.getByRole('button', { name: 'Salva', exact: true })).toBeVisible();
  await page
    .getByLabel('Sua opinião', { exact: true })
    .fill('Concordo! Essa história também me marcou.');
  await page.getByRole('button', { name: 'Publicar comentário' }).click();
  await expect(
    page.getByText('Concordo! Essa história também me marcou.', { exact: true }),
  ).toBeVisible();
  await page.goto('/favoritos');
  await page.getByRole('button', { name: 'Textos salvos', exact: true }).click();
  await expect(
    page.getByText('Uma história incrível. <script>window.injected = true</script>', {
      exact: true,
    }),
  ).toBeVisible();
});

test('perfil reflete seguir e deixar de seguir', async ({ page }) => {
  await login(page);
  await page.goto(`/perfil/${fixture().author_id}`);
  await page.getByRole('button', { name: 'Deixar de seguir Browser Author', exact: true }).click();
  await expect(
    page.getByRole('button', { name: 'Seguir Browser Author', exact: true }),
  ).toBeVisible();
  await page.getByRole('button', { name: 'Seguir Browser Author', exact: true }).click();
  await expect(
    page.getByRole('button', { name: 'Deixar de seguir Browser Author', exact: true }),
  ).toBeVisible();
});

test('conta nova recebe orientação de verificação sem perder acesso à leitura', async ({
  page,
}) => {
  await page.context().clearCookies();
  await page.goto('/cadastro');
  await page.getByLabel('Como podemos chamar você?').fill('Nova pessoa');
  await page.getByLabel('E-mail', { exact: true }).fill(`new-${Date.now()}@favespace.test`);
  await page.getByLabel('Senha', { exact: true }).fill('BrowserPassword123!');
  await page.getByLabel('Confirme a senha').fill('BrowserPassword123!');
  await page.getByRole('button', { name: 'Criar meu espaço' }).click();
  await expect(page).toHaveURL(/\/verificar-email$/);
  await page.getByRole('link', { name: 'Explorar enquanto isso' }).click();
  await expect(page.getByText(/Verifique seu e-mail para publicar e interagir/)).toBeVisible();
  await page.goto(`/animes/${fixture().anime_id}`);
  await page.getByRole('button', { name: 'Acompanhar franquia' }).click();
  await page.getByRole('dialog').getByRole('button', { name: 'Salvar na minha lista' }).click();
  await expect(page.getByRole('alert')).toContainText('Verifique seu e-mail');
});

test('navegação funciona no celular sem rolagem horizontal', async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 844 });
  await login(page);
  await page
    .getByRole('navigation', { name: 'Principal no celular' })
    .getByRole('link', { name: 'Explorar' })
    .click();
  await expect(page.getByRole('heading', { name: 'Seu próximo favorito.' })).toBeVisible();
  expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(
    true,
  );
  await page.getByLabel('Pesquisar no catálogo').fill('Cowboy');
  await expect(page.getByRole('heading', { name: 'Resultados para “Cowboy”' })).toBeVisible();
  await expect(page.getByRole('heading', { name: 'Cowboy Bebop', exact: true })).toBeVisible();
});

test('somente administrador acessa as ferramentas de moderação', async ({ page }) => {
  await login(page, 'admin');
  await page.goto('/moderacao');
  await expect(page.getByRole('heading', { name: 'Moderação.', exact: true })).toBeVisible();
  await page
    .getByRole('button', { name: 'Sair da conta', exact: true })
    .filter({ visible: true })
    .click();
  await expect(page).toHaveURL(/\/entrar$/);
  await login(page);
  await page.goto('/moderacao');
  await expect(page).toHaveURL(/\/inicio$/);
});

test('favoritos de listas são organizados em pastas sem perder a marcação ao excluir a pasta', async ({
  page,
}) => {
  await login(page);
  await page.goto(`/listas/${fixture().list_id}`);
  await page.getByRole('button', { name: 'Favoritar lista', exact: true }).click();
  await page.goto('/favoritos');
  await page.getByRole('button', { name: 'Nova pasta' }).click();
  await page.getByRole('dialog').getByLabel('Nome da pasta').fill('Histórias para revisitar');
  await page.getByRole('dialog').getByRole('button', { name: 'Confirmar' }).click();
  await expect(page.getByRole('dialog')).not.toBeVisible();
  await page.getByLabel('Organizar em pasta').selectOption({ label: 'Histórias para revisitar' });
  await expect(
    page.getByRole('status').filter({ hasText: 'Seus favoritos foram atualizados.' }).first(),
  ).toBeVisible();
  await page.getByRole('button', { name: 'Minhas pastas', exact: true }).click();
  await expect(page.getByText('1 listas', { exact: true })).toBeVisible();
  await page.getByRole('button', { name: 'Renomear', exact: true }).click();
  await page.getByRole('dialog').getByLabel('Nome da pasta').fill('Minhas grandes histórias');
  await page.getByRole('dialog').getByRole('button', { name: 'Confirmar' }).click();
  await expect(page.getByRole('dialog')).not.toBeVisible();
  await expect(page.getByText('Minhas grandes histórias', { exact: true })).toBeVisible();
  await page.getByRole('button', { name: 'Excluir', exact: true }).click();
  await page.getByRole('dialog').getByRole('button', { name: 'Confirmar' }).click();
  await expect(page.getByRole('dialog')).not.toBeVisible();
  await page.getByRole('button', { name: 'Catálogo e listas' }).click();
  await expect(page.getByRole('heading', { name: 'Cowboy Bebop', exact: true })).toBeVisible();
  await expect(page.getByLabel('Organizar em pasta')).toHaveValue('0');
});

test('lista tornada privada deixa de aparecer para outra conta', async ({ page, browser }) => {
  await login(page);
  await page.goto(`/reviews/franchise/${fixture().review_id}`);
  await expect(page.getByText(/Uma história incrível/)).toBeVisible();
  const context = await browser.newContext({ baseURL: 'http://localhost:3000' });
  try {
    const author = await context.newPage();
    author.on('pageerror', (error) => errors.push(error.message));
    await login(author, 'author');
    await author.goto(`http://localhost:3000/listas/${fixture().list_id}`);
    await author.getByRole('button', { name: 'Atualizar lista' }).click();
    await author.getByLabel('Tornar minha lista pública').uncheck();
    await author.getByRole('button', { name: 'Salvar na minha lista' }).click();
    await expect(
      author.getByRole('status').filter({ hasText: 'Sua lista foi atualizada.' }),
    ).toBeVisible();
    await page.reload();
    await expect(
      page.getByText('Este conteúdo não está disponível.', { exact: true }),
    ).toBeVisible();
    await expect(page.getByText(/Uma história incrível/)).not.toBeVisible();
  } finally {
    await context.close();
  }
});

test('bloqueio remove o acesso ao perfil e pode ser desfeito nas configurações', async ({
  page,
}) => {
  await login(page);
  await page.goto(`/perfil/${fixture().author_id}`);
  await page.getByRole('button', { name: 'Bloquear conta', exact: true }).click();
  await page.getByRole('dialog').getByRole('button', { name: 'Confirmar' }).click();
  await expect(page).toHaveURL(/\/inicio$/);
  await page.goto(`/perfil/${fixture().author_id}`);
  await expect(page.getByText('Este conteúdo não está disponível.', { exact: true })).toBeVisible();
  await page.goto('/configuracoes');
  await expect(page.getByText('Browser Author', { exact: true })).toBeVisible();
  await page.getByRole('button', { name: 'Desbloquear', exact: true }).click();
  await expect(page.getByRole('heading', { name: 'Nenhuma conta bloqueada' })).toBeVisible();
  await page.goto(`/perfil/${fixture().author_id}`);
  await expect(page.getByRole('heading', { name: 'Browser Author', exact: true })).toBeVisible();
});

test('notificação abre a conversa e é marcada como lida', async ({ page }) => {
  await login(page);
  await page.goto(`/reviews/franchise/${fixture().review_id}`);
  await page.getByLabel('Sua opinião', { exact: true }).fill('Uma nova conversa para notificar.');
  await page.getByRole('button', { name: 'Publicar comentário' }).click();
  await expect(page.getByText('Uma nova conversa para notificar.', { exact: true })).toBeVisible();
  await login(page, 'author');
  await page.goto('/notificacoes');
  await page.getByRole('button', { name: /Uma nova opinião chegou/ }).click();
  await expect(page).toHaveURL(new RegExp(`/reviews/franchise/${fixture().review_id}$`));
  await page.goto('/notificacoes');
  await expect(page.getByRole('button', { name: /Uma nova opinião chegou/ })).toContainText('Lida');
});

test('denúncia recebe decisão administrativa e aparece na auditoria', async ({ page }) => {
  await login(page);
  await page.goto(`/reviews/franchise/${fixture().review_id}`);
  await page.getByRole('button', { name: 'Denunciar review', exact: true }).click();
  await page.getByLabel('Motivo da denúncia').fill('Relato sintético para o teste de moderação.');
  await page.getByRole('dialog').getByRole('button', { name: 'Confirmar' }).click();
  await expect(page.getByRole('dialog')).not.toBeVisible();
  await login(page, 'admin');
  await page.goto('/moderacao');
  await page.getByRole('button', { name: 'Analisar denúncia' }).click();
  await page.getByLabel('Motivo administrativo').fill('Análise sintética concluída no teste.');
  await page.getByRole('dialog').getByRole('button', { name: 'Confirmar' }).click();
  await expect(page.getByRole('dialog')).not.toBeVisible();
  await page.getByRole('button', { name: 'Auditoria', exact: true }).click();
  await expect(
    page.getByText('Análise sintética concluída no teste.', { exact: true }),
  ).toBeVisible();
});
