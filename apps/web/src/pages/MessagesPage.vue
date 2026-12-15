<script setup lang="ts">
import { computed, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import ConversationList from '@/components/messages/ConversationList.vue';
import MessageThread from '@/components/messages/MessageThread.vue';
import SendToDialog from '@/components/messages/SendToDialog.vue';
import AppIcon from '@/components/ui/AppIcon.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import IconButton from '@/components/ui/IconButton.vue';
import { useMessages } from '@/composables/useMessages';
import { useSession } from '@/composables/useSession';

const props = defineProps<{ id?: string }>();
const route = useRoute();
const router = useRouter();
const { refresh } = useMessages();
const { isVerified } = useSession();

const conversationId = computed(() => (props.id ? Number(props.id) : undefined));
// "Solicitações" fica na URL para voltar à mesma pasta; a conversa aberta continua aberta.
const folder = computed<'inbox' | 'requests'>({
  get: () => (route.query.pasta === 'solicitacoes' ? 'requests' : 'inbox'),
  set: (value) =>
    void router.replace({ query: value === 'requests' ? { pasta: 'solicitacoes' } : {} }),
});
const list = ref<InstanceType<typeof ConversationList>>();
const starting = ref(false);

function onChanged() {
  void refresh();
  void list.value?.reload();
}
</script>

<!--
  Página inteira, sem moldura nem rodapé: conversas de um lado e a conversa aberta do outro.
  Em telas menores, uma de cada vez.
-->
<template>
  <section class="grid h-full min-h-0 grid-cols-1 lg:grid-cols-[24rem_1fr]">
    <aside
      class="min-h-0 min-w-0 flex-col border-line lg:flex lg:border-e"
      :class="conversationId ? 'hidden' : 'flex'"
    >
      <header class="flex items-center justify-between gap-3 px-6 pt-6 pb-3">
        <h1 class="text-2xl font-bold text-ink-strong">Mensagens</h1>
        <IconButton
          icon="pencil"
          label="Nova mensagem"
          class="-me-2 disabled:opacity-50"
          :disabled="!isVerified"
          @click="starting = true"
        />
      </header>
      <ConversationList
        ref="list"
        v-model:folder="folder"
        class="flex-1"
        :active-id="conversationId"
      />
    </aside>
    <div class="min-h-0 min-w-0 flex-col lg:flex" :class="conversationId ? 'flex' : 'hidden'">
      <MessageThread
        v-if="conversationId"
        :key="conversationId"
        :conversation-id="conversationId"
        @changed="onChanged"
      />
      <div v-else class="m-auto flex max-w-sm flex-col items-center gap-4 p-8 text-center">
        <span class="grid size-24 place-items-center rounded-full border-2 border-ink">
          <AppIcon name="chat" class="size-11" />
        </span>
        <div>
          <h2 class="text-xl font-bold text-ink-strong">Suas mensagens</h2>
          <p class="mt-1 text-sm text-muted">
            Converse em particular e mande animes, personagens, resenhas e tier lists.
          </p>
        </div>
        <BaseButton :disabled="!isVerified" @click="starting = true">Nova mensagem</BaseButton>
      </div>
    </div>
    <SendToDialog :open="starting" @close="starting = false" />
  </section>
</template>
