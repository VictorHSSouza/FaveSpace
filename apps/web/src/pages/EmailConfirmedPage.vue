<script setup lang="ts">
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import { useSession } from '@/composables/useSession';
import BaseButton from '@/components/ui/BaseButton.vue';
import AuthLayout from '@/components/layout/AuthLayout.vue';

// Aberta pela API depois do clique no e-mail: /email-confirmado?status=ok|trocado|em-uso|expirado
const route = useRoute();
const { isAuthenticated } = useSession();
const copy = computed(() => {
  switch (route.query.status) {
    case 'ok':
      return {
        title: 'E-mail confirmado!',
        subtitle: 'Agora é só voltar ao FaveSpace e começar.',
      };
    case 'trocado':
      return {
        title: 'E-mail trocado!',
        subtitle: 'Sua conta já usa o endereço novo. O antigo recebeu um aviso da troca.',
      };
    case 'em-uso':
      return {
        title: 'Este e-mail já tem conta',
        subtitle:
          'Outra conta passou a usar esse endereço antes da confirmação. Seu e-mail continua o mesmo.',
      };
    default:
      return {
        title: 'Este link não vale mais',
        subtitle:
          'Ele pode ter expirado ou sido trocado por um mais novo. Entre na sua conta e peça outro.',
      };
  }
});
</script>

<template>
  <AuthLayout :title="copy.title" :subtitle="copy.subtitle">
    <BaseButton :to="isAuthenticated ? '/' : '/entrar'" class="w-full">
      {{ isAuthenticated ? 'Ir para o FaveSpace' : 'Entrar' }}
    </BaseButton>
  </AuthLayout>
</template>
