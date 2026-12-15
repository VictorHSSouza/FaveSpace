<script setup lang="ts">
import { ref } from 'vue';
import type { AttachmentInput } from '@/api/types';
import BaseButton from '@/components/ui/BaseButton.vue';
import ShareDialog from './ShareDialog.vue';

withDefaults(defineProps<{ attachment: AttachmentInput; itemName: string; size?: 'sm' | 'md' }>(), {
  size: 'md',
});
const open = ref(false);
</script>

<template>
  <BaseButton variant="outline" icon="share" :size="size" @click="open = true">
    Compartilhar
  </BaseButton>
  <ShareDialog :open="open" :attachment="attachment" :item-name="itemName" @close="open = false" />
</template>
