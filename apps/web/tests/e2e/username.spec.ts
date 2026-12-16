import { expect, test, type Page } from '@playwright/test';
import { seedBrowser } from './setup';

const password = 'integration-password123';
const field = (page: Page) => page.getByLabel('Nome de usuário', { exact: true });

async function signIn(page: Page, who: string) {
  await page.goto('/entrar');
  await page.getByLabel('E-mail', { exact: true }).fill(`${who}@integration.example.test`);
  await page.getByLabel('Senha', { exact: true }).fill(password);
  await page.getByRole('button', { name: 'Entrar', exact: true }).click();
}

test('cadastro pede o nome de usuário e avisa quando já está em uso', async ({ page }) => {
  seedBrowser();
  await page.goto('/entrar?modo=cadastro');
  await page.getByLabel('Nome', { exact: true }).fill('Ana Lima');
  await page.getByLabel('E-mail', { exact: true }).fill('ana@integration.example.test');
  await page.getByLabel('Senha', { exact: true }).fill(password);
  await page.getByLabel('Confirmar senha').fill(password);
  const submit = page.locator('form').getByRole('button', { name: 'Criar conta', exact: true });
  await submit.click();
  await expect(page.getByText('Campo obrigatório.')).toBeVisible();

  await field(page).fill('@Owner_Test');
  await expect(field(page)).toHaveValue('owner_test');
  await expect(page.getByText('Este nome já está em uso.')).toBeVisible();
  // A recusa chega atrasada, quando a pessoa já digitou outro nome: não pode valer para ele.
  let refuse = () => {};
  const typed = new Promise<void>((resolve) => (refuse = resolve));
  await page.route(
    '**/api/v1/register',
    async (route) => {
      const response = await route.fetch();
      await typed;
      await route.fulfill({ response });
    },
    { times: 1 },
  );
  await submit.click();
  await field(page).fill('ana_lima');
  await expect(page.getByText('Disponível.')).toBeVisible();
  const refused = page.waitForResponse('**/api/v1/register');
  refuse();
  expect((await refused).status()).toBe(422);
  await expect(submit).toBeEnabled();
  await expect(page.getByText('Disponível.')).toBeVisible();

  // De volta ao nome recusado, o aviso aparece.
  await field(page).fill('owner_test');
  await expect(page.getByText('Este nome já está em uso.')).toBeVisible();
  await field(page).fill('ana_lima');
  await expect(page.getByText('Disponível.')).toBeVisible();
  await submit.click();
  // Direto para o primeiro acesso: o nome já foi escolhido.
  await expect(page.getByRole('dialog', { name: 'Vamos montar o seu FaveSpace.' })).toBeVisible({
    timeout: 20000,
  });
  await expect(page.getByRole('dialog', { name: 'Escolha seu nome de usuário' })).toHaveCount(0);
});

test('conta sem nome de usuário escolhe um antes de usar o site', async ({ page }) => {
  seedBrowser();
  await signIn(page, 'newcomer');
  const gate = page.getByRole('dialog', { name: 'Escolha seu nome de usuário' });
  await expect(gate).toBeVisible({ timeout: 20000 });
  await expect(field(page)).toHaveValue('nina_souza');
  await expect(gate.getByText('Disponível.')).toBeVisible();

  // Esc não fecha, nem duas vezes; recarregar também não escapa.
  await page.keyboard.press('Escape');
  await page.keyboard.press('Escape');
  await expect(gate).toBeVisible();
  await page.reload();
  await expect(gate).toBeVisible();

  await field(page).fill('nina');
  await gate.getByRole('button', { name: 'Continuar' }).click();
  await expect(gate).toHaveCount(0);
  await expect(page.getByRole('dialog', { name: 'Vamos montar o seu FaveSpace.' })).toBeVisible();
  await page.getByRole('button', { name: 'Pular por agora' }).click();
  await page.goto('/perfil');
  await expect(page.getByText('@nina', { exact: true })).toBeVisible();
});

test('dá para sair da conta sem escolher', async ({ page }) => {
  seedBrowser();
  await signIn(page, 'newcomer');
  await page.getByRole('button', { name: 'Sair da conta' }).click();
  await expect(page).toHaveURL(/entrar/);
  await expect(page.getByRole('dialog')).toHaveCount(0);
});

test('trocar o nome nas configurações espera 30 dias, mas dá para voltar atrás', async ({
  page,
}) => {
  seedBrowser();
  await signIn(page, 'member');
  await expect(page).toHaveURL((url) => url.pathname === '/', { timeout: 20000 });
  await page.goto('/configuracoes/conta');
  const dialog = page.getByRole('dialog', { name: 'Trocar nome de usuário' });
  const change = async (name: string) => {
    await page.getByRole('button', { name: 'Trocar nome' }).click();
    await field(page).fill(name);
    await dialog.getByRole('button', { name: 'Trocar', exact: true }).click();
  };

  await change('membro_novo');
  await expect(page.getByText(/@membro_novo\s+· outro nome a partir de/)).toBeVisible();
  await change('terceiro_nome');
  await expect(
    dialog.getByText(/^Você poderá escolher outro nome em .+ de \d{4}\.$/),
  ).toBeVisible();
  await dialog.getByRole('button', { name: 'Cancelar' }).click();
  await change('member_test');
  await expect(page.getByText(/@member_test\s+· outro nome a partir de/)).toBeVisible();
});
