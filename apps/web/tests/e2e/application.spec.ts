import { expect, test, type Locator, type Page } from '@playwright/test';
import { seedBrowser } from './setup';

/** "Avaliar" enquanto não há nota nem resenha; depois, "Editar avaliação". */
const rateButton = (page: Page) =>
  page.getByRole('button', { name: /^(Avaliar|Editar avaliação)$/ });

test('sessão Sanctum e edição persistida na biblioteca', async ({ page, context }) => {
  const fixtures = seedBrowser();
  await page.goto('/entrar');
  await page
    .getByLabel('E-mail ou nome de usuário', { exact: true })
    .fill('owner@integration.example.test');
  await page.getByLabel('Senha', { exact: true }).fill('integration-password123');
  const login = page.waitForRequest((request) => request.url().endsWith('/api/v1/login'));
  await page.getByRole('button', { name: 'Entrar', exact: true }).click();
  expect((await login).headers()['x-xsrf-token']).toBeTruthy();
  // O primeiro login acorda o servidor PHP recém-iniciado (hash da senha, caches): pode passar de 5 s.
  await expect(page).toHaveURL((url) => url.pathname === '/', { timeout: 20000 });
  expect((await context.cookies()).some((cookie) => cookie.name === 'XSRF-TOKEN')).toBe(true);
  await page.reload();
  await expect(page).toHaveURL((url) => url.pathname === '/');

  const entryPath = `/biblioteca/${fixtures.list_id}`;
  await page.goto(entryPath);
  await rateButton(page).click();
  const score = page.locator('#entry-score');
  await score.press('Home');
  await score.press('ArrowRight');
  await page.getByRole('button', { name: 'Salvar', exact: true }).click();
  await expect(page.getByRole('dialog')).not.toBeVisible();
  await page.reload();
  await rateButton(page).click();
  await expect(score).toHaveValue('0.1');
  await page.keyboard.press('Escape');

  // As estatísticas refletem a nota salva: 0,1 cai na faixa da nota 1.
  await page.goto('/perfil/estatisticas');
  await expect(page.getByRole('heading', { name: 'Estatísticas' })).toBeVisible();
  const average = page.locator('dl > div', { hasText: 'nota média' });
  await expect(average.locator('dd')).toHaveText('0,1');
  await expect(page.getByRole('img', { name: /Animes por nota: 1: 1,/ })).toBeVisible();

  // Ordem assistida: concluir com uma data antiga e ordenar pela conclusão.
  await page.goto(entryPath);
  await rateButton(page).click();
  await page.locator('#entry-status').selectOption({ label: 'Completo' });
  await page.locator('#entry-completed').fill('2024-03-01');
  const review = page.locator('#entry-review');
  if (!(await review.inputValue()).trim()) await review.fill('Terminei e gostei.');
  await page.getByRole('button', { name: 'Salvar', exact: true }).click();
  await expect(page.getByRole('dialog')).not.toBeVisible();

  await page.goto('/biblioteca?sort=completed_at');
  await expect(page.getByText('Terminou em 01/03/2024')).toBeVisible();
  await expect(page.getByRole('combobox', { name: 'Ordem mais antigos primeiro' })).toHaveValue(
    'asc',
  );

  // A hora é opcional: "Hoje" traz o momento atual, trocar o dia a apaga, e uma informada fica.
  await page.goto(entryPath);
  await rateButton(page).click();
  const day = page.locator('#entry-completed');
  const time = page.locator('#entry-completed-time');
  await expect(time).toHaveValue('');
  await page.getByRole('button', { name: 'Terminei hoje, agora' }).click();
  await expect(time).toHaveValue(/^\d{2}:\d{2}$/);
  await expect(day).not.toHaveValue('2024-03-01');
  await day.fill('2024-03-01');
  await day.dispatchEvent('change');
  await expect(time).toHaveValue('');
  await time.fill('23:40');
  await page.getByRole('button', { name: 'Salvar', exact: true }).click();
  await expect(page.getByRole('dialog')).not.toBeVisible();
  await page.goto('/biblioteca?sort=completed_at');
  await expect(page.getByText('Terminou em 01/03/2024 às 23:40')).toBeVisible();

  // Spoiler: a marcação fica salva e o autor continua vendo a própria resenha sem aviso.
  await page.goto(entryPath);
  await rateButton(page).click();
  await page.locator('#entry-spoiler').check();
  await page.getByRole('button', { name: 'Salvar', exact: true }).click();
  await expect(page.getByRole('dialog')).not.toBeVisible();
  await page.reload();
  await expect(page.getByRole('button', { name: 'Mostrar o texto com spoiler' })).toHaveCount(0);
  await rateButton(page).click();
  await expect(page.locator('#entry-spoiler')).toBeChecked();
  await page.keyboard.press('Escape');

  // A preferência de leitura fica na conta.
  await page.goto('/configuracoes/spoilers');
  const spoilers = page.getByRole('switch', { name: /Mostrar spoilers sem aviso/ });
  await spoilers.check();
  await expect(page.getByText('Spoilers aparecem sem aviso.')).toBeVisible();
  await page.reload();
  await expect(spoilers).toBeChecked();
});

