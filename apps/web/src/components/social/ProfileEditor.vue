<script setup lang="ts">
import { reactive, watch } from 'vue';
import { profileApi } from '@/api';
import type { Profile } from '@/api/types';
import { useAction } from '@/composables/useAsync';
import AppDialog from '@/components/ui/AppDialog.vue';
import EditorFooter from '@/components/ui/EditorFooter.vue';
import ReviewField from '@/components/ui/ReviewField.vue';

const props = defineProps<{ open: boolean; profile: Profile }>();
const emit = defineEmits<{ close: []; saved: [profile: Profile] }>();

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
</template>
