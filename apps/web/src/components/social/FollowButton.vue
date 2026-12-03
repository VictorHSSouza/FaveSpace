<script setup lang="ts">
import { computed } from 'vue';
import { profileApi } from '@/api';
import type { Profile } from '@/api/types';
import { useAction } from '@/composables/useAsync';
import { useSession } from '@/composables/useSession';
import { useToast } from '@/composables/useToast';
import BaseButton from '@/components/ui/BaseButton.vue';

type FollowState = Pick<Profile, 'viewer_follows' | 'viewer_follow_requested'>;

const props = withDefaults(
  defineProps<{
    profile: Pick<Profile, 'id' | 'name' | 'visibility' | 'follows_viewer'> & FollowState;
    size?: 'sm' | 'md';
  }>(),
  { size: 'md' },
);
/** Novo estado, para a tela atualizar a pessoa sem recarregar a lista. */
const emit = defineEmits<{ changed: [state: FollowState] }>();
const session = useSession();
const toast = useToast();

// Perfil público segue na hora; privado gera um pedido (a API nunca duplica o pedido).
// Com o pedido pendente, o botão vira "Solicitado" e clicar nele cancela o pedido.
const follow = useAction(async () => {
  const { id, name, viewer_follows, viewer_follow_requested } = props.profile;
  if (viewer_follows || viewer_follow_requested) {
    await profileApi.unfollow(id);
    toast.info(viewer_follows ? `Você deixou de seguir ${name}.` : 'Pedido cancelado.');
    emit('changed', { viewer_follows: false, viewer_follow_requested: false });
    return;
  }
  const { data } = await profileApi.follow(id);
  const following = data.status === 'following';
  if (following) toast.success(`Agora você segue ${name}.`);
  else toast.info(`Pedido enviado. ${name} precisa aprovar.`);
  emit('changed', { viewer_follows: following, viewer_follow_requested: !following });
});

const active = computed(
  () => props.profile.viewer_follows || props.profile.viewer_follow_requested,
);
const label = computed(() => {
  if (props.profile.viewer_follows) return 'Seguindo';
  if (props.profile.viewer_follow_requested) return 'Solicitado';
  return props.profile.follows_viewer ? 'Seguir de volta' : 'Seguir';
});
const hint = computed(() => {
  if (props.profile.viewer_follows) return 'Deixar de seguir';
  if (props.profile.viewer_follow_requested) return 'Cancelar pedido';
  return props.profile.visibility === 'public' ? undefined : 'Este perfil aprova quem pode seguir';
});

async function run() {
  await follow.run();
  if (follow.error.value) toast.error(follow.error.value);
}
</script>

<template>
  <BaseButton
    :variant="active ? 'outline' : 'primary'"
    :size="size"
    :loading="follow.pending.value"
    :disabled="!session.isVerified.value"
    :title="hint"
    @click="run"
  >
    {{ label }}
  </BaseButton>
</template>
