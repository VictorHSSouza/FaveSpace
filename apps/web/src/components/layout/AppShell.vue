<script setup lang="ts">
import { computed, defineAsyncComponent } from 'vue';
import { useRoute } from 'vue-router';
import { useSession } from '@/composables/useSession';
import SideNav from './SideNav.vue';
import TopBar from './TopBar.vue';
import SiteFooter from './SiteFooter.vue';
import VerifyBanner from './VerifyBanner.vue';

const MessageDock = defineAsyncComponent(() => import('@/components/messages/MessageDock.vue'));
const route = useRoute();
const { user } = useSession();
const fullscreen = computed(() => !!route.meta.fullscreen);
// No celular, a conversa aberta usa a tela toda: o botão de voltar fica no cabeçalho dela.
const inConversation = computed(() => route.name === 'conversation');
</script>

<template>
  <a
    href="#conteudo"
    class="sr-only z-[60] rounded-md bg-brand px-4 py-2 text-on-brand focus:not-sr-only focus:fixed focus:top-2 focus:left-2"
  >
    Pular para o conteúdo
  </a>
  <div
    class="flex"
    :class="fullscreen ? 'h-dvh overflow-hidden pb-[env(safe-area-inset-bottom)]' : 'min-h-dvh'"
  >
    <SideNav />
    <div class="flex min-w-0 flex-1 flex-col">
      <TopBar v-if="!inConversation" :class="{ 'lg:hidden': fullscreen }" />
      <VerifyBanner />
      <main
        id="conteudo"
        class="flex-1"
        :class="{ 'min-h-0': fullscreen, 'pt-[env(safe-area-inset-top)]': inConversation }"
      >
        <slot />
      </main>
      <SiteFooter v-if="!fullscreen" />
    </div>
  </div>
  <MessageDock v-if="user && !fullscreen" />
</template>
