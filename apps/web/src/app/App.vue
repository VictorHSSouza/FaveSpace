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
  <a class="absolute -top-24 left-3 z-[200] rounded-lg bg-paper p-3 focus:top-3" href="#main"
    >Pular para o conteúdo</a
  ><RouterView />
  <div
    class="fixed bottom-6 left-1/2 z-[100] flex w-max max-w-[calc(100%-24px)] -translate-x-1/2 flex-col gap-2"
    aria-live="polite"
  >
    <div
      v-for="notice in notices"
      :key="notice.id"
      class="flex items-center gap-4 rounded-lg border bg-ink px-4 py-3 text-sm text-paper shadow-lg"
      :class="notice.error ? 'border-danger' : 'border-transparent'"
      :role="notice.error ? 'alert' : 'status'"
    >
      {{ notice.text
      }}<AppButton
        class="border-0 bg-transparent p-1 text-inherit hover:bg-paper/10"
        aria-label="Fechar mensagem"
        @click="dismiss(notice.id)"
        >×</AppButton
      >
    </div>
  </div>
</template>