test('temporadas e extras: avaliar um filme e ler na biblioteca de outra pessoa', async ({
  page,
}) => {
  const fixtures = seedBrowser();
  const login = async (email: string) => {
    await page.goto('/entrar');
    await page.getByLabel('E-mail ou nome de usuário', { exact: true }).fill(email);
    await page.getByLabel('Senha', { exact: true }).fill('integration-password123');
    await page.getByRole('button', { name: 'Entrar', exact: true }).click();
    await expect(page).toHaveURL((url) => url.pathname === '/', { timeout: 20000 });
  };
  await login('owner@integration.example.test');

  await page.goto(`/biblioteca/${fixtures.list_id}`);
  await expect(page.getByText('1 temporada · 1 filme')).toBeVisible();
  await page.getByRole('tab', { name: 'Temporadas e extras' }).click();
  await expect(page.getByRole('heading', { name: /Temporadas/ })).toBeVisible();
  await expect(page.getByRole('heading', { name: /Filmes/ })).toBeVisible();

  await page.getByRole('button', { name: 'Avaliar Integration movie' }).click();
  await page.locator('#season-status').selectOption({ label: 'Completo' });
  const score = page.locator('#season-score');
  await score.press('End');
  await page.locator('#season-review').fill('O filme fecha a história.');
  await page.getByRole('button', { name: 'Salvar', exact: true }).click();
  await expect(page.getByRole('dialog')).not.toBeVisible();

  const movie = page.getByRole('listitem').filter({ hasText: 'Integration movie' });
  await expect(movie.getByText('★ 10,0')).toBeVisible();
  await expect(movie.getByText('Com resenha')).toBeVisible();
  // O card abre a página da temporada, com a resenha.
  await movie.getByRole('link', { name: 'Ver detalhes de Integration movie' }).click();
  await expect(page).toHaveURL(/\/biblioteca\/\d+\/temporada\/\d+$/);
  await expect(page.getByRole('heading', { name: 'Minha resenha' })).toBeVisible();
  await expect(page.getByText('O filme fecha a história.')).toBeVisible();

  // Na biblioteca de outra pessoa, a aba é só leitura.
  await page.getByRole('button', { name: 'Sair' }).click();
  await page.getByRole('dialog').getByRole('button', { name: 'Sair' }).click();
  // Sem esperar, a próxima navegação cancela a saída e a conta anterior continua conectada.
  await expect(page).toHaveURL(/\/entrar/);
  await login('member@integration.example.test');
  await page.goto(`/perfil/${fixtures.owner_id}/biblioteca/${fixtures.list_id}`);
  await page.getByRole('tab', { name: 'Temporadas e extras' }).click();
  await expect(page.getByRole('button', { name: /^Avaliar/ })).toHaveCount(0);
  const shared = page.getByRole('listitem').filter({ hasText: 'Integration movie' });
  await shared.getByRole('link', { name: 'Ver detalhes de Integration movie' }).click();
  await expect(page).toHaveURL(
    new RegExp(`/perfil/${fixtures.owner_id}/biblioteca/${fixtures.list_id}/temporada/\\d+$`),
  );
  await expect(page.getByRole('heading', { name: /^Resenha de / })).toBeVisible();
  await expect(page.getByText('O filme fecha a história.')).toBeVisible();
  await expect(page.getByRole('button', { name: 'Avaliar' })).toHaveCount(0);

  // Na tier list de outra pessoa, dá para copiar os tiers dela para os meus modelos.
  await page.goto(`/perfil/${fixtures.owner_id}/tiers`);
  await page.getByRole('button', { name: 'Copiar modelo' }).click();
  await page.getByLabel('Salvar nos meus modelos como').fill('Modelo copiado');
  await page.getByRole('button', { name: 'Salvar', exact: true }).click();
  await page.getByRole('button', { name: 'Ver minha tier list' }).click();
  await page.getByRole('button', { name: 'Modelos', exact: true }).click();
  await expect(page.getByRole('button', { name: 'Usar o modelo Modelo copiado' })).toBeVisible();
});

