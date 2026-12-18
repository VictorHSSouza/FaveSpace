<script setup lang="ts">
import { computed } from 'vue';
import { moderationApi } from '@/api';
import { formatDate } from '@/lib/format';
import {
  contentTypeLabels,
  profileCategoryLabels,
  type Decision,
  type QueueItem,
} from '@/lib/moderation';
import BaseButton from '@/components/ui/BaseButton.vue';
import UserAvatar from '@/components/ui/UserAvatar.vue';

const props = defineProps<{ item: QueueItem }>();
const emit = defineEmits<{ decide: [decision: Decision] }>();

const open = computed(() => props.item.report.status === 'open');
const kindLabel = computed(() =>
  props.item.kind === 'content'
    ? contentTypeLabels[props.item.report.target_type]
    : props.item.kind === 'message'
      ? 'Mensagem'
      : 'Perfil',
);
const reporter = computed(() => props.item.report.user?.name ?? 'Conta excluída');
const statusLabel = { open: 'Aberta', resolved: 'Resolvida', dismissed: 'Dispensada' };

/** A pessoa denunciada (para suspender), quando se sabe quem é. */
const accused = computed(() => {
  const item = props.item;
  if (item.kind === 'profile') return item.report.reported_user;
  if (item.kind === 'message') {
    const message = item.report.context.find((line) => line.reported);
    return message?.sender_id ? { id: message.sender_id, name: message.sender_name ?? '' } : null;
  }
  return null;
});
const alreadySuspended = computed(
  () => props.item.kind === 'profile' && !!props.item.report.reported_user?.suspended_at,
);

function decide(decision: Decision) {
  emit('decide', decision);
}
function dismiss() {
  const { item } = props;
  decide({
    title: 'Dispensar a denúncia?',
    message: 'Nada muda no que foi denunciado. A denúncia sai da fila de abertas.',
    action: 'Dispensar',
    run: (reason) => {
      const body = { status: 'dismissed' as const, reason };
      if (item.kind === 'content') return moderationApi.decideContent(item.report.id, body);
      if (item.kind === 'message') return moderationApi.decideMessage(item.report.id, body);
      return moderationApi.decideProfile(item.report.id, body);
    },
  });
}
function hide() {
  const { item } = props;
  if (item.kind === 'profile') return;
  decide({
    title: item.kind === 'message' ? 'Esconder a mensagem?' : 'Esconder o conteúdo?',
    message: 'Ninguém mais vê o que foi denunciado. A denúncia fica resolvida.',
    action: 'Esconder',
    danger: true,
    run: (reason) => {
      const body = { status: 'resolved' as const, action: 'hide' as const, reason };
      return item.kind === 'content'
        ? moderationApi.decideContent(item.report.id, body)
        : moderationApi.decideMessage(item.report.id, body);
    },
  });
}
function fixProfile(action: 'remove_photo' | 'clear_bio' | 'none') {
  const { item } = props;
  if (item.kind !== 'profile') return;
  const copy = {
    remove_photo: [
      'Tirar a foto do perfil?',
      'A foto é apagada. A pessoa pode pôr outra.',
      'Tirar foto',
    ],
    clear_bio: ['Apagar a bio?', 'A bio fica vazia. A pessoa pode escrever outra.', 'Apagar bio'],
    none: ['Resolver sem mudar o perfil?', 'Use quando o problema já foi corrigido.', 'Resolver'],
  }[action];
  decide({
    title: copy[0],
    message: copy[1],
    action: copy[2],
    danger: action !== 'none',
    run: (reason) =>
      moderationApi.decideProfile(item.report.id, { status: 'resolved', action, reason }),
  });
}
function suspend() {
  const person = accused.value;
  if (!person) return;
  decide({
    title: `Suspender ${person.name}?`,
    message:
      'A conta sai do ar na hora e a pessoa não consegue entrar. A denúncia continua na fila: resolva ou dispense depois.',
    action: 'Suspender conta',
    danger: true,
    run: (reason) => moderationApi.suspend(person.id, reason),
  });
}
</script>

