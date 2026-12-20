<script setup lang="ts">
import { computed, reactive, ref } from 'vue';
import { challengeAdminApi } from '@/api';
import type { Challenge, ChallengeStatus } from '@/api/types';
import { useAction, useAsync } from '@/composables/useAsync';
import { useConfirm } from '@/composables/useConfirm';
import { useToast } from '@/composables/useToast';
import { formatDate, plural } from '@/lib/format';
import { errorMessage } from '@/lib/http';
import { challengeFormat } from '@/lib/challenges';
import AdminHeader from '@/components/admin/AdminHeader.vue';
import AdminTabs from '@/components/admin/AdminTabs.vue';
import AdminNav from '@/components/layout/AdminNav.vue';
import ActionMenu, { type ActionItem } from '@/components/ui/ActionMenu.vue';
import AppDialog from '@/components/ui/AppDialog.vue';
import AsyncState from '@/components/ui/AsyncState.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import EditorFooter from '@/components/ui/EditorFooter.vue';
import FormAlert from '@/components/ui/FormAlert.vue';
import PaginationBar from '@/components/ui/PaginationBar.vue';

const { confirm } = useConfirm();
const toast = useToast();
type Tab = 'suggested' | 'active' | 'closed' | 'rejected';
const tab = ref<Tab>('suggested');
const page = ref(1);
const list = useAsync((signal) => challengeAdminApi.list(tab.value, page.value, signal), {
  watch: [tab, page],
});
const suggestions = useAsync(
  async (signal) => (await challengeAdminApi.list('suggested', 1, signal)).meta.total,
);
const tabs = computed(() => [
  { value: 'suggested' as const, label: 'Sugestões', count: suggestions.data.value },
  { value: 'active' as const, label: 'Abertos' },
  { value: 'closed' as const, label: 'Encerrados' },
  { value: 'rejected' as const, label: 'Recusados' },
]);
function switchTab(value: Tab) {
  tab.value = value;
  page.value = 1;
  changed.clear();
  gone.clear();
}

// Mudanças feitas aqui sobrepõem a lista carregada (useAsync é raso).
const changed = reactive(new Map<number, Challenge>());
const gone = reactive(new Set<number>());
const items = computed(() =>
  (list.data.value?.data ?? [])
    .filter((item) => !gone.has(item.id))
    .map((item) => changed.get(item.id) ?? item),
);

const busy = reactive(new Set<number>());
async function update(challenge: Challenge, body: Partial<Challenge>, message: string) {
  busy.add(challenge.id);
  try {
    const updated = await challengeAdminApi.update(challenge.id, body);
    if (body.status && body.status !== tab.value) gone.add(challenge.id);
    else changed.set(challenge.id, updated);
    if (challenge.status === 'suggested' || body.status === 'suggested') void suggestions.reload();
    toast.success(message);
    return true;
  } catch (error) {
    toast.error(errorMessage(error));
    return false;
  } finally {
    busy.delete(challenge.id);
  }
}
async function close(challenge: Challenge) {
  const ok = await confirm({
    title: 'Encerrar agora?',
    message: `“${challenge.title}” para de receber votos e o resultado sai para quem votou.`,
    action: 'Encerrar',
  });
  if (ok) await update(challenge, { status: 'closed' }, statusMessages.closed);
}
async function remove(challenge: Challenge) {
  const ok = await confirm({
    title: 'Apagar desafio?',
    message: `“${challenge.title}” e todos os votos serão apagados. Não dá para desfazer.`,
    action: 'Apagar',
    danger: true,
  });
  if (!ok) return;
  busy.add(challenge.id);
  try {
    await challengeAdminApi.remove(challenge.id);
    gone.add(challenge.id);
    if (challenge.status === 'suggested') void suggestions.reload();
    toast.info('Desafio apagado.');
  } catch (error) {
    toast.error(errorMessage(error));
  } finally {
    busy.delete(challenge.id);
  }
}
const statusMessages: Record<ChallengeStatus, string> = {
  suggested: 'Voltou para sugestões.',
  active: 'Desafio aberto para votos.',
  closed: 'Desafio encerrado.',
  rejected: 'Sugestão recusada.',
};
function actions(challenge: Challenge): ActionItem[] {
  const items: ActionItem[] = [{ label: 'Editar', icon: 'pencil', run: () => edit(challenge) }];
  if (challenge.status === 'active') {
    items.push(
      {
        label: challenge.featured ? 'Tirar do destaque' : 'Destacar',
        icon: 'star',
        run: () =>
          update(
            challenge,
            { featured: !challenge.featured },
            challenge.featured ? 'Saiu do destaque.' : 'Agora em destaque.',
          ),
      },
      { label: 'Encerrar agora…', icon: 'flag', run: () => close(challenge) },
    );
  }
  if (challenge.status === 'closed')
    items.push({
      label: 'Reabrir',
      icon: 'flag',
      run: () => update(challenge, { status: 'active' }, statusMessages.active),
    });
  items.push({ label: 'Apagar…', icon: 'trash', danger: true, run: () => remove(challenge) });
  return items;
}

