<script setup lang="ts">
import { computed, ref } from 'vue';
import { profileApi } from '@/api';
import type { AppNotification } from '@/api/types';
import { useSession } from '@/composables/useSession';
import { useToast } from '@/composables/useToast';
import { timeAgo, workTitle } from '@/lib/format';
import { errorMessage } from '@/lib/http';
import { textNotice } from '@/lib/spoiler';
import { describeNotification, followerNames, isSystemNotification } from '@/lib/notifications';
import AppIcon from '@/components/ui/AppIcon.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import CoverImage from '@/components/ui/CoverImage.vue';
import { icons, type IconName } from '@/components/ui/icons';
import UserAvatar from '@/components/ui/UserAvatar.vue';
import FollowButton from './FollowButton.vue';

/** `items`: um aviso, ou os seguidores novos do mesmo dia (ver `groupFollowers`). */
const props = defineProps<{ items: AppNotification[]; compact?: boolean }>();
/** `open`: a pessoa clicou para ir ao destino (marca como lida). */
const emit = defineEmits<{ open: [item: AppNotification] }>();

const { user } = useSession();
const item = computed(() => props.items[0]!);
const grouped = computed(() => props.items.length > 1);
const view = computed(() =>
  grouped.value
    ? {
        text: 'começaram a seguir você',
        to: { name: 'connections', query: { aba: 'seguidores' } },
      }
    : describeNotification(item.value, user.value?.id),
);
const name = computed(
  () => (grouped.value ? followerNames(props.items) : item.value.actor?.name) ?? 'Alguém',
);
// Comentário na resenha de um anime que a pessoa escondeu.
const hiddenExcerpt = computed(
  () =>
    !!textNotice(
      { ownerId: item.value.target?.owner_id, franchiseId: item.value.target?.franchise_id },
      user.value,
    ),
);
const unread = computed(() => !item.value.read_at);
// Aviso do sistema: sem pessoa, mostra a capa (estreia) ou o ícone (conquista) e a frase sozinha.
const system = computed(() => isSystemNotification(item.value));

const achievementIcon = computed<IconName>(() => {
  const icon = item.value.achievement?.icon ?? '';
  return icon in icons ? (icon as IconName) : 'trophy';
});

const open = () => props.items.forEach((each) => emit('open', each));

// Seguidor novo: seguir de volta sem sair da lista.
const followed = ref<Partial<NonNullable<AppNotification['follow_state']>>>();
const follower = computed(() => {
  const { actor, follow_state: state } = item.value;
  if (grouped.value || !actor || !state) return null;
  // Já seguia antes: não há o que fazer aqui.
  if (!followed.value && state.viewer_follows) return null;
  return { ...actor, ...state, ...followed.value, follows_viewer: true };
});

// Pedido para seguir: aceitar ou recusar sem sair da lista.
const toast = useToast();
const decided = ref<'accepted' | 'declined'>();
const deciding = ref(false);
async function decide(decision: 'accepted' | 'declined') {
  const id = item.value.follow_request_id;
  if (!id) return;
  deciding.value = true;
  try {
    await profileApi.decide(id, decision);
    decided.value = decision;
    open();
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
    <span
      v-if="item.kind === 'achievement'"
      class="grid size-9 shrink-0 place-items-center rounded-full bg-brand text-black"
    >
      <AppIcon :name="achievementIcon" class="size-5" />
    </span>
    <CoverImage
      v-else-if="system"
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
          @click="open"
        >
          <strong v-if="!system" class="font-bold">{{ name }}</strong>
          {{ view.text }}
        </RouterLink>
        <template v-else>
          <strong v-if="!system" class="font-bold">{{ name }}</strong>
          {{ view.text }}
        </template>
      </p>
      <p v-if="item.excerpt" class="mt-0.5 line-clamp-2 text-sm text-muted">
        {{ hiddenExcerpt ? 'Comentário escondido.' : `“${item.excerpt}”` }}
      </p>
      <p class="mt-0.5 text-xs text-muted">{{ timeAgo(item.created_at) }}</p>

      <div v-if="follower" class="relative z-10 mt-2 w-fit">
        <FollowButton :profile="follower" size="sm" @changed="followed = $event" />
      </div>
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
