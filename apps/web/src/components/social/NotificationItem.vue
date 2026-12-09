<script setup lang="ts">
import { computed, ref } from 'vue';
import { profileApi } from '@/api';
import type { AppNotification } from '@/api/types';
import { useSession } from '@/composables/useSession';
import { useToast } from '@/composables/useToast';
import { timeAgo, workTitle } from '@/lib/format';
import { errorMessage } from '@/lib/http';
import { describeNotification, isSystemNotification } from '@/lib/notifications';
import BaseButton from '@/components/ui/BaseButton.vue';
import CoverImage from '@/components/ui/CoverImage.vue';
import UserAvatar from '@/components/ui/UserAvatar.vue';

const props = defineProps<{ item: AppNotification; compact?: boolean }>();
/** `open`: a pessoa clicou para ir ao destino (marca como lida). */
const emit = defineEmits<{ open: [item: AppNotification] }>();

const { user } = useSession();
const view = computed(() => describeNotification(props.item, user.value?.id));
const unread = computed(() => !props.item.read_at);
// Aviso do sistema (estreia): sem pessoa, mostra a capa da temporada e a frase sozinha.
const system = computed(() => isSystemNotification(props.item));

// Pedido para seguir: aceitar ou recusar sem sair da lista.
const toast = useToast();
const decided = ref<'accepted' | 'declined'>();
const deciding = ref(false);
async function decide(decision: 'accepted' | 'declined') {
  const id = props.item.follow_request_id;
  if (!id) return;
  deciding.value = true;
  try {
    await profileApi.decide(id, decision);
    decided.value = decision;
    emit('open', props.item);
  } catch (error) {
    toast.error(errorMessage(error));
  } finally {
    deciding.value = false;
  }
}
</script>

<!-- Uma notificação: avatar, "Fulano curtiu sua resenha", trecho e quando. A linha toda é link. -->
<template>
  <li
    class="group relative flex gap-3 rounded-lg transition-colors hover:bg-hover"
    :class="compact ? 'p-2' : 'p-3'"
  >
    <CoverImage
      v-if="system"
      :src="item.anime?.image"
      :alt="item.anime ? workTitle(item.anime) : ''"
      class="h-12 w-9 shrink-0 rounded-md"
    />
    <UserAvatar v-else :name="item.actor?.name ?? '?'" :src="item.actor?.avatar" size="sm" />
    <div class="min-w-0 flex-1">
      <p class="text-sm leading-snug">
        <RouterLink
          v-if="view.to"
          :to="view.to"
          class="after:absolute after:inset-0 after:rounded-[inherit] focus:outline-none"
          @click="emit('open', item)"
        >
          <strong v-if="!system" class="font-bold">{{ item.actor?.name ?? 'Alguém' }}</strong>
          {{ view.text }}
        </RouterLink>
        <template v-else>
          <strong v-if="!system" class="font-bold">{{ item.actor?.name ?? 'Alguém' }}</strong>
          {{ view.text }}
        </template>
      </p>
      <p v-if="item.excerpt" class="mt-0.5 line-clamp-2 text-sm text-muted">“{{ item.excerpt }}”</p>
      <p class="mt-0.5 text-xs text-muted">{{ timeAgo(item.created_at) }}</p>

      <div
        v-if="item.kind === 'follow_requested' && item.follow_request_id"
        class="relative z-10 mt-2 flex items-center gap-2"
      >
        <p v-if="decided" class="text-xs font-semibold text-accent">
          {{ decided === 'accepted' ? 'Pedido aceito.' : 'Pedido recusado.' }}
        </p>
        <template v-else>
          <BaseButton size="sm" :loading="deciding" @click="decide('accepted')">Aceitar</BaseButton>
          <BaseButton size="sm" variant="ghost" :disabled="deciding" @click="decide('declined')">
            Recusar
          </BaseButton>
        </template>
      </div>
    </div>
    <span
      v-if="unread"
      class="mt-1.5 size-2.5 shrink-0 rounded-full bg-accent"
      aria-label="Não lida"
      role="img"
    />
    <span
      class="pointer-events-none absolute inset-0 rounded-[inherit] ring-brand-strong ring-inset group-focus-within:ring-2"
      aria-hidden="true"
    />
  </li>
</template>