<template>
  <article class="flex flex-col gap-4 rounded-2xl border-2 border-line bg-canvas p-5">
    <header class="flex flex-wrap items-center gap-x-3 gap-y-1 text-sm">
      <span class="rounded-full bg-hover px-3 py-1 text-xs font-bold text-ink-strong">
        {{ kindLabel }}
      </span>
      <span class="text-muted"> por {{ reporter }} · {{ formatDate(item.created_at) }} </span>
      <span v-if="!open" class="ms-auto text-xs font-semibold text-muted">
        {{ statusLabel[item.report.status] }}
        <template v-if="item.report.resolved_at">
          em {{ formatDate(item.report.resolved_at) }}</template
        >
      </span>
    </header>

    <!-- Resenha ou comentário -->
    <template v-if="item.kind === 'content'">
      <p class="text-sm"><strong>Motivo:</strong> {{ item.report.reason }}</p>
      <blockquote
        v-if="item.report.target"
        class="line-clamp-6 border-l-4 border-line ps-4 text-sm whitespace-pre-line"
      >
        {{ item.report.target.review ?? item.report.target.body }}
      </blockquote>
      <p v-else class="text-sm text-muted">O conteúdo foi apagado.</p>
      <p v-if="item.report.target?.hidden_at" class="text-xs font-semibold text-muted">
        Escondido em {{ formatDate(item.report.target.hidden_at) }}
      </p>
    </template>

    <!-- Mensagem: só a cópia guardada, com as mensagens de antes -->
    <template v-else-if="item.kind === 'message'">
      <p class="text-sm"><strong>Motivo:</strong> {{ item.report.reason }}</p>
      <ol class="flex max-h-60 flex-col gap-1.5 overflow-y-auto rounded-xl bg-hover p-3 text-sm">
        <li
          v-for="line in item.report.context"
          :key="line.id"
          :class="line.reported ? 'rounded-lg bg-canvas p-2 ring-2 ring-red-500/60' : 'px-2'"
        >
          <strong>{{ line.sender_name ?? 'Conta excluída' }}:</strong>
          {{ line.body ?? '(apagada)' }}
        </li>
      </ol>
    </template>

    <!-- Perfil: como estava quando foi denunciado -->
    <template v-else>
      <p class="text-sm">
        <strong>{{ profileCategoryLabels[item.report.category] }}</strong>
        <template v-if="item.report.reason"> · {{ item.report.reason }}</template>
      </p>
      <div class="flex items-start gap-4 rounded-xl bg-hover p-4">
        <UserAvatar
          :name="item.report.snapshot.name"
          :src="item.report.snapshot.avatar"
          size="card"
        />
        <div class="flex min-w-0 flex-col gap-1 text-sm">
          <p class="font-bold text-ink-strong">{{ item.report.snapshot.name }}</p>
          <p v-if="item.report.snapshot.username" class="text-muted">
            @{{ item.report.snapshot.username }}
          </p>
          <p v-if="item.report.snapshot.bio" class="whitespace-pre-line">
            {{ item.report.snapshot.bio }}
          </p>
          <p class="text-xs text-muted">Como estava quando foi denunciado.</p>
        </div>
      </div>
      <p v-if="!item.report.reported_user" class="text-sm text-muted">A conta foi excluída.</p>
      <RouterLink
        v-else
        :to="{ name: 'profile', params: { id: item.report.reported_user.id } }"
        class="tap self-start text-sm font-medium text-accent hover:underline"
      >
        Ver o perfil agora
      </RouterLink>
      <p v-if="alreadySuspended" class="text-xs font-semibold text-muted">Conta suspensa.</p>
    </template>

    <footer v-if="open" class="flex flex-wrap gap-2 border-t border-line pt-4">
      <template v-if="item.kind === 'profile'">
        <BaseButton
          v-if="item.report.reported_user?.avatar"
          size="sm"
          variant="danger"
          @click="fixProfile('remove_photo')"
        >
          Tirar foto
        </BaseButton>
        <BaseButton
          v-if="item.report.reported_user?.bio"
          size="sm"
          variant="danger"
          @click="fixProfile('clear_bio')"
        >
          Apagar bio
        </BaseButton>
        <BaseButton size="sm" variant="outline" @click="fixProfile('none')">Resolver</BaseButton>
      </template>
      <BaseButton
        v-else-if="item.kind === 'message' || item.report.target"
        size="sm"
        variant="danger"
        @click="hide"
      >
        Esconder
      </BaseButton>
      <BaseButton size="sm" variant="outline" @click="dismiss">Dispensar</BaseButton>
      <BaseButton
        v-if="accused && !alreadySuspended"
        size="sm"
        variant="ghost"
        class="ms-auto"
        @click="suspend"
      >
        Suspender conta
      </BaseButton>
    </footer>
  </article>
</template>
