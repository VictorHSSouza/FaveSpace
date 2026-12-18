<script setup lang="ts">
import { computed, onBeforeUnmount, watch } from 'vue';
import { accountApi } from '@/api';
import { useAction, useAsync } from '@/composables/useAsync';
import { useToast } from '@/composables/useToast';
import { formatDate } from '@/lib/format';
import SettingRow from '@/components/settings/SettingRow.vue';
import BaseButton from '@/components/ui/BaseButton.vue';

const toast = useToast();
const state = useAsync((signal) => accountApi.exportState(signal));
const ask = useAction(accountApi.requestExport);

async function request() {
  const next = await ask.run();
  if (next) {
    state.data.value = next;
    if (next.status === 'pending')
      toast.success('Preparando o arquivo. Avisamos por e-mail quando ficar pronto.');
  } else toast.error(ask.error.value);
}

// Enquanto prepara, confere de tempos em tempos para o botão de baixar aparecer sozinho.
let timer: ReturnType<typeof setInterval> | undefined;
watch(
  () => state.data.value?.status,
  (status) => {
    clearInterval(timer);
    if (status === 'pending') timer = setInterval(() => void state.reload(), 5000);
  },
);
onBeforeUnmount(() => clearInterval(timer));

const size = computed(() => {
  const bytes = state.data.value?.size ?? 0;
  return bytes >= 1024 * 1024
    ? `${(bytes / 1024 / 1024).toFixed(1).replace('.', ',')} MB`
    : `${Math.max(1, Math.round(bytes / 1024))} KB`;
});
const hint = computed(() => {
  const current = state.data.value;
  if (current?.status === 'ready')
    return `Pronto · ${size.value} · disponível até ${formatDate(current.expires_at)}.`;
  if (current?.status === 'pending') return 'Preparando o arquivo… pode sair desta tela.';
  if (current?.status === 'failed') return 'Não foi possível preparar o arquivo. Tente de novo.';
  if (current?.next_request_at)
    return `Outro arquivo a partir de ${formatDate(current.next_request_at)}.`;
  return 'Um arquivo .zip com sua biblioteca, resenhas, mensagens e o resto da conta.';
});
</script>

<template>
  <SettingRow title="Baixar meus dados" :hint="hint">
    <!-- Link comum: o navegador baixa o .zip com a sessão da conta. -->
    <a
      v-if="state.data.value?.status === 'ready'"
      :href="accountApi.exportDownloadUrl"
      download
      class="inline-flex items-center justify-center gap-2 rounded-lg border border-gray-800 bg-brand px-3 py-1.5 text-xs font-medium text-on-brand focus-ring transition duration-150 hover:bg-brand-hover"
    >
      Baixar arquivo
    </a>
    <BaseButton
      v-else
      size="sm"
      variant="outline"
      :loading="ask.pending.value || state.data.value?.status === 'pending'"
      :disabled="!state.data.value?.can_request"
      @click="request"
    >
      Preparar arquivo
    </BaseButton>
  </SettingRow>
</template>