// Janela de criar e editar.
const editorOpen = ref(false);
const editing = ref<Challenge | null>(null);
const form = reactive({ title: '', description: '', group_size: 1, featured: false });
function open(challenge: Challenge | null = null) {
  editing.value = challenge;
  Object.assign(form, {
    title: challenge?.title ?? '',
    description: challenge?.description ?? '',
    group_size: challenge?.group_size ?? 1,
    featured: challenge?.featured ?? false,
  });
  save.error.value = '';
  editorOpen.value = true;
}
const edit = (challenge: Challenge) => open(challenge);
const save = useAction(async () => {
  const body = {
    title: form.title.trim(),
    description: form.description.trim() || null,
    group_size: form.group_size,
    featured: form.featured,
  };
  if (editing.value) {
    changed.set(editing.value.id, await challengeAdminApi.update(editing.value.id, body));
    toast.success('Desafio atualizado.');
  } else {
    await challengeAdminApi.create(body);
    toast.success('Desafio publicado.');
    if (tab.value === 'active') void list.reload();
  }
  editorOpen.value = false;
});

// Recusar com o motivo, que vai no aviso para quem sugeriu.
const reasons = [
  'Já existe um desafio parecido.',
  'Foge das regras do site.',
  'O título ficou pouco claro.',
  'Outro motivo',
];
const rejecting = ref<Challenge | null>(null);
const rejection = reactive({ reason: reasons[0]!, detail: '' });
const rejectError = ref('');
function askReject(challenge: Challenge) {
  rejecting.value = challenge;
  Object.assign(rejection, { reason: reasons[0], detail: '' });
  rejectError.value = '';
}
const other = computed(() => rejection.reason === reasons.at(-1));
async function reject() {
  const detail = rejection.detail.trim();
  if (other.value && !detail) {
    rejectError.value = 'Escreva o motivo para quem sugeriu.';
    return;
  }
  const reason = other.value ? detail : [rejection.reason, detail].filter(Boolean).join(' ');
  const challenge = rejecting.value!;
  if (
    await update(
      challenge,
      { status: 'rejected', rejection_reason: reason },
      statusMessages.rejected,
    )
  )
    rejecting.value = null;
}
</script>

