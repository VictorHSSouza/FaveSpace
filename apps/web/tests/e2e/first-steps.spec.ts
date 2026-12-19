import { expect, test } from '@playwright/test';
import { seedBrowser } from './setup';

test('primeiros passos: o cartão leva ao passo, marca o feito, esconde e volta pelas configurações', async ({
  page,
}) => {
  seedBrowser();
  await page.goto('/entrar');
  await page
    .getByLabel('E-mail ou nome de usuário', { exact: true })
    .fill('member@integration.example.test');
  await page.getByLabel('Senha', { exact: true }).fill('integration-password123');
  await page.getByRole('button', { name: 'Entrar', exact: true }).click();
  await expect(page).toHaveURL((url) => url.pathname === '/', { timeout: 20000 });

  const card = page.getByRole('region', { name: 'Conheça o FaveSpace' });
  await expect(card).toBeVisible();
  const bioStep = card.getByRole('button', { name: 'Fazer agora: Escreva sua bio' });
  await expect(bioStep).toBeVisible();

  // "Fazer agora" mostra o passo a passo; o botão leva ao editor do perfil já aberto.
  await bioStep.click();
  const howTo = page.getByRole('dialog', { name: 'Escreva sua bio' });
  await expect(howTo.getByRole('listitem')).toHaveCount(3);
  await howTo.getByRole('button', { name: 'Agora não' }).click();
  await expect(howTo).toBeHidden();
  await bioStep.click();
  await howTo.getByRole('link', { name: 'Editar perfil' }).click();
  await expect(page).toHaveURL((url) => url.pathname === '/perfil' && !url.search);
  const editor = page.getByRole('dialog');
  await editor.getByLabel('Bio').fill('Fã de animes de esporte.');
  await editor.getByRole('button', { name: 'Salvar' }).click();
  await expect(page.getByText('Perfil atualizado.')).toBeVisible();
  // No perfil, a trilha aparece separada das metas maiores.
  await page.getByRole('button', { name: 'Ver todas' }).first().click();
  await expect(page.getByRole('heading', { name: 'Primeiros passos', level: 3 })).toBeVisible();
  await expect(page.getByRole('heading', { name: 'Metas', level: 3 })).toBeVisible();

  await page.goto('/');
  await expect(card.getByText('Feito: Escreva sua bio')).toBeAttached();
  await expect(bioStep).toHaveCount(0);

  await card.getByRole('button', { name: 'Esconder' }).click();
  await expect(card).toHaveCount(0);
  await page.reload();
  await expect(page.getByRole('heading', { level: 1 })).toBeVisible();
  await expect(card).toHaveCount(0);

  // Nas configurações, em Atividade, o cartão volta para a tela inicial.
  await page.goto('/configuracoes/atividade');
  const settings = page.getByRole('region', { name: 'Primeiros passos' });
  await expect(settings).toContainText('1 de 8 passos feitos');
  await settings.getByRole('button', { name: 'Mostrar na tela inicial' }).click();
  await expect(settings.getByRole('button', { name: 'Esconder da tela inicial' })).toBeVisible();
  await page.goto('/');
  await expect(card).toBeVisible();
});
