import { createRouter, createWebHistory } from 'vue-router';
import { currentUser, restoreSession } from '../features/auth/session';
export function internalRedirect(value: unknown) {
  if (
    typeof value !== 'string' ||
    !value.startsWith('/') ||
    value.startsWith('//') ||
    value.includes('\\') ||
    [...value].some((char) => char.charCodeAt(0) <= 32)
  )
    return '/inicio';
  try {
    const path = decodeURIComponent(value);
    if (
      path.startsWith('//') ||
      path.includes('\\') ||
      /^\/(entrar|cadastro|conexao)(?:[/?#]|$)/.test(path)
    )
      return '/inicio';
  } catch {
    return '/inicio';
  }
  return value;
}
export const router = createRouter({
  history: createWebHistory(),
  scrollBehavior: (to, from, saved) => saved ?? (to.path === from.path ? false : { top: 0 }),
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
      meta: { public: true, title: 'Conta' },
    })),
    {
      path: '/',
      component: () => import('../layouts/AppLayout.vue'),
      children: [
        { path: '', redirect: '/inicio' },
        {
          path: 'explorar',
          component: () => import('../components/ui/UnavailablePage.vue'),
          meta: { title: 'Explorar' },
        },
        {
          path: 'minha-lista',
          component: () => import('../features/lists/ListsPage.vue'),
          meta: { title: 'Minha lista' },
        },
        {
          path: 'inicio',
          component: () => import('../features/home/HomePage.vue'),
          meta: { title: 'Início' },
        },
        {
          path: 'atividades',
          component: () => import('../components/ui/UnavailablePage.vue'),
          meta: { title: 'Atividades' },
        },
        {
          path: 'configuracoes',
          component: () => import('../components/ui/UnavailablePage.vue'),
          meta: { title: 'Configurações' },
        },
        {
          path: 'notificacoes',
          component: () => import('../components/ui/UnavailablePage.vue'),
          meta: { title: 'Notificações' },
        },
        {
          path: 'favoritos',
          component: () => import('../components/ui/UnavailablePage.vue'),
          meta: { title: 'Favoritos' },
        },
        {
          path: 'perfil/:id(\\d+)',
          component: () => import('../components/ui/UnavailablePage.vue'),
          meta: { title: 'Perfil' },
        },
        {
          path: 'listas/:id(\\d+)',
          component: () => import('../components/ui/UnavailablePage.vue'),
          meta: { title: 'Lista' },
        },
        {
          path: 'animes/:id(\\d+)',
          component: () => import('../components/ui/UnavailablePage.vue'),
          meta: { title: 'Anime' },
        },
        {
          path: 'franquias/:id(\\d+)',
          component: () => import('../features/catalog/DetailPage.vue'),
          meta: { title: 'Franquia' },
        },
        {
          path: 'reviews/:kind(franchise|anime|character)/:id(\\d+)',
          component: () => import('../components/ui/UnavailablePage.vue'),
          meta: { title: 'Review' },
        },
        {
          path: 'personagens',
          component: () => import('../components/ui/UnavailablePage.vue'),
          meta: { title: 'Personagens' },
        },
        {
          path: 'personagens/:id(\\d+)',
          component: () => import('../components/ui/UnavailablePage.vue'),
          meta: { title: 'Personagem' },
        },
        {
          path: 'tierlist',
          component: () => import('../components/ui/UnavailablePage.vue'),
          meta: { title: 'Minha TierList' },
        },
        {
          path: 'moderacao',
          component: () => import('../components/ui/UnavailablePage.vue'),
          meta: { title: 'Moderação' },
        },
        { path: ':pathMatch(.*)*', component: () => import('../components/ui/NotFoundPage.vue') },
      ],
    },
  ],
});
router.beforeEach(async (to) => {
  try {
    await restoreSession();
  } catch {
    if (to.path !== '/conexao') return { path: '/conexao', query: { redirect: to.fullPath } };
  }
  if (!to.meta.public && !currentUser.value)
    return { path: '/entrar', query: { redirect: to.fullPath } };
  if (currentUser.value && ['/entrar', '/cadastro'].includes(to.path)) return '/inicio';
  if (to.meta.permission && !currentUser.value?.permissions?.includes(String(to.meta.permission)))
    return '/inicio';
});
router.afterEach((to, from) => {
  document.title = `${to.meta.title || 'FaveSpace'} · FaveSpace`;
  // Query changes update the current view; retain focus in its tabs, search or pagination.
  if (to.path === from.path) return;
  requestAnimationFrame(() => document.getElementById('main')?.focus({ preventScroll: true }));
});
