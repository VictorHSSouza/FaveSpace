<script setup lang="ts">
import { computed, ref } from 'vue';
import { privacyApi } from '@/api';
import type { User, Visibility } from '@/api/types';
import { useConfirm } from '@/composables/useConfirm';
import { useSession } from '@/composables/useSession';
import { useToast } from '@/composables/useToast';
import { audiences } from '@/lib/format';
import { errorMessage } from '@/lib/http';
import { privacyChoiceHidden, starterAudiences } from '@/lib/privacy';
import AppDialog from '@/components/ui/AppDialog.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import AudienceOptions from '@/components/settings/AudienceOptions.vue';

const props = defineProps<{ user: User }>();

const session = useSession();
const toast = useToast();
const { confirm } = useConfirm();
const hidden = privacyChoiceHidden(props.user.id);
const visible = computed(() => !hidden.value && props.user.default_visibility == null);

const open = ref(false);
const audience = ref<Visibility>();
const applyToExisting = ref(false);
const saving = ref(false);

async function save() {
  if (!audience.value) return;
  const seen =
    audience.value === 'private' ? 'só para você' : `para “${audiences[audience.value].label}”`;
  if (
    applyToExisting.value &&
    !(await confirm({
      title: 'Aplicar a tudo que você já tem?',
      message: `Sua biblioteca, seus personagens e suas resenhas passam a ser visíveis ${seen}, inclusive o que você deixou diferente.`,
      action: 'Aplicar a tudo',
    }))
  )
    return;
  saving.value = true;
  try {
    const saved = await privacyApi.update({
      default_visibility: audience.value,
      ...(applyToExisting.value && { apply_to_existing: true }),
    });
    open.value = false;
    toast.success(`Pronto: o que você adicionar fica visível ${seen}.`);
    if (session.user.value)
      session.user.value = {
        ...session.user.value,
        default_visibility: saved.default_visibility,
      };
  } catch (error) {
    toast.error(errorMessage(error));
  } finally {
    saving.value = false;
  }
}
</script>

<!-- Para quem já tinha conta e nunca escolheu quem vê o que salva. Some ao escolher ou em "Agora não". -->
<template>
  <section
    v-if="visible"
    aria-labelledby="privacy-choice-title"
    class="flex flex-col gap-4 rounded-2xl border-2 border-line p-5 md:flex-row md:items-center md:justify-between md:p-6"
  >
    <div class="flex flex-col gap-1">
      <h2 id="privacy-choice-title" class="text-xl font-bold">Quem pode ver o que você salva?</h2>
      <p class="text-sm text-muted">
        Enquanto você não escolher, os animes e personagens que adicionar ficam só para você.
      </p>
    </div>
    <div class="flex shrink-0 flex-wrap gap-2">
      <BaseButton @click="open = true">Escolher</BaseButton>
      <BaseButton variant="ghost" @click="hidden = true">Agora não</BaseButton>
    </div>

    <AppDialog
      :open="open"
      title="Quem pode ver o que você salva?"
      eyebrow="Privacidade"
      @close="open = false"
    >
      <form id="privacy-choice" class="flex flex-col gap-3" @submit.prevent="save">
        <p class="text-sm text-muted">
          Vale para o que você adicionar a partir de agora. Dá para mudar depois em Configurações,
          ou em cada item.
        </p>
        <AudienceOptions
          v-model="audience"
          name="privacy-choice"
          :allowed="starterAudiences(user.visibility)"
        />
        <label class="mt-2 flex items-start gap-3 text-sm">
          <input v-model="applyToExisting" type="checkbox" class="mt-0.5 accent-brand-600" />
          <span>
            Aplicar também ao que eu já tenho
            <span class="block text-muted"
              >Sem marcar, o que já está salvo continua como está.</span
            >
          </span>
        </label>
      </form>
      <template #footer>
        <div class="flex justify-end gap-2">
          <BaseButton variant="ghost" @click="open = false">Cancelar</BaseButton>
          <BaseButton type="submit" form="privacy-choice" :loading="saving" :disabled="!audience">
            Salvar
          </BaseButton>
        </div>
      </template>
    </AppDialog>
  </section>
</template>
