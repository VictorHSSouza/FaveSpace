<script setup lang="ts">
import { useRoute } from 'vue-router';
import { defineAsyncComponent } from 'vue';
import AppShell from '@/components/layout/AppShell.vue';
import ConfirmDialog from '@/components/ui/ConfirmDialog.vue';
import ToastRegion from '@/components/ui/ToastRegion.vue';
import { useOnboarding } from '@/composables/useOnboarding';
import { useSession } from '@/composables/useSession';
import { startRealtime } from '@/composables/useRealtime';

const OnboardingDialog = defineAsyncComponent(
  () => import('@/components/onboarding/OnboardingDialog.vue'),
);
const UsernameDialog = defineAsyncComponent(() => import('@/components/social/UsernameDialog.vue'));
const TermsDialog = defineAsyncComponent(() => import('@/components/legal/TermsDialog.vue'));
const route = useRoute();
const { user } = useSession();
const onboarding = useOnboarding();
startRealtime();
</script>

<template>
  <RouterView v-if="route.meta.public" />
  <!-- Antes da primeira rota não se sabe se a página é pública: montar o menu aqui consultaria a
       API sem sessão e mandaria quem abriu um link público para a tela de entrar. -->
  <AppShell v-else-if="route.matched.length">
    <RouterView v-slot="{ Component, route: current }">
      <component
        :is="Component"
        :key="current.meta.viewKey ?? current.path"
        class="animate-fade-in"
      />
    </RouterView>
    <!-- Antes de tudo, inclusive do primeiro acesso: a conta precisa de um nome de usuário. -->
    <UsernameDialog v-if="user?.username_required" open required />
    <!-- Depois, os termos: contas antigas e versões novas aceitam antes de seguir. -->
    <TermsDialog v-else-if="user?.terms_required" />
    <!-- Primeiro acesso em janela sobre o site, com o fundo escurecido. -->
    <OnboardingDialog v-else-if="onboarding.open.value" />
  </AppShell>
  <ConfirmDialog />
  <ToastRegion />
</template>
