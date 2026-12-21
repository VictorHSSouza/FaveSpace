import { expect, test } from '@playwright/test';
import { seedBrowser } from './setup';

test('apelidos: a equipe acrescenta e tira, e a busca e a página do personagem mostram', async ({
  page,
}) => {
  const fixtures = seedBrowser();
  await page.goto('/entrar');
  await page
    .getByLabel('E-mail ou nome de usuário', { exact: true })
    .fill('admin@integration.example.test');
  await page.getByLabel('Senha', { exact: true }).fill('integration-password123');
  await page.getByRole('button', { name: 'Entrar', exact: true }).click();
  await expect(page).toHaveURL((url) => url.pathname === '/', { timeout: 20000 });

  // Da página do personagem, o link leva à aba com ele já escolhido.
  await page.goto(`/personagens/${fixtures.character_id}`);
  await page.getByRole('link', { name: 'Adicionar apelidos' }).click();
  await expect(page).toHaveURL(new RegExp(`/admin/apelidos\\?personagem=${fixtures.character_id}`));
  await expect(page.getByText('Integration character ainda não tem apelidos.')).toBeVisible();

  for (const nickname of ['Deku', 'Kacchan']) {
    await page.getByRole('button', { name: 'Novo apelido' }).click();
    const dialog = page.getByRole('dialog', { name: 'Novo apelido' });
    await dialog.getByLabel('Apelido').fill(nickname);
    await dialog.getByRole('button', { name: 'Salvar' }).click();
    await expect(dialog).toBeHidden();
  }
  await page.getByRole('button', { name: 'Novo apelido' }).click();
  const dialog = page.getByRole('dialog', { name: 'Novo apelido' });
  await dialog.getByLabel('Apelido').fill('deku');
  await dialog.getByRole('button', { name: 'Salvar' }).click();
  await expect(dialog.getByText('Esse apelido já existe.')).toBeVisible();
  await dialog.getByRole('button', { name: 'Cancelar' }).click();

  // Um da equipe sai de vez.
  await page.getByRole('button', { name: 'Tirar Kacchan' }).click();
  await expect(page.getByText('"Kacchan" removido.')).toBeVisible();
  await expect(page.getByRole('listitem').filter({ hasText: 'Kacchan' })).toHaveCount(0);

  await page.goto(`/personagens/${fixtures.character_id}`);
  await expect(page.getByText('Também conhecido como')).toBeVisible();
  await expect(page.getByText('Deku', { exact: true })).toBeVisible();
  await expect(page.getByRole('link', { name: 'Editar apelidos' })).toBeVisible();

  await page.goto('/explorar?q=deku&aba=personagens');
  await expect(page.getByText('conhecido como Deku')).toBeVisible();
});
