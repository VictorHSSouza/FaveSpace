<script setup lang="ts">
import { computed, ref } from 'vue';
import { useRouter } from 'vue-router';
import { legalApi } from '@/api';
import { useAction } from '@/composables/useAsync';
import { useLegal } from '@/composables/useLegal';
import { useSession } from '@/composables/useSession';
import { formatDate } from '@/lib/format';
import AppDialog from '@/components/ui/AppDialog.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import FormAlert from '@/components/ui/FormAlert.vue';

/** Contas antigas e termos novos: o site só segue com o aceite (ou saindo da conta). */
const router = useRouter();
const { user, logout } = useSession();
const legal = useLegal();
const agreed = ref(false);
// Quem já aceitou alguma versão vê "atualizamos"; quem nunca aceitou, o convite.
const updated = computed(() => !!user.value?.terms_version);

const accept = useAction(async () => {
  if (!legal.value) return;
  await legalApi.accept(legal.value.version);
  if (user.value)
    user.value = { ...user.value, terms_required: false, terms_version: legal.value.version };
});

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
    open
    persistent
    :title="updated ? 'Atualizamos nossos termos' : 'Termos de uso e privacidade'"
    class="max-w-md"
  >
    <template #actions><span /></template>
    <form class="flex flex-col gap-5" @submit.prevent="accept.run()">
      <p class="text-sm text-muted">
        <template v-if="updated">
          Os Termos de uso e a Política de privacidade mudaram
          <template v-if="legal"> em {{ formatDate(legal.updated_at, 'long') }}</template
          >. Leia o que mudou e aceite para continuar.
        </template>
        <template v-else>
          Para continuar usando o FaveSpace, leia e aceite os Termos de uso e a Política de
          privacidade.
        </template>
      </p>
      <div class="flex flex-col gap-2 text-sm font-medium">
        <RouterLink
          :to="{ name: 'legal-terms' }"
          target="_blank"
          class="tap text-accent underline underline-offset-4"
        >
          Ler os Termos de uso
        </RouterLink>
        <RouterLink
          :to="{ name: 'legal-privacy' }"
          target="_blank"
          class="tap text-accent underline underline-offset-4"
        >
          Ler a Política de privacidade
        </RouterLink>
      </div>
      <label class="flex items-start gap-3 text-sm">
        <input v-model="agreed" type="checkbox" class="mt-0.5 accent-brand-600" />
        <span>
          Tenho {{ legal?.minimum_age ?? 13 }} anos ou mais e aceito os Termos de uso e a Política
          de privacidade.
        </span>
      </label>
      <FormAlert v-if="accept.error.value">{{ accept.error.value }}</FormAlert>
      <div class="flex flex-wrap justify-end gap-2">
        <BaseButton variant="ghost" :loading="leaving" @click="signOut">Sair da conta</BaseButton>
        <BaseButton type="submit" :disabled="!agreed || !legal" :loading="accept.pending.value">
          Aceitar e continuar
        </BaseButton>
      </div>
    </form>
  </AppDialog>
</template>
