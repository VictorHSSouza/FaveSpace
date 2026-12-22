<script setup lang="ts">
import { computed, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import AppIcon from '@/components/ui/AppIcon.vue';
import IconButton from '@/components/ui/IconButton.vue';
import BrandLogo from './BrandLogo.vue';
import { adminNavigation, mainNavigation, type NavItem } from './navigation';
import { useSidebar } from '@/composables/useSidebar';
import { useConfirm } from '@/composables/useConfirm';
import { useSession } from '@/composables/useSession';
import { useAdmin } from '@/composables/useAdmin';
import UserAvatar from '@/components/ui/UserAvatar.vue';
import { useMessages } from '@/composables/useMessages';
import { useOpenReports } from '@/composables/useOpenReports';

const { collapsed, mobileOpen, closeMobile } = useSidebar();
const { user, logout } = useSession();
const { confirm } = useConfirm();
const { can } = useAdmin();
const items = computed<NavItem[]>(() => {
  // Abre na primeira tela que a pessoa pode usar; as outras ficam no topo dela.
  const admin = adminNavigation.find((item) => can(item.permission!));
  return admin
    ? [...mainNavigation, { label: 'Administração', to: admin.to, icon: 'shield' }]
    : mainNavigation;
});
const route = useRoute();
// Conversas não lidas e solicitações aparecem como número ao lado de "Mensagens".
const messages = useMessages({ poll: true });
// Denúncias abertas aparecem ao lado de "Administração", para quem modera.
const reports = useOpenReports();
watch(
  () => can('users.manage'),
  (moderator) => {
    if (moderator) void reports.refresh();
  },
  { immediate: true },
);
const count = (to: string) =>
  !user.value
    ? 0
    : to === '/mensagens'
      ? messages.total.value
      : to.startsWith('/admin') && can('users.manage')
        ? reports.total.value
        : 0;
const badge = (to: string) => {
  const value = count(to);
  return value > 99 ? '99+' : value > 0 ? String(value) : '';
};
const badgeLabel = (to: string) => (to.startsWith('/admin') ? ' denúncias abertas' : ' não lidas');
const router = useRouter();

/** Recolhido por escolha ou nas telas inteiras, só no desktop; no mobile é sempre expandido. */
const mini = computed(() => (collapsed.value || !!route.meta.fullscreen) && !mobileOpen.value);

const isActive = (to: string) => {
  if (to === '/') return route.path === '/';
  return route.path.startsWith(to.startsWith('/admin') ? '/admin' : to);
};

watch(() => route.fullPath, closeMobile);

async function signOut() {
  const ok = await confirm({
    title: 'Sair da sua conta?',
    message: 'Para voltar neste aparelho, será preciso entrar de novo.',
    action: 'Sair',
  });
  if (!ok) return;
  await logout();
  await router.push({ name: 'auth' });
}
</script>

<template>
  <!-- Backdrop da gaveta no mobile -->
  <Transition
    enter-from-class="opacity-0"
    leave-to-class="opacity-0"
    enter-active-class="transition-opacity"
    leave-active-class="transition-opacity"
  >
    <div
      v-if="mobileOpen"
      class="fixed inset-0 z-40 bg-black/50 backdrop-blur-sm lg:hidden"
      aria-hidden="true"
      @click="closeMobile"
    />
  </Transition>

  <aside
    id="menu"
    :data-collapsed="mini"
    class="group/nav fixed inset-y-0 start-0 z-50 flex w-[224px] shrink-0 -translate-x-full flex-col gap-6 overflow-hidden border-e border-line bg-canvas px-3 pt-[calc(1.5rem+env(safe-area-inset-top))] pb-[calc(0.75rem+env(safe-area-inset-bottom))] transition-all duration-300 ease-in-out data-[collapsed=true]:w-[64px] data-[collapsed=true]:px-2 max-lg:ps-[calc(0.75rem+env(safe-area-inset-left))] lg:sticky lg:top-0 lg:h-dvh lg:translate-x-0 short:gap-5"
    :class="{ 'translate-x-0 shadow-2xl': mobileOpen }"
    aria-label="Menu principal"
  >
    <div
      class="flex items-center justify-between px-3 pt-1 pb-4 text-xl group-data-[collapsed=true]/nav:justify-center group-data-[collapsed=true]/nav:px-0"
    >
      <BrandLogo :compact="mini" />
      <IconButton icon="close" label="Fechar menu" class="-me-2 lg:hidden" @click="closeMobile" />
    </div>

    <nav
      class="-m-1 flex min-h-0 [scrollbar-width:none] flex-col gap-1.5 overflow-y-auto p-1 max-lg:gap-0.5"
    >
      <RouterLink
        v-for="item in items"
        :key="item.to"
        :to="item.to"
        :title="mini ? item.label : undefined"
        :aria-current="isActive(item.to) ? 'page' : undefined"
        class="group/link flex items-center gap-3 rounded-md px-3 py-2.5 text-sm focus-ring transition duration-150 group-data-[collapsed=true]/nav:justify-center group-data-[collapsed=true]/nav:gap-0 group-data-[collapsed=true]/nav:px-0 hover:bg-hover aria-[current=page]:bg-gray-100 aria-[current=page]:font-bold dark:aria-[current=page]:bg-gray-800 short:py-2"
      >
        <span class="relative flex">
          <AppIcon
            :name="item.icon"
            class="size-5 stroke-2 group-aria-[current=page]/link:text-accent"
          />
          <span
            v-if="badge(item.to) && mini"
            class="absolute -end-1.5 -top-1.5 size-2.5 rounded-full border-2 border-canvas bg-social"
            aria-hidden="true"
          />
        </span>
        <span class="truncate group-data-[collapsed=true]/nav:sr-only">{{ item.label }}</span>
        <span
          v-if="badge(item.to)"
          class="ms-auto rounded-full bg-social px-2 py-0.5 text-xs font-bold text-on-social tabular-nums group-data-[collapsed=true]/nav:sr-only"
        >
          {{ badge(item.to) }}<span class="sr-only">{{ badgeLabel(item.to) }}</span>
        </span>
      </RouterLink>
    </nav>

    <div v-if="user" class="mt-auto">
      <RouterLink
        to="/configuracoes"
        :title="mini ? 'Configurações' : undefined"
        :aria-current="isActive('/configuracoes') ? 'page' : undefined"
        class="group/link flex items-center gap-3 rounded-md px-3 py-2.5 text-sm focus-ring transition duration-150 group-data-[collapsed=true]/nav:justify-center group-data-[collapsed=true]/nav:gap-0 group-data-[collapsed=true]/nav:px-0 hover:bg-hover aria-[current=page]:bg-gray-100 aria-[current=page]:font-bold dark:aria-[current=page]:bg-gray-800 short:py-2"
      >
        <AppIcon
          name="settings"
          class="size-5 stroke-2 group-aria-[current=page]/link:text-accent"
        />
        <span class="truncate group-data-[collapsed=true]/nav:sr-only">Configurações</span>
      </RouterLink>
      <div
        class="flex items-center justify-between gap-3 px-3 pt-3 pb-1 group-data-[collapsed=true]/nav:flex-col-reverse group-data-[collapsed=true]/nav:px-0"
      >
        <RouterLink
          to="/perfil"
          class="flex min-w-0 items-center gap-3 rounded-3xl focus-ring"
          :title="user.name"
        >
          <UserAvatar :name="user.name" :src="user.avatar" size="sm" />
          <div class="min-w-0 text-sm group-data-[collapsed=true]/nav:sr-only">
            <p class="truncate font-bold">{{ user.name.split(' ')[0] }}</p>
            <p class="truncate text-muted transition-colors hover:text-accent">Seu Perfil</p>
          </div>
        </RouterLink>
        <IconButton icon="logout" label="Sair" @click="signOut" />
      </div>
    </div>
  </aside>
</template>
