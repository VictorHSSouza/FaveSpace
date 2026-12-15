<script setup lang="ts">
import { ref } from 'vue';
import { authApi } from '@/api';
import { useAction } from '@/composables/useAsync';
import { useSession } from '@/composables/useSession';
import AppIcon from '@/components/ui/AppIcon.vue';

const { isVerified, isAuthenticated } = useSession();
const sent = ref(false);
const resend = useAction(authApi.resendVerification);

async function send() {
  if ((await resend.run()) !== undefined) sent.value = true;
}
</script>

<!-- Escritas na API exigem e-mail verificado. -->
<template>
  <div
    v-if="isAuthenticated && !isVerified"
    class="flex flex-wrap items-center gap-x-4 gap-y-2 border-b border-amber-500/30 bg-amber-500/10 page-x py-3 text-sm"
    role="status"
  >
    <AppIcon name="mail" class="size-5 text-amber-600 dark:text-amber-400" />
    <p class="flex-1">Confirme seu e-mail para salvar notas, resenhas e favoritos.</p>
    <button
      v-if="!sent"
      type="button"
      class="tap font-semibold text-accent underline-offset-4 hover:underline disabled:opacity-60"
      :disabled="resend.pending.value"
      @click="send"
    >
      Reenviar e-mail
    </button>
    <span v-else class="font-semibold text-accent">E-mail enviado!</span>
    <span v-if="resend.error.value" class="w-full text-red-600 dark:text-red-400">{{
      resend.error.value
    }}</span>
  </div>
</template>
