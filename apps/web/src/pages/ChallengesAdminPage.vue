<script setup lang="ts">
import { reactive, ref } from 'vue';
import { challengeAdminApi } from '@/api';
import type { Challenge, ChallengeStatus } from '@/api/types';
import { useAsync } from '@/composables/useAsync';
import { useConfirm } from '@/composables/useConfirm';
import { useToast } from '@/composables/useToast';
import { formatDate, plural } from '@/lib/format';
import { errorMessage } from '@/lib/http';
import { challengeFormat } from '@/lib/challenges';
import AppTabs from '@/components/ui/AppTabs.vue';
import AsyncState from '@/components/ui/AsyncState.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import AdminNav from '@/components/layout/AdminNav.vue';
import PageHero from '@/components/ui/PageHero.vue';
import PaginationBar from '@/components/ui/PaginationBar.vue';

const { confirm } = useConfirm();
const toast = useToast();
type Tab = 'suggested' | 'active' | 'closed' | 'rejected';
const tabs = [
  { value: 'suggested' as const, label: 'Sugestões' },
  { value: 'active' as const, label: 'Abertos' },
  { value: 'closed' as const, label: 'Encerrados' },
  { value: 'rejected' as const, label: 'Rejeitados' },
];
const tab = ref<Tab>('suggested');
const page = ref(1);
const list = useAsync((signal) => challengeAdminApi.list(tab.value, page.value, signal), {
  watch: [tab, page],
});

// Mudanças feitas aqui sobrepõem a lista carregada (useAsync é raso).
const changed = reactive(new Map<number, Challenge>());
const gone = reactive(new Set<number>());
const items = () =>
  (list.data.value?.data ?? [])
    .filter((item) => !gone.has(item.id))
    .map((item) => changed.get(item.id) ?? item);

const busy = reactive(new Set<number>());
async function update(challenge: Challenge, body: Partial<Challenge>, message: string) {
  busy.add(challenge.id);
  try {
    const updated = await challengeAdminApi.update(challenge.id, body);
    if (body.status && body.status !== tab.value) gone.add(challenge.id);
    else changed.set(challenge.id, updated);
    toast.success(message);
  } catch (error) {
    toast.error(errorMessage(error));
  } finally {
    busy.delete(challenge.id);
  }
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
    toast.info('Desafio apagado.');
  } catch (error) {
    toast.error(errorMessage(error));
  } finally {
    busy.delete(challenge.id);
  }
}

// Novo desafio oficial.
const form = reactive({ title: '', description: '', group_size: 1, featured: false });
const creating = ref(false);
async function create() {
  creating.value = true;
  try {
    await challengeAdminApi.create({
      title: form.title.trim(),
      description: form.description.trim() || null,
      group_size: form.group_size,
      featured: form.featured,
    });
    Object.assign(form, { title: '', description: '', group_size: 1, featured: false });
    toast.success('Desafio publicado.');
    if (tab.value === 'active') void list.reload();
  } catch (error) {
    toast.error(errorMessage(error));
  } finally {
    creating.value = false;
  }
}
const statusMessages: Record<ChallengeStatus, string> = {
  suggested: 'Voltou para sugestões.',
  active: 'Desafio aberto para votos.',
  closed: 'Desafio encerrado.',
  rejected: 'Sugestão rejeitada.',
};
</script>

