<script setup lang="ts">
import { ref } from 'vue';
import { privacyApi } from '@/api';
import { useAsync } from '@/composables/useAsync';
import { useSession } from '@/composables/useSession';
import { useToast } from '@/composables/useToast';
import { errorMessage } from '@/lib/http';
import HiddenReviews from '@/components/settings/HiddenReviews.vue';
import SettingSwitch from '@/components/settings/SettingSwitch.vue';
import AsyncState from '@/components/ui/AsyncState.vue';

const toast = useToast();
const { user } = useSession();
const settings = useAsync((signal) => privacyApi.get(signal));

// Salva na hora. A sessão guarda a preferência para os avisos de spoiler do site inteiro.
const saving = ref(false);
async function toggle(event: Event) {
  const input = event.target as HTMLInputElement;
  saving.value = true;
  try {
    const saved = await privacyApi.update({ show_spoilers: input.checked });
    settings.data.value = saved;
    if (user.value) user.value = { ...user.value, show_spoilers: saved.show_spoilers };
    toast.success(
      saved.show_spoilers ? 'Spoilers aparecem sem aviso.' : 'Spoilers voltam a ter aviso.',
    );
  } catch (error) {
    input.checked = !input.checked;
    toast.error(errorMessage(error));
  } finally {
    saving.value = false;
  }
}
</script>

<template>
  <div class="py-4">
    <AsyncState
      :loading="settings.loading.value && !settings.data.value"
      :error="settings.error.value"
      @retry="settings.reload"
    >
      <SettingSwitch
        v-if="settings.data.value"
        label="Mostrar spoilers sem aviso"
        hint="Resenhas, comentários e citações marcados como spoiler aparecem direto, sem o botão “mostrar”."
        :checked="settings.data.value.show_spoilers"
        :disabled="saving"
        @change="toggle"
      />
    </AsyncState>
    <HiddenReviews />
  </div>
</template>