<template>
  <section class="flex flex-col page-x py-8 md:py-10">
    <AdminNav />
    <AdminHeader
      title="Desafios"
      subtitle="Aprove sugestões, publique desafios oficiais e cuide dos que estão abertos."
    >
      <BaseButton icon="plus" @click="open()">Novo desafio</BaseButton>
    </AdminHeader>

    <div class="flex flex-col gap-4 border-t border-line pt-6">
      <div class="flex flex-wrap items-center justify-between gap-3">
        <AdminTabs
          :model-value="tab"
          :tabs="tabs"
          label="Situação"
          @update:model-value="switchTab"
        />
        <p v-if="list.data.value" class="text-sm text-muted tabular-nums" aria-live="polite">
          {{ plural(list.data.value.meta.total - gone.size, 'desafio', 'desafios') }}
        </p>
      </div>

      <AsyncState
        :id="`panel-${tab}`"
        role="tabpanel"
        :aria-labelledby="`tab-${tab}`"
        :loading="list.loading.value && !list.data.value"
        :error="list.error.value"
        :empty="!items.length"
        empty-text="Nada por aqui."
        @retry="list.reload"
      >
        <!-- Tabela no computador; cartões no celular. -->
        <div
          class="hidden border-b border-line pb-2 text-xs font-semibold text-muted md:grid md:grid-cols-[minmax(0,1fr)_6rem_11rem_15rem] md:gap-4"
          aria-hidden="true"
        >
          <span>Desafio</span>
          <span>Votos</span>
          <span>{{
            tab === 'suggested' || tab === 'rejected' ? 'Sugerido por' : 'Criado em'
          }}</span>
          <span class="text-end">Ações</span>
        </div>
        <ul class="flex flex-col gap-3 md:gap-0">
          <li
            v-for="challenge in items"
            :key="challenge.id"
            class="flex flex-col gap-3 max-md:card max-md:p-4 md:grid md:grid-cols-[minmax(0,1fr)_6rem_11rem_15rem] md:items-center md:gap-4 md:border-b md:border-line md:py-3"
            :class="(tab === 'active' || tab === 'closed') && 'max-md:flex-row max-md:items-start'"
          >
            <div class="flex min-w-0 flex-1 flex-col gap-1">
              <p
                class="flex flex-wrap items-center gap-2 text-xs font-bold tracking-widest text-accent uppercase"
              >
                {{ challengeFormat(challenge) }}
                <span
                  v-if="challenge.featured"
                  class="rounded-full bg-brand/15 px-2 py-0.5 tracking-normal text-ink normal-case"
                >
                  ★ destaque
                </span>
              </p>
              <RouterLink
                :to="{ name: 'challenge', params: { slug: challenge.slug } }"
                class="font-bold hover:text-accent"
              >
                {{ challenge.title }}
              </RouterLink>
              <p v-if="challenge.description" class="line-clamp-2 text-sm text-muted">
                {{ challenge.description }}
              </p>
              <p v-if="challenge.rejection_reason" class="text-sm text-muted">
                <span class="font-semibold text-ink">Motivo:</span>
                {{ challenge.rejection_reason }}
              </p>
              <p class="text-xs text-muted md:hidden">
                {{ plural(challenge.entries_count ?? 0, 'voto', 'votos') }} · criado em
                {{ formatDate(challenge.created_at) }}
                <template v-if="challenge.suggested_by">
                  · sugerido por {{ challenge.suggested_by.name }}
                </template>
              </p>
            </div>
            <span class="hidden text-sm text-muted tabular-nums md:block">
              {{ challenge.entries_count ?? 0 }}
            </span>
            <span class="hidden truncate text-sm text-muted md:block">
              <template v-if="tab === 'suggested' || tab === 'rejected'">
                {{ challenge.suggested_by?.name ?? '—' }}
              </template>
              <template v-else>{{ formatDate(challenge.created_at) }}</template>
            </span>
            <div class="flex items-center justify-end gap-2">
              <template v-if="challenge.status === 'suggested'">
                <BaseButton
                  size="sm"
                  variant="ghost"
                  :disabled="busy.has(challenge.id)"
                  @click="edit(challenge)"
                >
                  Editar
                </BaseButton>
                <BaseButton
                  size="sm"
                  variant="outline"
                  :disabled="busy.has(challenge.id)"
                  @click="askReject(challenge)"
                >
                  Recusar…
                </BaseButton>
                <BaseButton
                  size="sm"
                  :loading="busy.has(challenge.id)"
                  @click="update(challenge, { status: 'active' }, statusMessages.active)"
                >
                  Aprovar
                </BaseButton>
              </template>
              <template v-else>
                <BaseButton
                  v-if="challenge.status === 'rejected'"
                  size="sm"
                  variant="outline"
                  :loading="busy.has(challenge.id)"
                  @click="update(challenge, { status: 'active' }, statusMessages.active)"
                >
                  Aprovar
                </BaseButton>
                <ActionMenu
                  :items="actions(challenge)"
                  :label="`Ações do desafio ${challenge.title}`"
                  :loading="busy.has(challenge.id)"
                />
              </template>
            </div>
          </li>
        </ul>
      </AsyncState>
      <PaginationBar
        v-if="list.data.value"
        :page="list.data.value.meta.current_page"
        :last-page="list.data.value.meta.last_page"
        @change="page = $event"
      />
    </div>

    <AppDialog
      :open="editorOpen"
      :title="editing ? 'Editar desafio' : 'Novo desafio'"
      @close="editorOpen = false"
    >
      <form class="flex flex-col gap-5" @submit.prevent="save.run()">
        <div class="flex flex-col gap-2">
          <label for="challenge-title" class="text-sm text-muted">Título</label>
          <input
            id="challenge-title"
            v-model="form.title"
            required
            minlength="3"
            maxlength="120"
            class="field-quiet"
            placeholder="ex.: Melhor mentor"
          />
        </div>
        <div class="flex flex-col gap-2">
          <label for="challenge-description" class="text-sm text-muted">
            Descrição (opcional)
          </label>
          <textarea
            id="challenge-description"
            v-model="form.description"
            rows="2"
            maxlength="500"
            class="field-quiet resize-y"
          />
        </div>
        <div class="grid gap-5 sm:grid-cols-2">
          <div class="flex flex-col gap-2">
            <label for="challenge-size" class="text-sm text-muted">Cada escolha tem</label>
            <select
              id="challenge-size"
              v-model="form.group_size"
              class="field-quiet cursor-pointer dark:[&>option]:bg-canvas"
            >
              <option :value="1">1 personagem</option>
              <option :value="2">Dupla / casal</option>
              <option :value="3">Trio</option>
            </select>
          </div>
          <label class="flex items-center gap-3 self-end py-2 text-sm">
            <input v-model="form.featured" type="checkbox" class="size-4 accent-brand-500" />
            Em destaque
          </label>
        </div>
        <EditorFooter
          :saving="save.pending.value"
          :error="save.error.value"
          @cancel="editorOpen = false"
        />
      </form>
    </AppDialog>

    <AppDialog
      :open="!!rejecting"
      :title="rejecting ? `Recusar “${rejecting.title}”?` : ''"
      @close="rejecting = null"
    >
      <form class="flex flex-col gap-5" @submit.prevent="reject">
        <div class="flex flex-col gap-2">
          <label for="reject-reason" class="text-sm text-muted">
            Motivo, que vai no aviso para quem sugeriu
          </label>
          <select
            id="reject-reason"
            v-model="rejection.reason"
            class="field-quiet cursor-pointer dark:[&>option]:bg-canvas"
          >
            <option v-for="reason in reasons" :key="reason" :value="reason">{{ reason }}</option>
          </select>
        </div>
        <div class="flex flex-col gap-2">
          <label for="reject-detail" class="text-sm text-muted">
            {{ other ? 'Escreva o motivo' : 'Detalhe (opcional)' }}
          </label>
          <textarea
            id="reject-detail"
            v-model="rejection.detail"
            rows="3"
            maxlength="240"
            class="field-quiet resize-y"
            placeholder="Uma frase gentil explicando…"
          />
        </div>
        <FormAlert v-if="rejectError">{{ rejectError }}</FormAlert>
        <div class="flex justify-end gap-2">
          <BaseButton variant="ghost" @click="rejecting = null">Cancelar</BaseButton>
          <BaseButton
            type="submit"
            variant="danger"
            :loading="!!rejecting && busy.has(rejecting.id)"
          >
            Recusar
          </BaseButton>
        </div>
      </form>
    </AppDialog>
  </section>
</template>