test('página do anime: explorar, ver as temporadas e extras e adicionar', async ({ page }) => {
  const fixtures = seedBrowser();
  await page.goto('/entrar');
  await page
    .getByLabel('E-mail ou nome de usuário', { exact: true })
    .fill('member@integration.example.test');
  await page.getByLabel('Senha', { exact: true }).fill('integration-password123');
  await page.getByRole('button', { name: 'Entrar', exact: true }).click();
  await expect(page).toHaveURL((url) => url.pathname === '/', { timeout: 20000 });

  // Quem não tem a franquia busca no Explorar e abre a página do catálogo.
  await page.goto('/explorar?aba=animes&q=Integration%20anime');
  await page.getByRole('link', { name: 'Integration anime', exact: true }).first().click();
  await expect(page).toHaveURL(`/anime/${fixtures.franchise_id}`);
  await expect(page.getByText('1 temporada · 1 filme')).toBeVisible();
  // A continuação, numa franquia própria, aparece como relacionada.
  await expect(
    page
      .getByRole('region', { name: 'Franquias relacionadas' })
      .getByRole('link', { name: /Continuação\s*Integration sequel/ }),
  ).toBeVisible();
  await page.getByRole('tab', { name: 'Temporadas e extras' }).click();
  await expect(page.getByRole('heading', { name: /Temporadas/ })).toBeVisible();
  await expect(page.getByRole('heading', { name: /Filmes/ })).toBeVisible();
  await expect(page.getByRole('listitem').filter({ hasText: 'Integration movie' })).toBeVisible();
  await expect(page.getByRole('button', { name: /^Avaliar/ })).toHaveCount(0);

  // Adicionar leva para a entrada nova; voltar ao catálogo redireciona para ela.
  await page.getByRole('button', { name: 'Adicionar à biblioteca' }).click();
  await expect(page).toHaveURL(/\/biblioteca\/\d+$/);
  const entryPath = new URL(page.url()).pathname;
  await page.goto(`/anime/${fixtures.franchise_id}`);
  await expect(page).toHaveURL(entryPath);
  await page.getByRole('tab', { name: 'Temporadas e extras' }).click();
  await expect(page.getByRole('button', { name: 'Avaliar Integration movie' })).toBeVisible();

  // Da entrada, a relacionada leva à página da continuação, que aponta de volta como anterior.
  await page.getByRole('tab', { name: 'Visão geral' }).click();
  await page
    .getByRole('region', { name: 'Franquias relacionadas' })
    .getByRole('link', { name: /Integration sequel/ })
    .click();
  await expect(page).toHaveURL(`/anime/${fixtures.related_franchise_id}`);
  await expect(
    page
      .getByRole('region', { name: 'Franquias relacionadas' })
      .getByRole('link', { name: /Anterior\s*Integration anime/ }),
  ).toBeVisible();
});

test('sinopses: importar um lote revisado e ver a sinopse em português', async ({ page }) => {
  const fixtures = seedBrowser();
  await page.goto('/entrar');
  await page
    .getByLabel('E-mail ou nome de usuário', { exact: true })
    .fill('admin@integration.example.test');
  await page.getByLabel('Senha', { exact: true }).fill('integration-password123');
  await page.getByRole('button', { name: 'Entrar', exact: true }).click();
  await expect(page).toHaveURL((url) => url.pathname === '/', { timeout: 20000 });

  await page.goto('/admin/descricoes');
  await page.getByRole('button', { name: 'Importar em lote' }).click();
  const dialog = page.getByRole('dialog', { name: 'Importar sinopses em lote' });
  const batch = {
    items: [
      {
        type: 'anime',
        mal_id: fixtures.anime_mal_id,
        language: 'pt-BR',
        text: 'Uma sinopse revisada para o teste.',
        source_credit: 'Crunchyroll',
      },
      { type: 'anime', mal_id: 1, language: 'pt-BR', text: 'Fora do catálogo.' },
    ],
  };
  await dialog.getByLabel('JSON do lote').fill(JSON.stringify(batch));
  await dialog.getByRole('button', { name: 'Ver prévia' }).click();

  // A prévia separa o que entra do que não existe neste ambiente, sem gravar nada.
  await expect(dialog.getByRole('heading', { name: 'Prévia' })).toBeVisible();
  await expect(
    dialog.getByRole('region', { name: 'Novas' }).getByText('Integration anime'),
  ).toBeVisible();
  await expect(
    dialog.getByRole('region', { name: 'Não encontradas no catálogo' }).getByText('MAL 1').first(),
  ).toBeVisible();
  await dialog.getByRole('button', { name: 'Importar 1 item' }).click();
  await expect(dialog.getByRole('heading', { name: 'Importação concluída' })).toBeVisible();
  await dialog.getByRole('button', { name: 'Fechar' }).click();

  await page.goto(`/anime/${fixtures.franchise_id}`);
  await expect(page.getByText('Uma sinopse revisada para o teste.')).toBeVisible();
  await expect(page.getByText('Texto do FaveSpace · Fonte original: Crunchyroll')).toBeVisible();

  // Uma de cada vez: escolher a temporada, ver o texto de hoje e gravar o revisado.
  await page.goto('/admin/descricoes');
  await page.getByPlaceholder('Buscar anime pelo nome…').fill('Integration');
  await page
    .getByRole('button', { name: /Integration anime/ })
    .first()
    .click();
  const season = page.getByRole('listitem').filter({ hasText: /Integration anime.*em português/ });
  await season.getByRole('button', { name: 'Editar' }).click();
  const editor = page.getByRole('dialog', { name: 'Editar sinopse' });
  const text = editor.getByLabel('Texto em português');
  await expect(text).toHaveValue('Uma sinopse revisada para o teste.');
  await text.fill('Outra sinopse, escrita uma de cada vez.');
  await editor.getByRole('button', { name: 'Salvar' }).click();
  await expect(editor).toBeHidden();
  await expect(page.getByText('Sinopse atualizada.')).toBeVisible();
  await page.goto(`/anime/${fixtures.franchise_id}`);
  await expect(page.getByText('Outra sinopse, escrita uma de cada vez.')).toBeVisible();
});

