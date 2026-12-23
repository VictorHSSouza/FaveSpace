import { createRouter, createWebHistory } from 'vue-router';
import { useSession } from '@/composables/useSession';
import { checkAchievements } from '@/composables/useAchievements';
import { useAdmin } from '@/composables/useAdmin';

declare module 'vue-router' {
  interface RouteMeta {
    title?: string;
    /** Rotas públicas não exigem login (ex.: tela de entrada). */
    public?: boolean;
    /** Permissão exigida (a API confirma; quem não tem volta para a Home). */
    permission?: string;
    /** Ocupa a tela inteira: sem rodapé, com o menu recolhido e a rolagem dentro da página. */
    fullscreen?: boolean;
    /** Rotas com a mesma chave reaproveitam a página aberta em vez de recriá-la. */
    viewKey?: string;
  }
}

export const router = createRouter({
  history: createWebHistory(),
  routes: [
    {
      path: '/',
      name: 'home',
      component: () => import('@/pages/HomePage.vue'),
      meta: { title: 'Home' },
    },
    {
      path: '/explorar',
      name: 'explore',
      component: () => import('@/pages/ExplorePage.vue'),
      meta: { title: 'Explorar' },
    },
    {
      // Anime do catálogo; quem já o tem na biblioteca é levado à própria entrada.
      path: '/anime/:id(\\d+)',
      name: 'anime',
      component: () => import('@/pages/AnimePage.vue'),
      props: true,
      meta: { title: 'Anime' },
    },
    {
      path: '/biblioteca',
      name: 'library',
      component: () => import('@/pages/LibraryPage.vue'),
      meta: { title: 'Minha biblioteca' },
    },
    {
      path: '/biblioteca/:id(\\d+)',
      name: 'entry',
      component: () => import('@/pages/EntryPage.vue'),
      props: true,
      meta: { title: 'Anime' },
    },
    {
      path: '/biblioteca/:id(\\d+)/temporada/:seasonId(\\d+)',
      name: 'season',
      component: () => import('@/pages/SeasonPage.vue'),
      props: true,
      meta: { title: 'Temporada' },
    },
    {
      path: '/tiers',
      name: 'tiers',
      component: () => import('@/pages/TierListPage.vue'),
      meta: { title: 'Tier list' },
    },
    {
      path: '/personagens',
      name: 'characters',
      component: () => import('@/pages/CharactersPage.vue'),
      meta: { title: 'Personagens' },
    },
    {
      path: '/personagens/:id(\\d+)',
      name: 'character',
      component: () => import('@/pages/CharacterPage.vue'),
      props: true,
      meta: { title: 'Personagem' },
    },
    {
      path: '/feed',
      name: 'feed',
      component: () => import('@/pages/FeedPage.vue'),
      meta: { title: 'Feed' },
    },
    {
      path: '/mensagens',
      name: 'messages',
      component: () => import('@/pages/MessagesPage.vue'),
      meta: { title: 'Mensagens', fullscreen: true, viewKey: 'messages' },
    },
    {
      path: '/mensagens/:id(\\d+)',
      name: 'conversation',
      component: () => import('@/pages/MessagesPage.vue'),
      props: true,
      meta: { title: 'Mensagens', fullscreen: true, viewKey: 'messages' },
    },
    {
      path: '/resenha/:tipo(anime|temporada|personagem)/:id(\\d+)',
      name: 'review',
      component: () => import('@/pages/ReviewPage.vue'),
      props: true,
      meta: { title: 'Resenha' },
    },
    {
      path: '/perfil/:id(\\d+)?',
      name: 'profile',
      component: () => import('@/pages/ProfilePage.vue'),
      props: true,
      meta: { title: 'Perfil' },
    },
    // O que outra pessoa deixou visível: as mesmas telas, só leitura.
    {
      path: '/perfil/:id(\\d+)/biblioteca',
      name: 'user-library',
      component: () => import('@/pages/LibraryPage.vue'),
      props: true,
      meta: { title: 'Biblioteca' },
    },
    {
      path: '/perfil/:userId(\\d+)/biblioteca/:id(\\d+)',
      name: 'user-entry',
      component: () => import('@/pages/EntryPage.vue'),
      props: true,
      meta: { title: 'Anime' },
    },
    {
      path: '/perfil/:userId(\\d+)/biblioteca/:id(\\d+)/temporada/:seasonId(\\d+)',
      name: 'user-season',
      component: () => import('@/pages/SeasonPage.vue'),
      props: true,
      meta: { title: 'Temporada' },
    },
    {
      path: '/perfil/:id(\\d+)/tiers',
      name: 'user-tiers',
      component: () => import('@/pages/TierListPage.vue'),
      props: true,
      meta: { title: 'Tier list' },
    },
    {
      path: '/perfil/:id(\\d+)/favoritos',
      name: 'user-favorites',
      component: () => import('@/pages/FavoritesPage.vue'),
      props: true,
      meta: { title: 'Favoritos' },
    },
    {
      path: '/perfil/:id(\\d+)/personagens',
      name: 'user-characters',
      component: () => import('@/pages/CharactersPage.vue'),
      props: true,
      meta: { title: 'Personagens' },
    },
    {
      path: '/perfil/:userId(\\d+)/personagens/:id(\\d+)',
      name: 'user-character',
      component: () => import('@/pages/CharacterPage.vue'),
      props: true,
      meta: { title: 'Personagem' },
    },
    {
      path: '/perfil/:id(\\d+)?/estatisticas',
      name: 'stats',
      component: () => import('@/pages/StatsPage.vue'),
      props: true,
      meta: { title: 'Estatísticas' },
    },
    {
      // ?aba=seguidores|seguindo|pedidos (pedidos só no próprio perfil)
      path: '/perfil/:id(\\d+)?/conexoes',
      name: 'connections',
      component: () => import('@/pages/ConnectionsPage.vue'),
      props: true,
      meta: { title: 'Conexões' },
    },
    {
      // Cada seção tem endereço próprio; no celular, /configuracoes é a lista delas.
      path: '/configuracoes',
      component: () => import('@/pages/settings/SettingsPage.vue'),
      meta: { viewKey: 'settings' },
      children: [
        {
          path: '',
          name: 'settings',
          component: { render: () => null },
          meta: { title: 'Configurações' },
        },
        {
          path: 'conta',
          name: 'account-settings',
          component: () => import('@/pages/settings/AccountSettings.vue'),
          meta: { title: 'Conta' },
        },
        {
          path: 'privacidade',
          name: 'privacy',
          component: () => import('@/pages/settings/PrivacySettings.vue'),
          meta: { title: 'Privacidade' },
        },
        {
          path: 'spoilers',
          name: 'spoiler-settings',
          component: () => import('@/pages/settings/SpoilerSettings.vue'),
          meta: { title: 'Spoilers' },
        },
        {
          path: 'atividade',
          name: 'activity-settings',
          component: () => import('@/pages/settings/ActivitySettings.vue'),
          meta: { title: 'Atividade' },
        },
        {
          path: 'notificacoes',
          name: 'push-settings',
          component: () => import('@/pages/settings/PushSettings.vue'),
          meta: { title: 'Notificações no aparelho' },
        },
        {
          path: 'aplicativo',
          name: 'app-settings',
          component: () => import('@/pages/settings/AppSettings.vue'),
          meta: { title: 'Aparência e aplicativo' },
        },
      ],
    },
    {
      path: '/notificacoes',
      name: 'notifications',
      component: () => import('@/pages/NotificationsPage.vue'),
      meta: { title: 'Notificações' },
    },
    {
      path: '/retrospectiva/:year(\\d{4})?',
      name: 'recap',
      component: () => import('@/pages/RecapPage.vue'),
      props: true,
      meta: { title: 'Retrospectiva' },
    },
    {
      path: '/retrospectiva/semana/:date(\\d{4}-\\d{2}-\\d{2})',
      name: 'weekly-recap',
      component: () => import('@/pages/WeeklyRecapPage.vue'),
      props: true,
      meta: { title: 'Resumo da semana' },
    },
    {
      path: '/colecoes',
      name: 'collections',
      component: () => import('@/pages/CollectionsPage.vue'),
      meta: { title: 'Coleções' },
    },
    {
      path: '/colecoes/favoritos',
      name: 'favorites',
      component: () => import('@/pages/FavoritesPage.vue'),
      meta: { title: 'Favoritos' },
    },
    {
      path: '/colecoes/:id(\\d+)',
      name: 'collection',
      component: () => import('@/pages/CollectionPage.vue'),
      props: true,
      meta: { title: 'Coleção' },
    },
    {
      path: '/desafios',
      name: 'challenges',
      component: () => import('@/pages/ChallengesPage.vue'),
      meta: { title: 'Desafios' },
    },
    {
      path: '/desafios/:slug',
      name: 'challenge',
      component: () => import('@/pages/ChallengePage.vue'),
      props: true,
      meta: { title: 'Desafio' },
    },
    {
      path: '/admin/desafios',
      name: 'admin-challenges',
      component: () => import('@/pages/ChallengesAdminPage.vue'),
      meta: { title: 'Moderar desafios', permission: 'challenges.manage' },
    },
    {
      path: '/admin/citacoes',
      name: 'admin-quotes',
      component: () => import('@/pages/QuotesAdminPage.vue'),
      meta: { title: 'Citações', permission: 'character.quotes.manage' },
    },
    {
      path: '/admin/apelidos',
      name: 'admin-nicknames',
      component: () => import('@/pages/NicknamesAdminPage.vue'),
      meta: { title: 'Apelidos', permission: 'character.nicknames.manage' },
    },
    {
      path: '/admin/denuncias',
      name: 'admin-reports',
      component: () => import('@/pages/ReportsAdminPage.vue'),
      meta: { title: 'Denúncias', permission: 'users.manage' },
    },
    {
      path: '/admin/acessos',
      name: 'admin-access',
      component: () => import('@/pages/AccessAdminPage.vue'),
      meta: { title: 'Acessos', permission: 'accounts.access' },
    },
    {
      path: '/admin/equipe',
      name: 'admin-team',
      component: () => import('@/pages/TeamAdminPage.vue'),
      meta: { title: 'Equipe', permission: 'roles.manage' },
    },
    {
      path: '/admin/descricoes',
      name: 'admin-descriptions',
      component: () => import('@/pages/DescriptionsAdminPage.vue'),
      meta: { title: 'Sinopses e descrições', permission: 'descriptions.manage' },
    },
    {
      // Tier list compartilhada por link: aberta sem login.
      path: '/t/:token([A-Za-z0-9]{20})',
      name: 'tier-share',
      component: () => import('@/pages/TierSharePage.vue'),
      props: true,
      meta: { title: 'Tier list', public: true },
    },
    {
      path: '/termos',
      name: 'legal-terms',
      component: () => import('@/pages/legal/TermsPage.vue'),
      meta: { title: 'Termos de uso', public: true },
    },
    {
      path: '/privacidade',
      name: 'legal-privacy',
      component: () => import('@/pages/legal/PrivacyPage.vue'),
      meta: { title: 'Política de privacidade', public: true },
    },
    {
      path: '/entrar',
      name: 'auth',
      component: () => import('@/pages/AuthPage.vue'),
      meta: { title: 'Entrar', public: true },
    },
    {
      // A API monta o link do e-mail como /reset-password (ver AppServiceProvider).
      path: '/redefinir-senha',
      alias: '/reset-password',
      name: 'reset-password',
      component: () => import('@/pages/ResetPasswordPage.vue'),
      meta: { title: 'Nova senha', public: true },
    },
    {
      path: '/email-confirmado',
      name: 'email-confirmed',
      component: () => import('@/pages/EmailConfirmedPage.vue'),
      meta: { title: 'Confirmação de e-mail', public: true },
    },
    {
      path: '/:pathMatch(.*)*',
      name: 'not-found',
      component: () => import('@/pages/NotFoundPage.vue'),
      meta: { title: 'Página não encontrada' },
    },
  ],
  async scrollBehavior(to, from, saved) {
    if (saved) return saved;
    // Âncora (#conquistas): a seção só existe depois que a página carrega os dados.
    if (to.hash) {
      for (let tries = 0; tries < 30 && !document.querySelector(to.hash); tries++)
        await new Promise((resolve) => setTimeout(resolve, 100));
      if (document.querySelector(to.hash)) return { el: to.hash, top: 80 };
    }
    if (to.path !== from.path || to.query.page !== from.query.page) return { top: 0 };
  },
});

