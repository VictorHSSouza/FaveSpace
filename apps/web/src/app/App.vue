<script setup lang="ts">
import AppButton from '../components/ui/AppButton.vue';
import { onMounted, onUnmounted } from 'vue';
import { router } from './router';
import { currentUser, clearSession } from '../features/auth/session';
import { notices, dismiss, notify } from '../lib/feedback';
function expired() {
  const user = currentUser.value;
  const redirect = router.currentRoute.value.fullPath;
  clearSession();
  if (user) {
    notify('Sua sessão foi encerrada. Entre novamente.', true);
    void router.replace({ path: '/entrar', query: { redirect } });
  }
}
onMounted(() => window.addEventListener('favespace:session-expired', expired));
onUnmounted(() => window.removeEventListener('favespace:session-expired', expired));
</script>
<template>
  <a class="skip-link" href="#main">Pular para o conteúdo</a><RouterView />
  <div class="toasts" aria-live="polite">
    <div
      v-for="notice in notices"
      :key="notice.id"
      :class="['toast', { error: notice.error }]"
      :role="notice.error ? 'alert' : 'status'"
    >
      {{ notice.text
      }}<AppButton aria-label="Fechar mensagem" @click="dismiss(notice.id)">×</AppButton>
    </div>
  </div>
</template>
