<script setup lang="ts">
import { ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import {
  House,
  Compass,
  Library,
  Heart,
  Bell,
  Settings,
  LogOut,
  Search,
  ShieldCheck,
  ArrowUpRight,
  Sparkles,
} from 'lucide-vue-next';
import AvatarImage from '../components/ui/AvatarImage.vue';
import { currentUser, logout } from '../features/auth/session';
import { message } from '../lib/http';
import { notify } from '../lib/feedback';
const router = useRouter(),
  route = useRoute();
const search = ref(''),
  leaving = ref(false);
const links = [
  { path: '/inicio', label: 'Início', icon: House },
  { path: '/explorar', label: 'Explorar', icon: Compass },
  { path: '/minha-lista', label: 'Minha lista', icon: Library },
  { path: '/favoritos', label: 'Favoritos', icon: Heart },
];
async function leave() {
  leaving.value = true;
  try {
    await logout();
    await router.replace('/entrar');
  } catch (error) {
    notify(message(error), true);
  } finally {
    leaving.value = false;
  }
}
</script>
<template>
  <div class="app-shell">
    <aside class="sidebar">
      <RouterLink to="/inicio" class="brand"
        ><span class="brand-mark">f<span>✦</span></span
        >fave<span class="brand-light">space</span><span class="brand-dot">.</span></RouterLink
      >
      <p class="nav-caption">SEU UNIVERSO</p>
      <nav aria-label="Principal">
        <RouterLink
          v-for="link in links"
          :key="link.path"
          :to="link.path"
          :class="['nav-link', { active: route.path === link.path }]"
          ><component :is="link.icon" :size="20" />{{ link.label
          }}<span v-if="route.path === link.path" class="active-dot" /></RouterLink
        ><RouterLink v-if="currentUser" :to="`/perfil/${currentUser.id}`" class="nav-link"
          ><AvatarImage :name="currentUser.name" :src="currentUser.avatar" />Meu perfil</RouterLink
        >
      </nav>
      <div class="sidebar-note">
        <Sparkles :size="20" />
        <h3>Gostos em comum.<br />Novas conexões.</h3>
        <p>Descubra histórias e encontre quem também vive por elas.</p>
        <RouterLink to="/explorar"
          >Encontrar meu próximo favorito <ArrowUpRight :size="16"
        /></RouterLink>
      </div>
      <div class="sidebar-bottom">
        <RouterLink
          v-if="currentUser?.permissions?.includes('users.manage')"
          to="/moderacao"
          class="nav-link"
          ><ShieldCheck :size="19" />Moderação</RouterLink
        ><RouterLink to="/configuracoes" class="nav-link"
          ><Settings :size="19" />Configurações</RouterLink
        ><button class="nav-link" :disabled="leaving" @click="leave">
          <LogOut :size="19" />{{ leaving ? 'Saindo…' : 'Sair da conta' }}</button
        ><span class="sidebar-footer">FEITO PARA QUEM É FÃ.</span>
      </div>
    </aside>
    <div class="workspace">
      <header class="topbar">
        <span class="breadcrumb"
          >Meu universo <span>/</span> <strong>{{ route.meta.title }}</strong></span
        >
        <form
          class="top-search"
          role="search"
          @submit.prevent="router.push({ path: '/explorar', query: { q: search } })"
        >
          <Search :size="17" /><input
            v-model="search"
            aria-label="Buscar animes"
            placeholder="Encontre seu próximo anime…"
          /><kbd>↵</kbd>
        </form>
        <RouterLink class="icon-button" to="/notificacoes" aria-label="Notificações"
          ><Bell :size="20" /></RouterLink
        ><RouterLink
          v-if="currentUser"
          :to="`/perfil/${currentUser.id}`"
          :aria-label="`Perfil de ${currentUser.name}`"
          ><AvatarImage :name="currentUser.name" :src="currentUser.avatar" /></RouterLink
        ><button
          class="icon-button mobile-only"
          aria-label="Sair da conta"
          :disabled="leaving"
          @click="leave"
        >
          <LogOut :size="18" />
        </button>
      </header>
      <div v-if="currentUser && !currentUser.email_verified_at" class="verification-banner">
        Seu espaço está pronto. Verifique seu e-mail para publicar e interagir.<RouterLink
          to="/verificar-email"
          >Verificar e-mail →</RouterLink
        >
      </div>
      <main id="main" tabindex="-1"><RouterView :key="route.path" /></main>
      <footer class="page-footer">
        <span>favespace<span class="accent">.</span></span
        ><span>Um espaço para o que você gosta.</span>
      </footer>
    </div>
    <nav class="mobile-nav" aria-label="Principal no celular">
      <RouterLink v-for="link in links" :key="link.path" :to="link.path"
        ><component :is="link.icon" :size="20" /><span>{{ link.label }}</span></RouterLink
      ><RouterLink v-if="currentUser" :to="`/perfil/${currentUser.id}`"
        ><AvatarImage :name="currentUser.name" /><span>Perfil</span></RouterLink
      >
    </nav>
  </div>
</template>