test('tier list: editar um tier e arrastar um item', async ({ page }) => {
  seedBrowser();
  await page.goto('/entrar');
  await page
    .getByLabel('E-mail ou nome de usuário', { exact: true })
    .fill('owner@integration.example.test');
  await page.getByLabel('Senha', { exact: true }).fill('integration-password123');
  await page.getByRole('button', { name: 'Entrar', exact: true }).click();
  await expect(page).toHaveURL((url) => url.pathname === '/', { timeout: 20000 });

  // Uma conta comum não bate em rotas de administração (o console ficava com um 403).
  const refused: string[] = [];
  page.on('response', (response) => {
    if (response.status() === 403) refused.push(response.url());
  });
  await page.goto('/tiers');
  const openTemplates = () => page.getByRole('button', { name: 'Modelos', exact: true }).click();
  const useTemplate = async (name: string) => {
    await page.getByRole('button', { name: `Usar o modelo ${name}` }).click();
    await page.getByRole('button', { name: 'Trocar', exact: true }).click();
  };
  await openTemplates();
  await useTemplate('3 tiers');
  await page.getByRole('button', { name: 'Editar Amei' }).click();
  await page.getByLabel('Nome', { exact: true }).fill('Obra-prima');
  await page.getByLabel('Nota a partir de').fill('8,5');
  await page.getByRole('button', { name: 'Rosa', exact: true }).click();
  await page.getByRole('button', { name: 'Salvar', exact: true }).click();
  await expect(page.getByText('nota ≥ 8,5')).toBeVisible();

  // Salva os tiers como modelo, troca por outro e volta ao salvo.
  await openTemplates();
  await page.getByLabel('Salvar os tiers atuais como modelo').fill('Meu modelo');
  await page.getByRole('button', { name: 'Salvar', exact: true }).click();
  await expect(page.getByRole('button', { name: 'Apagar o modelo Meu modelo' })).toBeVisible();
  await useTemplate('5 tiers');
  await expect(page.getByText('nota ≥ 7,5')).toBeVisible();
  await openTemplates();
  await useTemplate('Meu modelo');
  await expect(page.getByText('nota ≥ 8,5')).toBeVisible();

  // Numa tela baixa, o item vai até o primeiro tier sem soltar: pela roda do mouse e pela borda.
  await page.setViewportSize({ width: 1280, height: 420 });
  const top = page.getByRole('list', { name: 'Itens em Obra-prima' });
  const others = page.getByRole('tabpanel').locator('[data-item]');
  const id = await others.first().getAttribute('data-item');
  const dropped = top.locator(`[data-item="${id}"]`);
  const scrolled = () => page.evaluate(() => window.scrollY);
  const lift = async (item: Locator) => {
    await item.evaluate((node) => node.scrollIntoView({ block: 'center', behavior: 'instant' }));
    const box = (await item.boundingBox())!;
    await page.mouse.move(box.x + box.width / 2, box.y + box.height / 2);
    await page.mouse.down();
    await page.mouse.move(box.x + box.width / 2 + 20, box.y + box.height / 2);
    return scrolled();
  };
  const dropOn = async (list: Locator) => {
    const box = (await list.boundingBox())!;
    const saved = page.waitForResponse((response) => response.url().endsWith('/position'));
    await page.mouse.move(box.x + box.width - 20, box.y + box.height / 2);
    await page.mouse.up();
    expect((await saved).ok()).toBe(true);
  };

  const before = await lift(others.first());
  expect(before).toBeGreaterThan(0);
  await page.mouse.wheel(0, -200);
  await expect.poll(scrolled).toBeLessThan(before);
  await page.mouse.move(700, 4); // Parado na borda de cima: a página sobe sozinha.
  await expect.poll(scrolled).toBe(0);
  await page.mouse.move(700, 210); // Fora da borda, senão a página voltaria a subir.
  await page.mouse.wheel(0, (await top.boundingBox())!.y - 180);
  await expect.poll(async () => (await top.boundingBox())!.y).toBeLessThan(250);
  await dropOn(top);
  await page.reload();
  await expect(dropped).toBeVisible();

  // Esc desiste do arraste, e um clique simples continua abrindo o item.
  await lift(dropped);
  await page.keyboard.press('Escape');
  await page.mouse.up();
  await expect(page).toHaveURL((url) => url.pathname === '/tiers');
  await dropped.getByRole('link').click();
  await expect(page).not.toHaveURL((url) => url.pathname === '/tiers');
  expect(refused).toEqual([]);
});

