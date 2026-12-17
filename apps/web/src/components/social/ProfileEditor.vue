<script setup lang="ts">
import { reactive, ref, watch } from 'vue';
import { profileApi } from '@/api';
import type { Profile } from '@/api/types';
import { useAction } from '@/composables/useAsync';
import AppDialog from '@/components/ui/AppDialog.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import UserAvatar from '@/components/ui/UserAvatar.vue';
import AvatarDialog from '@/components/social/AvatarDialog.vue';
import EditorFooter from '@/components/ui/EditorFooter.vue';
import ReviewField from '@/components/ui/ReviewField.vue';

const props = defineProps<{ open: boolean; profile: Profile }>();
const emit = defineEmits<{
  close: [];
  saved: [profile: Profile];
  avatar: [avatar: string | null];
}>();
// A foto salva na hora, numa janela própria; nome e bio continuam no "Salvar" deste editor.
const choosingPhoto = ref(false);

const form = reactive({ name: '', bio: '' });
watch(
  () => props.open,
  (open) => {
    if (!open) return;
    form.name = props.profile.name;
    form.bio = props.profile.bio ?? '';
  },
  { immediate: true },
);

const save = useAction(
  async () =>
    (
      await profileApi.update({
        name: form.name.trim(),
        bio: form.bio.trim() || null,
      })
    ).data,
);

async function submit() {
  const profile = await save.run();
  if (profile) emit('saved', profile);
}

const errorOf = (field: string) => save.fields.value[field]?.[0];
</script>

<template>
  <AppDialog :open="open" title="Editar perfil" eyebrow="Seu perfil" @close="emit('close')">
    <form class="flex flex-col gap-7" novalidate @submit.prevent="submit">
      <!-- Cartão de quem está editando: foto, @usuário e o nome como vai ficar; a foto troca daqui. -->
      <div class="flex flex-col gap-2">
        <div class="flex flex-wrap items-center gap-4 rounded-2xl bg-hover p-4">
          <button
            type="button"
            class="shrink-0 rounded-3xl focus-ring"
            :aria-label="profile.avatar ? 'Trocar foto de perfil' : 'Adicionar foto de perfil'"
            @click="choosingPhoto = true"
          >
            <UserAvatar :name="form.name || profile.name" :src="profile.avatar" size="card" />
          </button>
          <div class="min-w-0 flex-1">
            <p class="font-bold break-all text-ink-strong">
              {{ profile.username ? `@${profile.username}` : form.name || profile.name }}
            </p>
            <p v-if="profile.username" class="text-sm break-words text-muted">
              {{ form.name || profile.name }}
            </p>
          </div>
          <BaseButton size="sm" class="max-sm:w-full" @click="choosingPhoto = true">
            {{ profile.avatar ? 'Mudar foto' : 'Adicionar foto' }}
          </BaseButton>
        </div>
        <p class="text-xs text-muted">
          Para trocar o nome de usuário, vá em
          <RouterLink
            :to="{ name: 'account-settings' }"
            class="tap text-accent hover:underline"
            @click="emit('close')"
          >
            Configurações › Conta
          </RouterLink>
        </p>
      </div>
      <div class="flex flex-col gap-2">
        <label for="profile-name" class="text-sm text-muted">Nome</label>
        <input
          id="profile-name"
          v-model="form.name"
          class="field-quiet"
          autocomplete="name"
          required
        />
        <p v-if="errorOf('name')" class="text-xs text-red-600 dark:text-red-400">
          {{ errorOf('name') }}
        </p>
      </div>
      <ReviewField
        id="profile-bio"
        v-model="form.bio"
        label="Bio"
        :max="500"
        placeholder="Conte o que você gosta de assistir…"
        :error="errorOf('bio')"
      />
      <EditorFooter
        :saving="save.pending.value"
        :error="save.error.value"
        @cancel="emit('close')"
      />
    </form>
  </AppDialog>
  <AvatarDialog
    :open="choosingPhoto"
    :name="profile.name"
    :current="profile.avatar"
    @close="choosingPhoto = false"
    @changed="emit('avatar', $event)"
  />
</template>
