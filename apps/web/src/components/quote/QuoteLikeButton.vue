<script setup lang="ts">
import { ref, watch } from 'vue';
import { characterApi } from '@/api';
import { useSession } from '@/composables/useSession';
import { useToast } from '@/composables/useToast';
import { errorMessage } from '@/lib/http';
import AppIcon from '@/components/ui/AppIcon.vue';

const props = defineProps<{ quoteId: number; count?: number; liked?: boolean }>();
const { isVerified } = useSession();
const toast = useToast();

// Otimista: muda na hora e volta se a API recusar.
const state = ref({ count: props.count ?? 0, liked: !!props.liked });
watch(
  () => [props.quoteId, props.count, props.liked] as const,
  () => (state.value = { count: props.count ?? 0, liked: !!props.liked }),
);
async function toggle() {
  const before = { ...state.value };
  const on = !before.liked;
  state.value = { liked: on, count: Math.max(0, before.count + (on ? 1 : -1)) };
  try {
    state.value.count = (await characterApi.likeQuote(props.quoteId, on)).likes_count;
  } catch (error) {
    state.value = before;
    toast.error(errorMessage(error));
  }
}
</script>

<!-- Curtir uma citação. Fica acima do link que cobre o card (z-10). -->
<template>
  <button
    type="button"
    class="relative z-10 inline-flex items-center gap-1.5 rounded-lg px-2 py-1 text-sm focus-ring transition-colors hover:bg-hover disabled:opacity-60"
    :class="state.liked ? 'text-accent' : 'text-muted hover:text-ink'"
    :aria-pressed="state.liked"
    :disabled="!isVerified"
    :title="isVerified ? undefined : 'Confirme seu e-mail para curtir'"
    @click.stop.prevent="toggle"
  >
    <AppIcon name="heart" :solid="state.liked" class="size-5" />
    <span class="tabular-nums">{{ state.count }}</span>
    <span class="sr-only">{{ state.liked ? 'Descurtir citação' : 'Curtir citação' }}</span>
  </button>
</template>
