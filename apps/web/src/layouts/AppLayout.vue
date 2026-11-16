<script setup lang="ts">
import { computed } from 'vue';
import {
  House,
  Search,
  ListVideo,
  Bell,
  Bookmark,
  UserRound,
  Settings,
  Shield,
  LogOut,
  SunMoon,
} from 'lucide-vue-next';
import { useRouter } from 'vue-router';
import AvatarImage from '../components/ui/AvatarImage.vue';
import { currentUser, logout } from '../features/auth/session';
import { theme, setTheme } from '../lib/theme';
import { notify } from '../lib/feedback';
import { message } from '../lib/http';
const router = useRouter();
const links = computed(() => [
  { to: '/inicio', text: 'Início', icon: House },
  { to: '/explorar', text: 'Explorar', icon: Search },
  { to: '/minha-lista', text: 'Minha lista', icon: ListVideo },
  { to: '/notificacoes', text: 'Notificações', icon: Bell },
  { to: '/favoritos', text: 'Favoritos', icon: Bookmark },
  { to: `/perfil/${currentUser.value?.id}`, text: 'Perfil', icon: UserRound },
  { to: '/configuracoes', text: 'Configurações', icon: Settings },
  ...(currentUser.value?.permissions?.includes('users.manage')
    ? [{ to: '/moderacao', text: 'Moderação', icon: Shield }]
    : []),
]);
function cycleTheme() {
  setTheme(theme.value === 'auto' ? 'light' : theme.value === 'light' ? 'dark' : 'auto');
}
async function leave() {
  try {
    await logout();
    await router.replace('/entrar');
  } catch (error) {
    notify(message(error), true);
  }
}
</script>
<template>
  <div class="app-shell">
    <aside class="sidebar">
      <RouterLink class="wordmark" to="/inicio" aria-label="FaveSpace, início"
        >favespace<span>.</span></RouterLink
      >
      <nav aria-label="Principal">
        <RouterLink v-for="link in links" :key="link.to" :to="link.to" :aria-label="link.text"
          ><component :is="link.icon" /><span>{{ link.text }}</span></RouterLink
        >
      </nav>
      <RouterLink class="button primary update-list" to="/minha-lista?editar=1"
        ><ListVideo /><span>Atualizar lista</span></RouterLink
      >
      <div class="sidebar-account">
        <RouterLink v-if="currentUser" class="person" :to="`/perfil/${currentUser.id}`"
          ><AvatarImage :name="currentUser.name" :src="currentUser.avatar" /><span
            class="account-name"
            ><strong>{{ currentUser.name }}</strong
            ><small>{{
              currentUser.username ? '@' + currentUser.username : 'Seu perfil'
            }}</small></span
          ></RouterLink
        ><button class="icon-button" aria-label="Sair da conta" @click="leave"><LogOut /></button>
      </div>
    </aside>
    <div class="page-column">
      <div v-if="currentUser && !currentUser.email_verified_at" class="verification-banner">
        Verifique seu e-mail para publicar e interagir.
        <RouterLink to="/verificar-email">Verificar e-mail</RouterLink>
      </div>
      <main id="main" tabindex="-1"><RouterView :key="$route.path" /></main>
    </div>
    <aside class="support-column">
      <button class="theme-toggle" @click="cycleTheme">
        <SunMoon />{{
          theme === 'auto' ? 'Tema do sistema' : theme === 'dark' ? 'Tema escuro' : 'Tema claro'
        }}
      </button>
      <div class="support-section">
        <h2>Seu espaço</h2>
        <RouterLink to="/minha-lista">Minha lista <ListVideo /></RouterLink
        ><RouterLink to="/favoritos">Textos salvos <Bookmark /></RouterLink
        ><RouterLink to="/configuracoes?aba=amigos">Amigos próximos <UserRound /></RouterLink>
        <RouterLink to="/configuracoes?aba=solicitacoes">Solicitações <UserRound /></RouterLink>
      </div>
      <p class="muted small">FaveSpace</p>
    </aside>
    <nav class="mobile-nav" aria-label="Principal no celular">
      <RouterLink
        v-for="link in links.slice(0, 4)"
        :key="link.to"
        :to="link.to"
        :aria-label="link.text"
        ><component :is="link.icon" /></RouterLink
      ><RouterLink to="/configuracoes" aria-label="Configurações"><Settings /></RouterLink>
    </nav>
  </div>
</template>
