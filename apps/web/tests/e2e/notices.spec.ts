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

test('coleção seguida avisa do anime novo; conquista fica guardada nos avisos', async ({
  browser,
}) => {
  const fixtures = seedBrowser();
  const owner = await (await browser.newContext()).newPage();
  await signIn(owner, 'owner');
  // A primeira conquista aparece na hora e fica guardada já lida.
  await expect(owner.getByText(/desbloque/).first()).toBeVisible();
  await owner.goto('/notificacoes');
  const unlocked = owner
    .getByRole('main')
    .getByRole('listitem')
    .filter({ hasText: /desbloque/ });
  await expect(unlocked).toHaveCount(1);
  await unlocked.getByRole('link').click();
  await expect(owner).toHaveURL(/perfil#conquistas$/);

  await owner.goto('/colecoes');
  await owner
    .getByRole('button', { name: /(Nova|Criar) coleção/ })
    .first()
    .click();
  const dialog = owner.getByRole('dialog');
  await dialog.getByRole('textbox').first().fill('Para chorar');
  await dialog.getByRole('button', { name: /^(Criar|Salvar)/ }).click();
  await expect(owner).toHaveURL(/colecoes\/\d+$/);
  const path = new URL(owner.url()).pathname;

  const member = await (await browser.newContext()).newPage();
  await signIn(member, 'member');
  await member.goto(path);
  await member.getByRole('button', { name: 'Seguir coleção' }).click();
  await expect(member.getByText('Você será avisado quando esta coleção')).toBeVisible();

  await owner.goto(`/anime/${fixtures.franchise_id}`);
  // O anime já está na biblioteca: a página troca para a da entrada, e o menu certo é o dela.
  await expect(owner).toHaveURL(/\/biblioteca\/\d+$/);
  await owner.getByRole('button', { name: /^Mais opções de/ }).click();
  await owner.getByRole('menuitem', { name: 'Adicionar a uma coleção' }).click();
  await owner.getByRole('dialog').getByRole('button', { name: 'Adicionar', exact: true }).click();
  await expect(owner.getByText('Integration anime entrou em “Para chorar”.')).toBeVisible();

  await member.goto('/notificacoes');
  const notice = member.getByRole('main').getByRole('listitem').filter({ hasText: 'à coleção' });
  await expect(notice).toContainText('adicionou Integration anime à coleção Para chorar');
  await notice.getByRole('link').first().click();
  await expect(member).toHaveURL((url) => url.pathname === path);

  await member.goto('/configuracoes/notificacoes');
  await expect(member.getByLabel(/^Coleções que você segue/)).toBeChecked();
  await expect(member.getByLabel(/^Conquistas/)).toBeChecked();
});

test('desafio recusado: o motivo escolhido chega a quem sugeriu', async ({ browser }) => {
  seedBrowser();
  const member = await (await browser.newContext()).newPage();
  await signIn(member, 'member');
  await member.goto('/desafios');
  await member.getByRole('button', { name: 'Sugerir desafio' }).click();
  await member.getByRole('dialog').getByLabel('Título').fill('Pior final');
  await member.getByRole('button', { name: 'Enviar sugestão' }).click();
  await expect(member.getByRole('dialog')).toHaveCount(0);

  const admin = await (await browser.newContext()).newPage();
  await signIn(admin, 'admin');
  await admin.goto('/admin/desafios');
  await admin
    .getByRole('listitem')
    .filter({ hasText: 'Pior final' })
    .getByRole('button', { name: 'Recusar…' })
    .click();
  const dialog = admin.getByRole('dialog').filter({ hasText: 'Pior final' });
  // O primeiro motivo já vem escolhido.
  await expect(dialog.getByRole('combobox')).toHaveValue('Já existe um desafio parecido.');
  await dialog.getByLabel('Detalhe (opcional)').fill('Veja o Melhor final.');
  await dialog.getByRole('button', { name: 'Recusar' }).click();
  await expect(admin.getByText('Sugestão recusada.')).toBeVisible();
  await admin.getByRole('tab', { name: 'Recusados' }).click();
  await expect(
    admin.getByText('Já existe um desafio parecido. Veja o Melhor final.'),
  ).toBeVisible();

  await member.goto('/notificacoes');
  await expect(
    member
      .getByRole('main')
      .getByText(
        'Sua sugestão de desafio Pior final não entrou desta vez. Motivo: Já existe um desafio parecido. Veja o Melhor final.',
      ),
  ).toBeVisible();
});

test('desafio: quem sugeriu sabe da aprovação e os outros, do desafio novo', async ({
  browser,
}) => {
  seedBrowser();
  const member = await (await browser.newContext()).newPage();
  await signIn(member, 'member');
  await member.goto('/desafios');
  await member.getByRole('button', { name: 'Sugerir desafio' }).click();
  await member.getByRole('dialog').getByLabel('Título').fill('Melhor mentor');
  await member.getByRole('button', { name: 'Enviar sugestão' }).click();
  await expect(member.getByRole('dialog')).toHaveCount(0);

  const admin = await (await browser.newContext()).newPage();
  await signIn(admin, 'admin');
  await admin.goto('/admin/desafios');
  await admin
    .getByRole('listitem')
    .filter({ hasText: 'Melhor mentor' })
    .getByRole('button', { name: 'Aprovar' })
    .click();
  await expect(admin.getByText('Desafio aberto para votos.')).toBeVisible();

  await member.goto('/notificacoes');
  const approved = member
    .getByRole('main')
    .getByRole('listitem')
    .filter({ hasText: 'Sua sugestão de desafio foi aprovada: Melhor mentor' });
  await expect(approved).toHaveCount(1);
  await approved.getByRole('link').click();
  await expect(member).toHaveURL(/\/desafios\/melhor-mentor$/);

  // O agendador anuncia, uma vez por dia, os desafios que abriram.
  artisan('challenges:notify', '--announce');
  const owner = await (await browser.newContext()).newPage();
  await signIn(owner, 'owner');
  await owner.goto('/notificacoes');
  await expect(
    owner
      .getByRole('main')
      .getByRole('listitem')
      .filter({ hasText: 'Desafio novo: Melhor mentor' }),
  ).toHaveCount(1);
  await member.goto('/notificacoes');
  await expect(member.getByRole('main').getByText('Desafio novo')).toHaveCount(0);

  await owner.goto('/configuracoes/notificacoes');
  await expect(owner.getByLabel(/^Desafios/)).toBeChecked();
  await expect(owner.getByLabel(/^Resumo da semana/)).not.toBeChecked();

  // A aba Atividade abre a semana passada; as setas andam entre as semanas.
  await owner.goto('/configuracoes/atividade');
  await expect(owner.getByRole('heading', { name: 'Retrospectivas' })).toBeVisible();
  await owner.getByRole('link', { name: 'Ver a semana passada' }).click();
  await expect(owner).toHaveURL(/\/retrospectiva\/semana\/\d{4}-\d{2}-\d{2}$/);
  const lastWeek = owner.url();
  await expect(owner.getByRole('heading', { name: 'Resumo da semana' })).toBeVisible();
  await expect(owner.getByText('Nada para contar de')).toBeVisible();
  await owner.getByRole('link', { name: 'Semana anterior' }).click();
  await expect(owner).not.toHaveURL(lastWeek);
  await owner.getByRole('link', { name: 'Semana seguinte' }).click();
  await expect(owner).toHaveURL(lastWeek);
  await owner.getByRole('link', { name: 'Semana seguinte' }).click();
  await expect(owner.getByRole('link', { name: 'Semana seguinte' })).toHaveCount(0);
});
