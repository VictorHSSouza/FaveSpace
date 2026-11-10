import { createRouter, createWebHistory } from 'vue-router';
import axios from 'axios';
import { currentUser, restoreSession } from '../features/auth/session';

export const router = createRouter({
  history: createWebHistory(),
  scrollBehavior: () => ({ top: 0 }),
  routes: [
    ...[
      'entrar',
      'cadastro',
      'recuperar-senha',
      'reset-password',
      'verificar-email',
      'conexao',
    ].map((path) => ({
      path: '/' + path,
      component: () => import('../features/auth/AuthPage.vue'),
      meta: { public: true },
    })),
    {
      path: '/',
      component: () => import('../layouts/AppLayout.vue'),
      children: [
        { path: '', redirect: '/inicio' },
        {
          path: 'inicio',
          component: () => import('../features/feed/FeedPage.vue'),
          meta: { title: 'Seu espaço' },
        },
        {
          path: 'explorar',
          component: () => import('../features/catalog/ExplorePage.vue'),
          meta: { title: 'Explorar' },
        },
        {
          path: 'animes/:id(\\d+)',
          component: () => import('../features/catalog/DetailPage.vue'),
          meta: { title: 'Anime' },
        },
        {
          path: 'franquias/:id(\\d+)',
          component: () => import('../features/catalog/DetailPage.vue'),
          meta: { title: 'Franquia', franchise: true },
        },
        {
          path: 'minha-lista',
          component: () => import('../features/lists/ListsPage.vue'),
          meta: { title: 'Minha lista' },
        },
        {
          path: 'listas/:id(\\d+)',
          component: () => import('../features/lists/ListPage.vue'),
          meta: { title: 'Lista' },
        },
        {
          path: 'reviews/:kind(franchise|anime)/:id(\\d+)',
          component: () => import('../features/reviews/ReviewPage.vue'),
          meta: { title: 'Discussão' },
        },
        {
          path: 'perfil/:id(\\d+)',
          component: () => import('../features/profiles/ProfilePage.vue'),
          meta: { title: 'Perfil' },
        },
        {
          path: 'favoritos',
          component: () => import('../features/favorites/FavoritesPage.vue'),
          meta: { title: 'Favoritos' },
        },
        {
          path: 'notificacoes',
          component: () => import('../features/notifications/NotificationsPage.vue'),
          meta: { title: 'Notificações' },
        },
        {
          path: 'configuracoes',
          component: () => import('../features/profiles/SettingsPage.vue'),
          meta: { title: 'Configurações' },
        },
        {
          path: 'moderacao',
          component: () => import('../features/moderation/ModerationPage.vue'),
          meta: { title: 'Moderação', permission: 'users.manage' },
        },
        {
          path: ':pathMatch(.*)*',
          component: () => import('../components/ui/NotFoundPage.vue'),
          meta: { title: 'Página indisponível' },
        },
      ],
    },
  ],
});
router.beforeEach(async (to) => {
  if (!to.meta.public || ['/entrar', '/cadastro', '/verificar-email'].includes(to.path)) {
    try {
      await restoreSession();
    } catch (error) {
      if (!to.meta.public && !(axios.isAxiosError(error) && error.response?.status === 401))
        return { path: '/conexao', query: { redirect: to.fullPath } };
    }
  }
  if (!to.meta.public && !currentUser.value)
    return { path: '/entrar', query: { redirect: to.fullPath } };
  if (currentUser.value && ['/entrar', '/cadastro'].includes(to.path)) return '/inicio';
  if (to.meta.permission && !currentUser.value?.permissions?.includes(String(to.meta.permission)))
    return '/inicio';
});
router.afterEach((to) => {
  document.title = `${to.meta.title || 'Bem-vindo'} · FaveSpace`;
});
export function internalRedirect(value: unknown) {
  return typeof value === 'string' &&
    value.startsWith('/') &&
    !value.startsWith('//') &&
    !value.includes('\\') &&
    !['/entrar', '/cadastro', '/conexao'].includes(value.split('?')[0]!)
    ? value
    : '/inicio';
}