test('feed: Para você mostra resenhas públicas e Seguindo sugere pessoas', async ({ page }) => {
  seedBrowser();
  await page.goto('/entrar');
  await page
    .getByLabel('E-mail ou nome de usuário', { exact: true })
    .fill('member@integration.example.test');
  await page.getByLabel('Senha', { exact: true }).fill('integration-password123');
  await page.getByRole('button', { name: 'Entrar', exact: true }).click();
  await expect(page).toHaveURL((url) => url.pathname === '/', { timeout: 20000 });

  // Sem seguir ninguém, "Para você" já traz a resenha pública de outra pessoa.
  await page.goto('/feed');
  await expect(page.getByRole('tab', { name: 'Para você' })).toHaveAttribute(
    'aria-selected',
    'true',
  );
  await expect(page.getByText('Initial opinion')).toBeVisible();
  await expect(page.getByText('Da comunidade', { exact: true })).toBeVisible();
  await expect(page.getByText('Você chegou ao fim do feed.')).toBeVisible();

  // O comentário abre a tela da resenha, com a conversa aberta; voltar retorna ao feed.
  await page.getByRole('link', { name: /comentários: abrir a resenha/ }).click();
  await expect(page).toHaveURL(/\/resenha\/anime\/\d+$/);
  await expect(page.getByText('Initial opinion')).toBeVisible();
  await expect(page.getByLabel('Seu comentário')).toBeVisible();

  // Cancelar fecha a caixa; com texto escrito, pergunta antes de descartar.
  await page.getByLabel('Seu comentário').fill('Rascunho');
  await page.getByRole('button', { name: 'Cancelar', exact: true }).click();
  const discard = page.getByRole('dialog', { name: 'Descartar o comentário?' });
  await discard.getByRole('button', { name: 'Descartar' }).click();
  await expect(page.getByLabel('Seu comentário')).toHaveCount(0);
  const toggle = page.getByRole('button', { name: /comentários$/ });
  await expect(toggle).toBeFocused();
  await toggle.click();
  await expect(page.getByLabel('Seu comentário')).toHaveValue('');

  // Marcar alguém: "@" sugere quem pode ler a resenha; o comentário mostra o nome como link.
  const box = page.getByLabel('Seu comentário');
  await box.fill('Concordo, ');
  await box.press('End');
  await box.pressSequentially('@');
  const option = page.getByRole('option').first();
  await expect(option).toBeVisible();
  const name = (await option.locator('span.font-semibold').textContent())!.trim();
  await box.press('Enter');
  await expect(box).toHaveValue(`Concordo, @${name} `);
  await page.getByRole('button', { name: 'Comentar', exact: true }).click();
  await expect(page.getByRole('link', { name: `@${name}`, exact: true })).toBeVisible();
  await page.getByRole('button', { name: '← Voltar' }).click();
  await expect(page).toHaveURL((url) => url.pathname === '/feed');
  await expect(page.getByText('Initial opinion')).toBeVisible();
  // A 1280 px, a coluna ao lado sugere pessoas; com o feed vazio, a sugestão fica só no meio.
  const side = page.getByRole('complementary', { name: 'Para você' });
  await expect(side.getByRole('heading', { name: 'Pessoas para seguir' })).toBeVisible();

  // "Seguindo" fica na URL e, vazio, sugere pessoas para seguir.
  await page.getByRole('tab', { name: 'Seguindo' }).click();
  await expect(page).toHaveURL(/aba=seguindo/);
  await expect(page.getByText(/Nada por aqui ainda/)).toBeVisible();
  await expect(page.getByRole('heading', { name: 'Pessoas para seguir' })).toBeVisible();
  await expect(side.getByRole('heading', { name: 'Pessoas para seguir' })).toHaveCount(0);
  await page.reload();
  await expect(page.getByRole('tab', { name: 'Seguindo' })).toHaveAttribute(
    'aria-selected',
    'true',
  );
});

