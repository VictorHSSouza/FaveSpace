<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { useRouter } from 'vue-router';
import { usernameApi } from '@/api';
import type { UsernameState } from '@/api/types';
import { useAction, useAsync } from '@/composables/useAsync';
import { useSession } from '@/composables/useSession';
import { formatDate } from '@/lib/format';
import AppDialog from '@/components/ui/AppDialog.vue';
import AsyncState from '@/components/ui/AsyncState.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import FormAlert from '@/components/ui/FormAlert.vue';
import UsernameField from './UsernameField.vue';

/** `required`: conta sem nome de usuário. A janela só sai com a escolha ou saindo da conta. */
const props = defineProps<{ open: boolean; required?: boolean }>();
const emit = defineEmits<{ close: []; saved: [state: UsernameState] }>();
const router = useRouter();
const { user, logout } = useSession();

const username = ref('');
const state = useAsync(
  (signal) => (props.open ? usernameApi.show(signal) : Promise.resolve(undefined)),
  { watch: [() => props.open] },
);
watch(state.data, (value) => {
  if (value) username.value = value.username ?? value.suggestion ?? '';
});
const current = computed(() => state.data.value?.username ?? null);
const waiting = computed(() => state.data.value?.next_change_at ?? null);

const save = useAction(async () => (await usernameApi.save(username.value)).data);
watch(username, () => {
  save.error.value = '';
  save.fields.value = {};
});
async function submit() {
  const saved = await save.run();
  if (!saved) return;
  if (user.value)
    user.value = { ...user.value, username: saved.username, username_required: false };
  emit('saved', saved);
}

const leaving = ref(false);
async function signOut() {
  leaving.value = true;
  try {
    await logout();
  } finally {
    leaving.value = false;
    await router.push({ name: 'auth' });
  }
}
</script>

<template>
  <AppDialog
    :open="open"
    :persistent="required"
    :title="required ? 'Escolha seu nome de usuário' : 'Trocar nome de usuário'"
    class="max-w-md"
    @close="emit('close')"
  >
    <template v-if="required" #actions><span /></template>
    <AsyncState
      :loading="state.loading.value && !state.data.value"
      :error="state.error.value"
      @retry="state.reload"
    >
      <form
        v-if="open && state.data.value"
        class="flex flex-col gap-5"
        novalidate
        @submit.prevent="submit"
      >
        <p class="text-sm text-muted">
          <template v-if="required">
            É como as outras pessoas encontram e reconhecem você no FaveSpace. Ele é só seu, e dá
            para trocar depois nas configurações.
          </template>
          <template v-else-if="waiting">
            Você poderá escolher outro nome em {{ formatDate(waiting, 'long') }}. Até lá, só dá para
            voltar ao nome anterior.
          </template>
          <template v-else>
            Depois de trocar, o próximo nome só pode ser escolhido em 30 dias. Nesse tempo,
            <strong class="text-ink">@{{ current }}</strong> fica guardado para você.
          </template>
        </p>
        <UsernameField
          id="username"
          v-model="username"
          :current="current"
          :errors="save.fields.value.username"
          :submitting="save.pending.value"
        />
        <FormAlert v-if="save.error.value && !save.fields.value.username">
          {{ save.error.value }}
        </FormAlert>
        <div class="flex justify-end gap-2">
          <BaseButton v-if="!required" variant="ghost" @click="emit('close')">Cancelar</BaseButton>
          <BaseButton v-else variant="ghost" :loading="leaving" @click="signOut">
            Sair da conta
          </BaseButton>
          <BaseButton
            type="submit"
            :loading="save.pending.value"
            :disabled="!username || username === current"
          >
            {{ required ? 'Continuar' : 'Trocar' }}
          </BaseButton>
        </div>
      </form>
    </AsyncState>
    <!-- Se a consulta falhar, ainda dá para sair da conta. -->
    <div v-if="required && state.error.value" class="flex justify-end">
      <BaseButton variant="ghost" :loading="leaving" @click="signOut">Sair da conta</BaseButton>
    </div>
  </AppDialog>
</template>
