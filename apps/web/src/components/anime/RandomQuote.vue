<script setup lang="ts">
import { onMounted, onScopeDispose, ref, shallowRef } from 'vue';
import { characterApi } from '@/api';
import type { Quote } from '@/api/types';
import { ApiError, errorMessage } from '@/lib/http';
import BaseButton from '@/components/ui/BaseButton.vue';
import QuoteCard from '@/components/anime/QuoteCard.vue';

const quote = shallowRef<Quote | null>(null);
const loading = ref(true);
const error = ref('');
const notice = ref('');
const coolingDown = ref(false);
const controller = new AbortController();
let cooldown: ReturnType<typeof setTimeout> | undefined;

async function draw() {
  if (loading.value || coolingDown.value) return;
  loading.value = true;
  error.value = '';
  notice.value = '';
  try {
    const next = await characterApi.randomQuote(controller.signal);
    if (next && next.id === quote.value?.id) {
      notice.value = 'O sorteio retornou a mesma citação.';
    } else if (next || !quote.value) {
      quote.value = next;
    } else {
      notice.value = 'Nenhuma outra citação disponível.';
    }
  } catch (reason) {
    if (controller.signal.aborted) return;
    error.value = errorMessage(reason);
    if (reason instanceof ApiError && reason.status === 429 && reason.retryAfter > 0) {
      coolingDown.value = true;
      cooldown = setTimeout(() => (coolingDown.value = false), reason.retryAfter * 1000);
    }
  } finally {
    loading.value = false;
  }
}

onMounted(() => {
  loading.value = false;
  void draw();
});
onScopeDispose(() => {
  controller.abort();
  clearTimeout(cooldown);
});
</script>

<template>
  <div class="flex flex-col items-start gap-3">
    <QuoteCard v-if="quote" :key="quote.id" class="w-full" :quote="quote" />
    <p v-if="error || notice || !quote" role="status" class="text-sm text-muted">
      {{
        error ||
        notice ||
        (loading ? 'Carregando citação…' : 'Nenhuma citação em português sem spoiler disponível.')
      }}
    </p>
    <BaseButton
      v-if="quote || error"
      variant="outline"
      :disabled="loading || coolingDown"
      @click="draw"
    >
      {{ quote ? 'Outra citação' : 'Tentar novamente' }}
    </BaseButton>
  </div>
</template>
