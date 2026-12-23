<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { useRouter } from 'vue-router';
import { messageApi, profileApi } from '@/api';
import type { AttachmentInput, PersonSummary } from '@/api/types';
import { useSession } from '@/composables/useSession';
import { useToast } from '@/composables/useToast';
import { messageError } from '@/lib/messages';
import { shareRoute } from '@/lib/share';
import AppDialog from '@/components/ui/AppDialog.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import SearchField from '@/components/ui/SearchField.vue';
import UserAvatar from '@/components/ui/UserAvatar.vue';
import ShareLinks from './ShareLinks.vue';

/** Sem `attachment` é "Nova mensagem": só escolhe a pessoa e abre a conversa. */
const props = defineProps<{
  open: boolean;
  attachment?: AttachmentInput;
  itemName?: string;
  /** Só o chat, quando a tela já oferece o próprio link (a minha tier list). */
  chatOnly?: boolean;
  /** Aviso acima de tudo, quando quem receber ainda não consegue abrir. */
  warning?: string;
}>();
const emit = defineEmits<{ close: [] }>();
const router = useRouter();
const toast = useToast();
const { user, isVerified } = useSession();
const url = computed(() =>
  props.attachment && !props.chatOnly
    ? new URL(router.resolve(shareRoute(props.attachment)).href, window.location.origin).href
    : '',
);

const query = ref('');
const note = ref('');
const recent = ref<PersonSummary[]>([]);
const found = ref<PersonSummary[]>([]);
const searching = ref(false);
const sendingTo = ref<number | null>(null);
let controller: AbortController | undefined;

const people = computed(() => (query.value ? found.value : recent.value));

watch(
  () => props.open,
  async (open) => {
    if (!open) return;
    query.value = '';
    note.value = '';
    if (!isVerified.value) return;
    try {
      // Quem já conversa com você aparece primeiro.
      const page = await messageApi.conversations('inbox', null);
      recent.value = page.data.flatMap((item) =>
        item.other && !item.other.deleted && item.can_send ? [item.other] : [],
      );
    } catch {
      recent.value = [];
    }
  },
);

watch(query, async (value) => {
  controller?.abort();
  if (!value) return;
  const current = (controller = new AbortController());
  searching.value = true;
  try {
    const page = await profileApi.search(value, 1, current.signal);
    if (current === controller)
      found.value = page.data.filter((person) => person.id !== user.value?.id).slice(0, 8);
  } catch {
    if (current === controller) found.value = [];
  } finally {
    if (current === controller) searching.value = false;
  }
});

async function sendTo(person: PersonSummary) {
  sendingTo.value = person.id;
  try {
    const conversation = await messageApi.open(person.id);
    if (!props.attachment) {
      emit('close');
      await router.push({ name: 'conversation', params: { id: conversation.id } });
      return;
    }
    const body = note.value.trim();
    await messageApi.send(conversation.id, {
      attachment: props.attachment,
      ...(body ? { body } : {}),
    });
    emit('close');
    toast.success(`Enviado para ${person.name}.`, {
      label: 'Abrir conversa',
      run: () => void router.push({ name: 'conversation', params: { id: conversation.id } }),
    });
  } catch (reason) {
    toast.error(messageError(reason));
  } finally {
    sendingTo.value = null;
  }
}
</script>

<!-- Compartilhar um item do site: pelo chat, com um recado opcional, ou levando o link para fora. -->
<template>
  <AppDialog
    :open="open"
    :title="itemName ?? 'Nova mensagem'"
    :eyebrow="attachment && (chatOnly ? 'Compartilhar via chat' : 'Compartilhar')"
    @close="emit('close')"
  >
    <p v-if="warning" class="mb-4 rounded-lg bg-hover px-3 py-2 text-sm">{{ warning }}</p>
    <p v-if="!isVerified" class="text-sm text-muted">Confirme seu e-mail para enviar pelo chat.</p>
    <div v-else class="flex flex-col gap-4">
      <SearchField v-model="query" placeholder="Buscar pessoa por nome ou @usuário" :delay="300" />
      <label v-if="attachment" class="flex flex-col gap-2 text-sm">
        <span class="font-semibold">Recado (opcional)</span>
        <input
          v-model="note"
          maxlength="2000"
          class="rounded-lg border-2 border-line bg-canvas px-3 py-2 focus-ring"
          placeholder="Você precisa ver isso!"
        />
      </label>
      <p v-if="!query && !recent.length" class="text-sm text-muted">
        {{ attachment ? 'Busque alguém para compartilhar.' : 'Busque alguém para conversar.' }}
      </p>
      <p v-else-if="query && !searching && !found.length" class="text-sm text-muted">
        Ninguém encontrado.
      </p>
      <ul class="flex max-h-72 flex-col overflow-y-auto">
        <li v-for="person in people" :key="person.id" class="flex items-center gap-3 py-2">
          <UserAvatar :name="person.name" :src="person.avatar" size="sm" />
          <span class="min-w-0 flex-1">
            <span class="block truncate font-semibold">{{ person.name }}</span>
            <span v-if="person.username" class="block truncate text-sm text-muted">
              @{{ person.username }}
            </span>
          </span>
          <BaseButton
            size="sm"
            :loading="sendingTo === person.id"
            :disabled="sendingTo !== null && sendingTo !== person.id"
            @click="sendTo(person)"
          >
            {{ attachment ? 'Enviar' : 'Conversar' }}
          </BaseButton>
        </li>
      </ul>
    </div>
    <div v-if="url" class="border-t border-line pt-5">
      <ShareLinks :url="url" :text="`${itemName} no FaveSpace`" />
      <p class="mt-3 text-xs text-muted">
        O link pede login: só abre para quem tem conta e pode ver este conteúdo.
      </p>
    </div>
  </AppDialog>
</template>