test('mensagens: solicitação, aceitar, responder e ver o "Visto"', async ({ browser }) => {
  const fixtures = seedBrowser();
  const signIn = async (email: string) => {
    const context = await browser.newContext();
    const page = await context.newPage();
    await page.goto('/entrar');
    await page.getByLabel('E-mail ou nome de usuário', { exact: true }).fill(email);
    await page.getByLabel('Senha', { exact: true }).fill('integration-password123');
    await page.getByRole('button', { name: 'Entrar', exact: true }).click();
    await expect(page).toHaveURL((url) => url.pathname === '/', { timeout: 20000 });
    return page;
  };

  // Quem não é seguido cai em Solicitações e só manda uma mensagem até ser aceito.
  const member = await signIn('member@integration.example.test');
  await member.goto(`/perfil/${fixtures.owner_id}`);
  await member.getByRole('button', { name: 'Mensagem', exact: true }).click();
  await expect(member).toHaveURL(/\/mensagens\/\d+$/);
  await member.getByLabel(/Mensagem para/).fill('Oi! Gostei da sua resenha.');
  await member.getByLabel(/Mensagem para/).press('Enter');
  await expect(member.locator('p', { hasText: 'Oi! Gostei da sua resenha.' })).toBeVisible();
  await expect(member.getByText('Espere a pessoa aceitar a conversa')).toBeVisible();

  const owner = await signIn('owner@integration.example.test');
  await expect(owner.getByRole('link', { name: /Mensagens\s*1/ })).toBeVisible({ timeout: 40000 });
  await owner.goto('/mensagens');
  await expect(owner.getByText('Nenhuma conversa ainda.', { exact: false })).toBeVisible();
  await owner.getByRole('tab', { name: /Solicitações/ }).click();
  await owner.getByRole('link', { name: /Oi! Gostei da sua resenha/ }).click();
  await expect(owner.getByText(/quer conversar com você/)).toBeVisible();
  await owner.getByRole('button', { name: 'Aceitar', exact: true }).click();
  await expect(owner.getByText('Conversa aceita.')).toBeVisible();
  await owner.getByLabel(/Mensagem para/).fill('Obrigada!');
  await owner.getByRole('button', { name: 'Enviar', exact: true }).click();
  await expect(owner.locator('p', { hasText: 'Obrigada!' })).toBeVisible();

  // Do outro lado: a resposta chega sozinha e a mensagem ganha o "Visto".
  await expect(member.locator('p', { hasText: 'Obrigada!' })).toBeVisible({ timeout: 15000 });
  await expect(member.getByText(/· Visto/)).toBeVisible();
  await expect(member.getByLabel(/Mensagem para/)).toBeVisible();

  // Atalho no canto: prévia da não lida, resposta sem sair da página e Esc para fechar.
  await owner.getByLabel(/Mensagem para/).fill('Qual você viu depois?');
  await owner.getByLabel(/Mensagem para/).press('Enter');
  await expect(owner.locator('p', { hasText: 'Qual você viu depois?' })).toBeVisible();
  await expect(owner.getByRole('button', { name: /Qual você viu depois/ })).toHaveCount(0);
  await owner.goto('/feed');
  await member.getByRole('link', { name: 'Feed', exact: true }).click();
  await owner.getByRole('button', { name: /^Mensagens/ }).click();
  const panel = owner.getByRole('dialog', { name: 'Mensagens', exact: true });
  await panel.getByRole('button', { name: /Qual você viu depois/ }).click();
  await panel.getByLabel(/Mensagem para/).fill('Me conta!');
  await panel.getByLabel(/Mensagem para/).press('Enter');
  await expect(panel.locator('p', { hasText: 'Me conta!' })).toBeVisible();
  await expect(owner).toHaveURL(/\/feed$/);
  await owner.keyboard.press('Escape');
  await expect(panel).toBeHidden();
  await expect(member.getByRole('button', { name: /Me conta!/ })).toBeVisible({ timeout: 40000 });
  await member.getByRole('button', { name: /Me conta!/ }).click();
  await member.getByRole('link', { name: 'Abrir em tela inteira' }).click();
  await expect(member).toHaveURL(/\/mensagens$/);
  await expect(member.getByRole('dialog', { name: 'Mensagens', exact: true })).toHaveCount(0);

  // Compartilhar via chat: direto na página do anime e, na própria tier list, dentro da janela.
  // O menu do aparelho não existe no navegador de teste: guarda o link que ele receberia.
  await owner.addInitScript(() => {
    navigator.share = async (data) => {
      document.documentElement.dataset.shared = data?.url;
    };
  });
  await owner.goto(`/anime/${fixtures.franchise_id}`);
  await owner.getByRole('button', { name: /^Mais opções de/ }).click();
  await owner.getByRole('menuitem', { name: 'Compartilhar' }).click();
  // O link é o da página do anime (e não o da minha biblioteca), também no outro aplicativo.
  const link = new URL(`/anime/${fixtures.franchise_id}`, owner.url()).href;
  const sharing = owner.getByRole('dialog');
  await expect(sharing.getByLabel('Link', { exact: true })).toHaveValue(link);
  await sharing.getByRole('button', { name: 'Compartilhar em outro app' }).click();
  expect(await owner.evaluate(() => document.documentElement.dataset.shared)).toBe(link);
  await owner.context().grantPermissions(['clipboard-read', 'clipboard-write']);
  await sharing.getByRole('button', { name: 'Copiar link' }).click();
  expect(await owner.evaluate(() => navigator.clipboard.readText())).toBe(link);
  await sharing.getByRole('button', { name: 'Enviar', exact: true }).click();
  await expect(owner.getByText(/^Enviado para/)).toBeVisible();
  await owner.goto('/tiers');
  await owner.getByRole('button', { name: 'Compartilhar', exact: true }).click();
  await owner.getByRole('button', { name: 'Compartilhar via chat', exact: true }).click();
  await owner.getByRole('dialog').getByRole('button', { name: 'Enviar', exact: true }).click();
  await owner.getByRole('button', { name: 'Abrir conversa' }).click();
  const shared = owner.getByRole('main');
  await expect(shared.locator(`a[href="/anime/${fixtures.franchise_id}"]`)).toBeVisible();
  await expect(shared.getByRole('link', { name: /Tier list de animes/ })).toBeVisible();
});

