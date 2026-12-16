<script setup lang="ts">
import { profileApi } from '@/api';
import type { Profile } from '@/api/types';
import { useAction } from '@/composables/useAsync';
import { useToast } from '@/composables/useToast';
import BaseButton from '@/components/ui/BaseButton.vue';

/** Sininho de quem eu sigo: avisa quando a pessoa publica uma resenha ou conclui um anime. */
const props = defineProps<{ profile: Pick<Profile, 'id' | 'name' | 'viewer_notify_activity'> }>();
const emit = defineEmits<{ changed: [on: boolean] }>();
const toast = useToast();

const toggle = useAction(async () => {
  const on = !props.profile.viewer_notify_activity;
  await profileApi.notifyActivity(props.profile.id, on);
  if (on)
    toast.success(
      `Você será avisado das resenhas e dos animes que ${props.profile.name} concluir.`,
    );
  else toast.info(`Avisos de ${props.profile.name} desligados.`);
  emit('changed', on);
});

async function run() {
  await toggle.run();
  if (toggle.error.value) toast.error(toggle.error.value);
}
</script>

<template>
  <BaseButton
    variant="outline"
    icon="bell"
    :class="profile.viewer_notify_activity && 'bg-brand/30 text-accent'"
    :loading="toggle.pending.value"
    :aria-pressed="Boolean(profile.viewer_notify_activity)"
    title="Resenhas novas e animes concluídos, no máximo um aviso a cada 6 horas"
    @click="run"
  >
    {{ profile.viewer_notify_activity ? 'Avisos ligados' : 'Avisar novidades' }}
  </BaseButton>
</template>
