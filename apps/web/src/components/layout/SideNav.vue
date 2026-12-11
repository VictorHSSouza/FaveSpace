<script setup lang="ts">
import { computed, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import AppIcon from '@/components/ui/AppIcon.vue';
import IconButton from '@/components/ui/IconButton.vue';
import BrandLogo from './BrandLogo.vue';
import { mainNavigation } from './navigation';
import { useSidebar } from '@/composables/useSidebar';
import { useSession } from '@/composables/useSession';
import { useAdmin } from '@/composables/useAdmin';
import UserAvatar from '@/components/ui/UserAvatar.vue';

const { collapsed, mobileOpen, closeMobile } = useSidebar();
const { user, logout } = useSession();
const { can } = useAdmin();
const items = computed(() =>
  mainNavigation.filter((item) => !item.permission || can(item.permission)),
);
const route = useRoute();
const router = useRouter();

/** No mobile o menu é sempre expandido; o modo recolhido vale só no desktop. */
const mini = computed(() => collapsed.value && !mobileOpen.value);

const isActive = (to: string) => (to === '/' ? route.path === '/' : route.path.startsWith(to));

watch(() => route.fullPath, closeMobile);

async function signOut() {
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
    class="group/nav fixed inset-y-0 start-0 z-50 flex w-[250px] shrink-0 -translate-x-full flex-col gap-12 overflow-hidden border-e border-line bg-canvas px-4 pt-8 pb-4 transition-all duration-300 ease-in-out data-[collapsed=true]:w-[72px] data-[collapsed=true]:px-2 lg:sticky lg:top-0 lg:h-dvh lg:translate-x-0"
    :class="{ 'translate-x-0 shadow-2xl': mobileOpen }"
    aria-label="Menu principal"
  >
    <div
      class="flex items-center justify-between px-4 text-2xl group-data-[collapsed=true]/nav:justify-center group-data-[collapsed=true]/nav:px-0"
    >
      <BrandLogo :compact="mini" />
      <IconButton icon="close" label="Fechar menu" class="-me-2 lg:hidden" @click="closeMobile" />
    </div>

    <nav class="flex flex-col gap-2.5">
      <RouterLink
        v-for="item in items"
        :key="item.to"
        :to="item.to"
        :title="mini ? item.label : undefined"
        :aria-current="isActive(item.to) ? 'page' : undefined"
        class="group/link flex items-center gap-4 rounded-md px-4 py-2.5 focus-ring transition duration-150 group-data-[collapsed=true]/nav:justify-center group-data-[collapsed=true]/nav:gap-0 group-data-[collapsed=true]/nav:px-0 hover:bg-hover aria-[current=page]:bg-gray-100 aria-[current=page]:font-bold dark:aria-[current=page]:bg-gray-800"
      >
        <AppIcon :name="item.icon" class="stroke-2 group-aria-[current=page]/link:text-accent" />
        <span class="truncate group-data-[collapsed=true]/nav:sr-only">{{ item.label }}</span>
      </RouterLink>
    </nav>

    <div v-if="user" class="mt-auto px-4 group-data-[collapsed=true]/nav:px-0">
      <div
        class="flex items-center justify-between gap-4 py-4 group-data-[collapsed=true]/nav:flex-col-reverse"
      >
        <RouterLink
          to="/perfil"
          class="flex min-w-0 items-center gap-4 rounded-3xl focus-ring"
          :title="user.name"
        >
          <UserAvatar :name="user.name" :src="user.avatar" />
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
