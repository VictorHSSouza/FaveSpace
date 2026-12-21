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
const TermsDialog = defineAsyncComponent(() => import('@/components/legal/TermsDialog.vue'));
const VerifyEmailScreen = defineAsyncComponent(
  () => import('@/components/auth/VerifyEmailScreen.vue'),
);
const route = useRoute();
const { user } = useSession();
const onboarding = useOnboarding();
startRealtime();
</script>

<template>
  <RouterView v-if="route.meta.public" />
  <!-- Sem e-mail confirmado, o site todo é a tela de confirmação. -->
  <VerifyEmailScreen v-else-if="user && !user.email_verified_at" />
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
    <!-- Antes do primeiro acesso, os termos: contas antigas e versões novas aceitam antes de seguir. -->
    <TermsDialog v-if="user?.terms_required" />
    <!-- Primeiro acesso em janela sobre o site, com o fundo escurecido. -->
    <OnboardingDialog v-else-if="onboarding.open.value" />
  </AppShell>
  <ConfirmDialog />
  <ToastRegion />
</template>