router.beforeEach(async (to) => {
  const session = useSession();
  try {
    await session.restore();
  } catch {
    // API indisponível: segue como visitante; as telas mostram o erro.
  }
  if (!to.meta.public && !session.isAuthenticated.value)
    return { name: 'auth', query: to.fullPath !== '/' ? { redirect: to.fullPath } : {} };
  if (to.name === 'auth' && session.isAuthenticated.value) return { path: '/' };
  if (to.meta.permission && !useAdmin().can(to.meta.permission)) return { path: '/' };
});

router.afterEach((to) => {
  document.title = to.meta.title ? `${to.meta.title} · FaveSpace` : 'FaveSpace';
  // Conquistas novas (primeiro anime, primeira resenha…) aparecem como aviso ao navegar.
  if (useSession().isAuthenticated.value && !to.meta.public) void checkAchievements();
});

// Toque numa notificação com o site aberto: o service worker pede a tela, sem recarregar.
navigator.serviceWorker?.addEventListener('message', (event) => {
  const { type, path } = (event.data ?? {}) as { type?: string; path?: string };
  if (type !== 'favespace:open' || !path?.startsWith('/')) return;
  event.ports[0]?.postMessage('ok');
  void router.push(path);
});

// A API recusou por falta de e-mail confirmado: recarrega a sessão, e o site mostra a tela.
window.addEventListener('favespace:email-unverified', () => {
  void useSession()
    .restore(true)
    .catch(() => undefined);
});

// Sessão expirada ou conta suspensa em qualquer requisição: volta para o login.
window.addEventListener('favespace:session-expired', () => {
  useSession().clear();
  const current = router.currentRoute.value;
  if (!current.meta.public)
    void router.replace({ name: 'auth', query: { redirect: current.fullPath } });
});
