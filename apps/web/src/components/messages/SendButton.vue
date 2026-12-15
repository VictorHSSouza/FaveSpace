<script setup lang="ts">
import { ref } from 'vue';
import type { AttachmentInput } from '@/api/types';
import { useSession } from '@/composables/useSession';
import BaseButton from '@/components/ui/BaseButton.vue';
import SendToDialog from './SendToDialog.vue';

withDefaults(defineProps<{ attachment: AttachmentInput; itemName: string; size?: 'sm' | 'md' }>(), {
  size: 'md',
});
const { isVerified } = useSession();
const open = ref(false);
</script>

<template>
  <BaseButton
    variant="outline"
    icon="chat"
    :size="size"
    :disabled="!isVerified"
    @click="open = true"
  >
    Enviar
  </BaseButton>
  <SendToDialog :open="open" :attachment="attachment" :item-name="itemName" @close="open = false" />
</template>