test('mensagens em tempo real, e pela consulta quando a conexão é bloqueada', async ({
  browser,
}) => {
  const fixtures = seedBrowser();
  const signIn = async (email: string, realtime: boolean) => {
    const context = await browser.newContext();
    const page = await context.newPage();
    if (!realtime) await page.routeWebSocket(/\/app\//, (socket) => socket.close());
    const joined = realtime
      ? page.waitForEvent('websocket').then((socket) =>
          socket.waitForEvent('framereceived', {
            predicate: ({ payload }) => String(payload).includes('subscription_succeeded'),
          }),
        )
      : Promise.resolve();
    await page.goto('/entrar');
    await page.getByLabel('E-mail ou nome de usuário', { exact: true }).fill(email);
    await page.getByLabel('Senha', { exact: true }).fill('integration-password123');
    await page.getByRole('button', { name: 'Entrar', exact: true }).click();
    await expect(page).toHaveURL((url) => url.pathname === '/', { timeout: 20000 });
    await joined;
    return page;
  };
  const write = async (page: Page, text: string) => {
    await page.getByLabel(/Mensagem para/).fill(text);
    await page.getByLabel(/Mensagem para/).press('Enter');
    await expect(page.locator('p', { hasText: text })).toBeVisible();
  };

  const owner = await signIn('owner@integration.example.test', true);
  const member = await signIn('member@integration.example.test', true);
  await member.goto(`/perfil/${fixtures.owner_id}`);
  await member.getByRole('button', { name: 'Mensagem', exact: true }).click();
  await write(member, 'Primeira');

  // Com a conexão de pé, a consulta é de 30 em 30 segundos: em 5, só o aviso explica a chegada.
  const soon = { timeout: 5000 };
  await expect(owner.getByRole('link', { name: /Mensagens\s*1/ })).toBeVisible(soon);
  await owner.goto('/mensagens?pasta=solicitacoes');
  await owner.getByRole('link', { name: /Primeira/ }).click();
  await owner.getByRole('button', { name: 'Aceitar', exact: true }).click();
  await expect(member.getByText('Espere a pessoa aceitar a conversa')).toHaveCount(0, soon);
  // O tempo do primeiro carregamento passou: daqui em diante nenhuma consulta coincide por acaso.
  await member.waitForTimeout(6000);
  await write(owner, 'Chegou na hora?');
  await expect(member.locator('p', { hasText: 'Chegou na hora?' })).toBeVisible(soon);
  await write(member, 'Chegou!');
  await expect(owner.locator('p', { hasText: 'Chegou!' })).toBeVisible(soon);
  await expect(member.getByText(/· Visto/)).toBeVisible(soon);

  // Apagar também aparece do outro lado sem recarregar.
  const bubble = member.locator('.group', { hasText: 'Chegou!' }).last();
  await bubble.hover();
  await bubble.getByRole('button', { name: /Apagar/ }).click();
  await member.getByRole('button', { name: 'Apagar', exact: true }).last().click();
  await expect(owner.locator('p', { hasText: 'Chegou!' })).toHaveCount(0, soon);
  await expect(owner.getByText('Mensagem apagada').first()).toBeVisible();

  // Sem WebSocket, a conversa continua pela consulta de 5 em 5 segundos.
  const offline = await signIn('member@integration.example.test', false);
  await offline.goto(new URL(member.url()).pathname);
  await expect(offline.locator('p', { hasText: 'Chegou na hora?' })).toBeVisible();
  await write(owner, 'E sem conexão?');
  await expect(offline.locator('p', { hasText: 'E sem conexão?' })).toBeVisible({ timeout: 15000 });
});

test('aplicativo: instalar pelo botão, página sem conexão e nada pessoal guardado', async ({
  page,
  context,
}) => {
  seedBrowser();
  const manifest = await (await page.request.get('/manifest.webmanifest')).json();
  expect(manifest).toMatchObject({ id: '/', start_url: '/', display: 'standalone' });
  for (const icon of manifest.icons) expect((await page.request.get(icon.src)).ok()).toBe(true);

  await page.goto('/entrar');
  await page
    .getByLabel('E-mail ou nome de usuário', { exact: true })
    .fill('owner@integration.example.test');
  await page.getByLabel('Senha', { exact: true }).fill('integration-password123');
  await page.getByRole('button', { name: 'Entrar', exact: true }).click();
  await expect(page).toHaveURL((url) => url.pathname === '/', { timeout: 20000 });
  await page.getByRole('link', { name: 'Instalar aplicativo' }).click();
  await expect(page).toHaveURL(/configuracoes\/aplicativo$/);

  // O evento do navegador, simulado: o botão aparece, abre a confirmação e some depois de usado.
  await page.evaluate(() => {
    const event = Object.assign(new Event('beforeinstallprompt', { cancelable: true }), {
      prompt: async () => ({ outcome: 'accepted' }),
    });
    window.dispatchEvent(event);
  });
  const install = page.getByRole('button', { name: 'Instalar aplicativo' });
  await install.click();
  await expect(page.getByText(/FaveSpace instalado/)).toBeVisible();
  await expect(install).toHaveCount(0);

  // Só a página "Sem conexão" fica no aparelho, mesmo depois de navegar com a conta aberta.
  await page.evaluate(() => navigator.serviceWorker.ready.then(() => undefined));
  await page.goto('/biblioteca');
  await page.goto('/mensagens');
  const stored = await page.evaluate(async () => {
    const urls: string[] = [];
    for (const name of await caches.keys())
      for (const request of await (await caches.open(name)).keys())
        urls.push(new URL(request.url).pathname);
    return urls;
  });
  expect(stored).toEqual(['/offline.html']);

  await context.setOffline(true);
  await page.goto('/feed');
  await expect(page.getByRole('heading', { name: 'Sem conexão' })).toBeVisible();
  await context.setOffline(false);
  await expect(page.getByRole('heading', { name: 'Sem conexão' })).toHaveCount(0, {
    timeout: 15000,
  });
  await expect(page).toHaveURL(/\/feed$/);
});

test('continuar conectado: com a sessão vencida, só entra sozinho quem marcou', async ({
  browser,
}) => {
  seedBrowser();
  const reopen = async (remember: boolean) => {
    const context = await browser.newContext();
    const page = await context.newPage();
    await page.goto('/entrar');
    const option = page.getByLabel('Continuar conectado');
    await expect(option).not.toBeChecked();
    if (remember) await option.check();
    await page
      .getByLabel('E-mail ou nome de usuário', { exact: true })
      .fill('owner@integration.example.test');
    await page.getByLabel('Senha', { exact: true }).fill('integration-password123');
    await page.getByRole('button', { name: 'Entrar', exact: true }).click();
    await expect(page).toHaveURL((url) => url.pathname === '/', { timeout: 20000 });
    // Sem pedidos no ar (cada resposta renova o cookie) e com a página fechada, tirar o cookie
    // da sessão é como voltar depois que ela venceu.
    await page.waitForLoadState('networkidle');
    await page.close();
    await context.clearCookies({ name: /session$/ });
    const later = await context.newPage();
    await later.goto('/biblioteca');
    return later;
  };

  await expect(await reopen(false)).toHaveURL(/\/entrar\?redirect=/);
  const page = await reopen(true);
  await expect(page).toHaveURL(/\/biblioteca$/);
  await expect(page.getByRole('link', { name: /Seu Perfil/ })).toBeVisible();

  // Sair apaga também o login lembrado.
  await page.getByRole('button', { name: 'Sair' }).click();
  await page.getByRole('dialog').getByRole('button', { name: 'Sair' }).click();
  await expect(page).toHaveURL(/\/entrar/);
  await page.goto('/biblioteca');
  await expect(page).toHaveURL(/\/entrar\?redirect=/);
});

test('links públicos abrem sem login: nova senha, e-mail confirmado e tier list', async ({
  page,
}) => {
  seedBrowser();
  await page.goto('/reset-password?token=teste&email=owner%40integration.example.test');
  await expect(page.getByRole('heading', { name: 'Crie uma nova senha' })).toBeVisible();
  await page.waitForLoadState('networkidle');
  await expect(page).toHaveURL(/\/reset-password\?token=teste/);

  // A API recusa a assinatura e manda o navegador para a página do site.
  await page.goto('/api/v1/email/verify/1/invalido');
  await expect(page).toHaveURL(/\/email-confirmado\?status=expirado$/);
  await expect(page.getByRole('heading', { name: 'Este link não vale mais' })).toBeVisible();
  await page.goto('/email-confirmado?status=ok');
  await expect(page.getByRole('heading', { name: 'E-mail confirmado!' })).toBeVisible();

  await page.goto(`/t/${'A'.repeat(20)}`);
  await page.waitForLoadState('networkidle');
  await expect(page).toHaveURL(/\/t\/A{20}$/);
});