<template>
  <section class="flex flex-col divide-y divide-line page-x py-8 md:py-10">
    <AdminNav />
    <PageHero
      class="pt-8"
      eyebrow="Administração"
      title="Desafios"
      subtitle="Aprove sugestões, publique desafios oficiais, destaque os da vez e encerre os antigos."
    />

    <form class="flex max-w-3xl flex-col gap-4 py-8" @submit.prevent="create">
      <h2 class="text-xl font-bold">Novo desafio</h2>
      <div class="grid gap-4 sm:grid-cols-[1fr_auto]">
        <input
          v-model="form.title"
          required
          minlength="3"
          maxlength="120"
          class="rounded-lg border-2 border-line bg-canvas p-3 focus-ring"
          placeholder="Título (ex.: Melhor mentor)"
          aria-label="Título"
        />
        <select
          v-model="form.group_size"
          class="rounded-lg border-2 border-line bg-canvas p-3 focus-ring"
          aria-label="Personagens por escolha"
        >
          <option :value="1">1 personagem</option>
          <option :value="2">Dupla / casal</option>
          <option :value="3">Trio</option>
        </select>
      </div>
      <textarea
        v-model="form.description"
        rows="2"
        maxlength="500"
        class="rounded-lg border-2 border-line bg-canvas p-3 focus-ring"
        placeholder="Descrição (opcional)"
        aria-label="Descrição"
      />
      <div class="flex items-center justify-between gap-4">
        <label class="flex items-center gap-2 text-sm">
          <input v-model="form.featured" type="checkbox" class="accent-brand-600" /> Em destaque
        </label>
        <BaseButton type="submit" icon="plus" :loading="creating">Publicar</BaseButton>
      </div>
    </form>

    <div class="flex flex-col gap-6 py-8">
      <AppTabs v-model="tab" :tabs="tabs" @update:model-value="page = 1" />
      <AsyncState
        :id="`panel-${tab}`"
        role="tabpanel"
        :aria-labelledby="`tab-${tab}`"
        :loading="list.loading.value && !list.data.value"
        :error="list.error.value"
        :empty="!items().length"
        empty-text="Nada por aqui."
        @retry="list.reload"
      >
        <ul class="flex flex-col divide-y divide-line">
          <li
            v-for="challenge in items()"
            :key="challenge.id"
            class="flex flex-col gap-3 py-5 sm:flex-row sm:items-start sm:justify-between"
          >
            <div class="min-w-0">
              <p class="text-xs font-bold tracking-widest text-accent uppercase">
                {{ challengeFormat(challenge) }}
                <span v-if="challenge.featured" class="ms-2 text-ink">★ destaque</span>
              </p>
              <RouterLink
                :to="{ name: 'challenge', params: { slug: challenge.slug } }"
                class="text-lg font-bold hover:text-accent"
              >
                {{ challenge.title }}
              </RouterLink>
              <p v-if="challenge.description" class="text-sm text-muted">
                {{ challenge.description }}
              </p>
              <p class="mt-1 text-xs text-muted">
                {{ plural(challenge.entries_count ?? 0, 'voto', 'votos') }} · criado em
                {{ formatDate(challenge.created_at) }}
                <template v-if="challenge.suggested_by">
                  · sugerido por {{ challenge.suggested_by.name }}
                </template>
              </p>
            </div>
            <div class="flex shrink-0 flex-wrap gap-2">
              <template v-if="challenge.status === 'suggested' || challenge.status === 'rejected'">
                <BaseButton
                  size="sm"
                  :loading="busy.has(challenge.id)"
                  @click="update(challenge, { status: 'active' }, statusMessages.active)"
                >
                  Aprovar
                </BaseButton>
                <BaseButton
                  v-if="challenge.status === 'suggested'"
                  size="sm"
                  variant="ghost"
                  :disabled="busy.has(challenge.id)"
                  @click="update(challenge, { status: 'rejected' }, statusMessages.rejected)"
                >
                  Rejeitar
                </BaseButton>
              </template>
              <template v-else>
                <BaseButton
                  size="sm"
                  variant="outline"
                  :disabled="busy.has(challenge.id)"
                  @click="
                    update(
                      challenge,
                      { featured: !challenge.featured },
                      challenge.featured ? 'Saiu do destaque.' : 'Agora em destaque.',
                    )
                  "
                >
                  {{ challenge.featured ? 'Tirar destaque' : 'Destacar' }}
                </BaseButton>
                <BaseButton
                  size="sm"
                  variant="outline"
                  :disabled="busy.has(challenge.id)"
                  @click="
                    challenge.status === 'active'
                      ? update(challenge, { status: 'closed' }, statusMessages.closed)
                      : update(challenge, { status: 'active' }, statusMessages.active)
                  "
                >
                  {{ challenge.status === 'active' ? 'Encerrar' : 'Reabrir' }}
                </BaseButton>
              </template>
              <BaseButton
                size="sm"
                variant="danger"
                :disabled="busy.has(challenge.id)"
                @click="remove(challenge)"
              >
                Apagar
              </BaseButton>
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
  </section>
</template>
