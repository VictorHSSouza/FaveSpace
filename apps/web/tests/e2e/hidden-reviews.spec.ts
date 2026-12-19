import { expect, test } from '@playwright/test';
import { seedBrowser } from './setup';

test('esconde as resenhas de um anime em todo o site e volta atrás', async ({ page }) => {
  const fixtures = seedBrowser();
  const text = page.getByText('Initial opinion');
  const notice = page.getByRole('button', { name: 'Ler esta resenha' });
  const entry = `/perfil/${fixtures.owner_id}/biblioteca/${fixtures.list_id}`;

  await page.goto('/entrar');
  await page
    .getByLabel('E-mail ou nome de usuário', { exact: true })
    .fill('member@integration.example.test');
  await page.getByLabel('Senha', { exact: true }).fill('integration-password123');
  await page.getByRole('button', { name: 'Entrar', exact: true }).click();
  await expect(page.getByRole('button', { name: 'Sair' }).first()).toBeAttached();

  await page.goto(`${entry}?aba=review`);
  await page.getByRole('tab', { name: /Resenha/ }).click();
  await expect(text).toBeVisible();

  // Pelo menu da própria resenha, sem sair da tela.
  await page.getByRole('button', { name: 'Mais opções da resenha' }).click();
  await page.getByRole('menuitem', { name: 'Esconder resenhas' }).click();
  await expect(notice).toBeVisible();
  await expect(text).toHaveCount(0);
  // Os comentários só abrem junto com a resenha.
  await expect(page.getByRole('button', { name: /^\d+ comentários/ })).toBeDisabled();

  // Um clique abre só aqui; ao voltar, o aviso está de novo no lugar.
  await notice.click();
  await expect(text).toBeVisible();
  await expect(page.getByRole('button', { name: /^\d+ comentários/ })).toBeEnabled();
  await page.reload();
  await page.getByRole('tab', { name: /Resenha/ }).click();
  await expect(notice).toBeVisible();

  // No feed, o cartão encolhe, e "Ler" devolve a publicação inteira.
  await page.goto('/feed');
  const card = page.getByRole('article').filter({ hasText: 'Resenha escondida' });
  await expect(card).toBeVisible();
  await expect(text).toHaveCount(0);
  await card.getByRole('button', { name: 'Ler esta resenha' }).click();
  await expect(text).toBeVisible();
  await expect(page.getByRole('button', { name: 'Curtir', exact: false }).first()).toBeVisible();

  // Na tela da resenha, um só clique abre o texto e os comentários.
  await page.goto(`/resenha/anime/1`);
  await expect(notice).toBeVisible();
  await expect(page.getByRole('button', { name: /^\d+ comentários/ })).toBeDisabled();
  await notice.click();
  await expect(text).toBeVisible();
  await expect(page.getByRole('button', { name: /^\d+ comentários/ })).toHaveAttribute(
    'aria-expanded',
    'true',
  );

  // O anime continua na biblioteca da pessoa.
  await page.goto(`/perfil/${fixtures.owner_id}/biblioteca`);
  await expect(page.getByText('Integration anime').first()).toBeVisible();

  // A lista das configurações desfaz.
  await page.goto('/configuracoes/spoilers');
  await page.getByRole('button', { name: 'Mostrar resenhas de Integration anime' }).click();
  await expect(page.getByText('Você não escondeu as resenhas de nenhum anime.')).toBeVisible();
  await page.goto(entry);
  await page.getByRole('tab', { name: /Resenha/ }).click();
  await expect(text).toBeVisible();

  // E o menu da página do anime esconde de novo.
  await page.goto(`/anime/${fixtures.franchise_id}`);
  await page.getByRole('button', { name: /Mais opções de/ }).click();
  await page.getByRole('menuitem', { name: 'Esconder resenhas' }).click();
  await expect(page.getByText(/ficam escondidas para você/)).toBeVisible();
});
