<script setup lang="ts">
import type { LegalSummary } from '@/api/types';

defineProps<{ legal: LegalSummary | null }>();
</script>

<!-- Sem e-mail configurado, o contato é pelo próprio site. -->
<template>
  <p v-if="legal?.contact_email">
    Fale com a {{ legal.responsible }} pelo e-mail
    <a :href="`mailto:${legal.contact_email}`">{{ legal.contact_email }}</a>.
  </p>
  <p v-else>
    Por enquanto, fale com a {{ legal?.responsible ?? 'Equipe FaveSpace' }} pelo botão “Denunciar”,
    no perfil, nas resenhas, nos comentários ou nas mensagens.
  </p>
</template>
