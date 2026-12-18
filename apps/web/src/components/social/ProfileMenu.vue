<script setup lang="ts">
import { computed, ref } from 'vue';
import { profileApi } from '@/api';
import type { Profile } from '@/api/types';
import { useConfirm } from '@/composables/useConfirm';
import { useSession } from '@/composables/useSession';
import { useToast } from '@/composables/useToast';
import { errorMessage } from '@/lib/http';
import ActionMenu, { type ActionItem } from '@/components/ui/ActionMenu.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import ProfileReportDialog from './ProfileReportDialog.vue';

/** Ações menos usadas no perfil de outra pessoa: avisos de novidades, denúncia e bloqueio. */
const props = defineProps<{ profile: Profile }>();
/** O bloqueio muda o que o perfil mostra: quem usa recarrega. */
const emit = defineEmits<{ changed: [] }>();

const toast = useToast();
const { confirm } = useConfirm();
const { isVerified } = useSession();
const busy = ref(false);
const reporting = ref(false);

async function run(action: () => Promise<unknown>, message: string) {
  busy.value = true;
  try {
    await action();
    toast.success(message);
    emit('changed');
  } catch (error) {
    toast.error(errorMessage(error));
  } finally {
    busy.value = false;
  }
}

function toggleNews() {
  const { id, name, viewer_notify_activity: on } = props.profile;
  return run(
    () => profileApi.notifyActivity(id, !on),
    on
      ? `Avisos de ${name} desligados.`
      : `Você será avisado das resenhas e dos animes que ${name} concluir.`,
  );
}

async function block() {
  const { id, name } = props.profile;
  const ok = await confirm({
    title: `Bloquear ${name}?`,
    message:
      'Vocês deixam de se seguir, de ver as publicações um do outro e de trocar mensagens. A pessoa não é avisada, e você pode desbloquear quando quiser.',
    action: 'Bloquear',
    danger: true,
  });
  if (ok) await run(() => profileApi.block(id), `Você bloqueou ${name}.`);
}
const unblock = () =>
  run(() => profileApi.unblock(props.profile.id), `Você desbloqueou ${props.profile.name}.`);

const items = computed<ActionItem[]>(() => {
  const { viewer_follows, viewer_notify_activity: news } = props.profile;
  return [
    // Só para quem eu sigo.
    ...(viewer_follows && news !== undefined
      ? [
          {
            label: news ? 'Desligar avisos de novidades' : 'Avisar novidades',
            icon: 'bell' as const,
            run: toggleNews,
          },
        ]
      : []),
    {
      label: 'Denunciar',
      icon: 'flag' as const,
      disabled: !isVerified.value,
      run: () => {
        reporting.value = true;
      },
    },
    {
      label: 'Bloquear',
      icon: 'block' as const,
      danger: true,
      disabled: !isVerified.value,
      run: block,
    },
  ];
});
</script>

<template>
  <BaseButton
    v-if="profile.viewer_blocked"
    variant="outline"
    :loading="busy"
    :disabled="!isVerified"
    @click="unblock"
  >
    Desbloquear
  </BaseButton>
  <ActionMenu
    v-else
    bordered
    :items="items"
    :label="`Mais opções de ${profile.name}`"
    :loading="busy"
  />
  <ProfileReportDialog
    :open="reporting"
    :user-id="profile.id"
    :name="profile.name"
    @close="reporting = false"
  />
</template>
