<script setup lang="ts">
import { ref } from 'vue';
import { useRouter } from 'vue-router';
import { messageApi } from '@/api';
import { useSession } from '@/composables/useSession';
import { useToast } from '@/composables/useToast';
import { messageError } from '@/lib/messages';
import BaseButton from '@/components/ui/BaseButton.vue';

const props = defineProps<{ userId: number }>();
const router = useRouter();
const toast = useToast();
const { isVerified } = useSession();
const opening = ref(false);

/** Abre a conversa que já existe ou cria uma; a API diz se a pessoa não aceita mensagens. */
async function open() {
  opening.value = true;
  try {
    const conversation = await messageApi.open(props.userId);
    await router.push({ name: 'conversation', params: { id: conversation.id } });
  } catch (reason) {
    toast.error(messageError(reason));
  } finally {
    opening.value = false;
  }
}
</script>

<template>
  <BaseButton
    variant="outline"
    icon="chat"
    :loading="opening"
    :disabled="!isVerified"
    @click="open"
  >
    Mensagem
  </BaseButton>
</template>
