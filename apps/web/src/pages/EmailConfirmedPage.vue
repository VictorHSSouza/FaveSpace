<script setup lang="ts">
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import { useSession } from '@/composables/useSession';
import BaseButton from '@/components/ui/BaseButton.vue';
import AuthLayout from '@/components/layout/AuthLayout.vue';

// Aberta pela API depois do clique no e-mail: /email-confirmado?status=ok|expirado
const route = useRoute();
const { isAuthenticated } = useSession();
const ok = computed(() => route.query.status === 'ok');
const copy = computed(() =>
  ok.value
    ? {
        title: 'E-mail confirmado!',
        subtitle: 'Agora você já pode salvar notas, escrever resenhas e favoritar.',
      }
    : {
        title: 'Este link não vale mais',
        subtitle: isAuthenticated.value
          ? 'Ele pode ter expirado. Volte para o site e toque em “Reenviar e-mail”, no aviso do topo.'
          : 'Ele pode ter expirado. Entre na sua conta e toque em “Reenviar e-mail”, no aviso do topo.',
      },
);
</script>

<template>
  <AuthLayout :title="copy.title" :subtitle="copy.subtitle">
    <BaseButton :to="isAuthenticated ? '/' : '/entrar'" class="w-full">
      {{ isAuthenticated ? 'Ir para o FaveSpace' : 'Entrar' }}
    </BaseButton>
  </AuthLayout>
</template>
