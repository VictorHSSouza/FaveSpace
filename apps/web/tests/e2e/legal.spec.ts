import { expect, test, type Page } from '@playwright/test';
import { artisan, confirmEmail, seedBrowser } from './setup';

const password = 'integration-password123';

async function signIn(page: Page, who: string) {
  await page.goto('/entrar');
  await page
    .getByLabel('E-mail ou nome de usuário', { exact: true })
    .fill(`${who}@integration.example.test`);
  await page.getByLabel('Senha', { exact: true }).fill(password);
  await page.getByRole('button', { name: 'Entrar', exact: true }).click();
}

test('cadastro exige o aceite e contas antigas aceitam no próximo acesso', async ({
  page: newcomer,
  browser,
}) => {
  test.setTimeout(120000);
  seedBrowser();
  let page = newcomer;
  // As páginas abrem sem login.
  await page.goto('/termos');
  await expect(page.getByRole('heading', { name: 'Termos de uso', level: 1 })).toBeVisible();
  await page.getByRole('link', { name: 'Política de privacidade' }).last().click();
  await expect(
    page.getByRole('heading', { name: 'Política de privacidade', level: 1 }),
  ).toBeVisible();

  await page.goto('/entrar?modo=cadastro');
  await page.getByLabel('Nome', { exact: true }).fill('Ana Lima');
  await page.getByLabel('Nome de usuário', { exact: true }).fill('ana_lima');
  await page.getByLabel('E-mail', { exact: true }).fill('ana@integration.example.test');
  await page.getByLabel('Senha', { exact: true }).fill(password);
  await page.getByLabel('Confirmar senha').fill(password);
  const submit = page.locator('form').getByRole('button', { name: 'Criar conta', exact: true });
  await expect(page.getByText('Disponível.')).toBeVisible();
  await submit.click();
  await expect(
    page.getByText('Para criar a conta, confirme a idade e aceite os termos.'),
  ).toBeVisible();
  await page.getByLabel(/Tenho 13 anos ou mais/).check();
  await submit.click();

  // Conta nova espera o e-mail confirmado.
  await expect(page.getByRole('heading', { name: 'Confirme seu e-mail' })).toBeVisible({
    timeout: 20000,
  });
  confirmEmail('ana@integration.example.test');
  await page.getByRole('button', { name: 'Já confirmei' }).click();
  await expect(page.getByRole('dialog', { name: 'Vamos montar o seu FaveSpace.' })).toBeVisible({
    timeout: 20000,
  });
  await expect(page.getByRole('dialog', { name: 'Termos de uso e privacidade' })).toHaveCount(0);

  // Conta de antes dos termos: o site pede o aceite antes de seguir.
  page = await browser.newPage();
  artisan(
    'tinker',
    "--execute=App\\Models\\User::where('username', 'member_test')->update(['terms_version' => null, 'terms_accepted_at' => null]);",
  );
  await signIn(page, 'member');
  const dialog = page.getByRole('dialog', { name: 'Termos de uso e privacidade' });
  await expect(dialog).toBeVisible();
  const accept = dialog.getByRole('button', { name: 'Aceitar e continuar' });
  await expect(accept).toBeDisabled();
  await dialog.getByLabel(/Tenho 13 anos ou mais/).check();
  await accept.click();
  await expect(dialog).toHaveCount(0);
  await page.reload();
  await expect(page.getByRole('heading', { level: 1 }).first()).toBeVisible();
  await expect(dialog).toHaveCount(0);
});

test('perfil denunciado chega à moderação, que apaga a bio', async ({ page: member, browser }) => {
  test.setTimeout(120000);
  let page = member;
  const fixtures = seedBrowser();
  artisan(
    'tinker',
    "--execute=App\\Models\\User::where('username', 'owner_test')->update(['name' => 'Olívia Dono', 'bio' => 'Bio com ofensa']);",
  );
  await signIn(page, 'member');
  await page.waitForURL('/');
  await page.goto(`/perfil/${fixtures.owner_id}`);
  await page.getByRole('button', { name: 'Mais opções de Olívia Dono' }).click();
  await page.getByRole('menuitem', { name: 'Denunciar' }).click();
  const report = page.getByRole('dialog', { name: 'Denunciar Olívia Dono' });
  await report.getByLabel('Bio').check();
  await report.getByLabel(/Detalhes/).fill('Ofende quem visita.');
  await report.getByRole('button', { name: 'Enviar denúncia' }).click();
  await expect(page.getByText('Denúncia enviada. A moderação vai analisar.')).toBeVisible();

  page = await browser.newPage();
  await signIn(page, 'admin');
  await page.waitForURL('/');
  const admin = page.getByRole('link', { name: /Administração/ });
  await expect(admin).toContainText('1');
  await admin.click();
  await expect(page).toHaveURL(/\/admin\/denuncias$/);
  const card = page.getByRole('article').filter({ hasText: 'Bio com ofensa' });
  await expect(card).toContainText('Ofende quem visita.');
  await card.getByRole('button', { name: 'Apagar bio' }).click();
  const decision = page.getByRole('dialog', { name: 'Apagar a bio?' });
  await decision.getByLabel('Motivo').fill('Bio ofensiva');
  await decision.getByRole('button', { name: 'Apagar bio' }).click();
  await expect(page.getByText('Nenhuma denúncia aberta. Tudo em dia!')).toBeVisible();
  await expect(admin).not.toContainText('1');

  await page.getByRole('tab', { name: 'Resolvidas' }).click();
  await expect(page.getByRole('article').filter({ hasText: 'Bio com ofensa' })).toContainText(
    'Resolvida',
  );
  await page.goto(`/perfil/${fixtures.owner_id}`);
  await expect(page.getByText('Bio com ofensa')).toHaveCount(0);
});
