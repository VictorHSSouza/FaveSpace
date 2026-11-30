<script setup lang="ts">
import { ref } from 'vue';
import type { SavedText } from './types';
import { canWrite } from '../auth/session';
import AppButton from '../../components/ui/AppButton.vue';
import ButtonLink from '../../components/ui/ButtonLink.vue';
defineProps<{ item: SavedText; busy: boolean }>();
defineEmits<{ remove: [id: number] }>();
const shown = ref(false);
</script>
<template>
  <article class="flex flex-col gap-5 border-b border-line py-5 hover:bg-subtle">
    <template v-if="item.target"
      ><AppButton
        v-if="item.target.contains_spoilers && !shown"
        class="text-xs"
        @click="shown = true"
        variant="ghost"
      >
        Mostrar texto com spoiler
      </AppButton>
      <p v-else class="wrap-anywhere whitespace-pre-wrap">{{ item.target.text }}</p>
      <ButtonLink
        v-if="item.type !== 'comment'"
        class="justify-start border-0 p-0 text-xs"
        :to="`/reviews/${item.type === 'franchise_review' ? 'franchise' : item.type === 'character_review' ? 'character' : 'anime'}/${item.target.id}`"
        variant="ghost"
        >Abrir review</ButtonLink
      ></template
    ><AppButton
      class="text-xs"
      :disabled="busy || !canWrite()"
      @click="$emit('remove', item.id)"
      variant="ghost"
    >
      Remover salvamento
    </AppButton>
  </article>
</template>
