<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { moderationApi } from '@/api';
import type { ContentReportItem, MessageReportItem, Page, UserReportItem } from '@/api/types';
import { useAsync } from '@/composables/useAsync';
import { useOpenReports } from '@/composables/useOpenReports';
import { useToast } from '@/composables/useToast';
import { errorMessage } from '@/lib/http';
import { mergeQueue, type Decision } from '@/lib/moderation';
import AppTabs from '@/components/ui/AppTabs.vue';
import AsyncState from '@/components/ui/AsyncState.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import PageHero from '@/components/ui/PageHero.vue';
import AdminNav from '@/components/layout/AdminNav.vue';
import DecisionDialog from '@/components/moderation/DecisionDialog.vue';
import ReportCard from '@/components/moderation/ReportCard.vue';

/**
 * Uma fila só com as denúncias de resenhas, comentários, mensagens e perfis. Cada tipo vem
 * paginado da API; "Mostrar mais" traz a página seguinte dos tipos que têm mais.
 */
type Tab = 'open' | 'closed';
const tab = ref<Tab>('open');
const tabs = [
  { value: 'open' as const, label: 'Abertas' },
  { value: 'closed' as const, label: 'Resolvidas' },
];
const toast = useToast();
const reports = useOpenReports();

interface Pages {
  content: Page<ContentReportItem>;
  messages: Page<MessageReportItem>;
  profiles: Page<UserReportItem>;
}
const state = useAsync(
  async (): Promise<Pages> => {
    const [content, messages, profiles] = await Promise.all([
      moderationApi.content(tab.value),
      moderationApi.messages(tab.value),
      moderationApi.profiles(tab.value),
    ]);
    return { content, messages, profiles };
  },
  { watch: [tab] },
);
watch(state.data, () => void reports.refresh());

const queue = computed(() => {
  const pages = state.data.value;
  return pages ? mergeQueue(pages.content.data, pages.messages.data, pages.profiles.data) : [];
});
const hasMore = computed(() => {
  const pages = state.data.value;
  return (
    !!pages && Object.values(pages).some((page) => page.meta.current_page < page.meta.last_page)
  );
});

const loadingMore = ref(false);
async function more() {
  const pages = state.data.value;
  if (!pages) return;
  loadingMore.value = true;
  try {
    const next = async <T,>(
      page: Page<T>,
      load: (status: Tab, page: number) => Promise<Page<T>>,
    ) => {
      if (page.meta.current_page >= page.meta.last_page) return page;
      const loaded = await load(tab.value, page.meta.current_page + 1);
      return { data: [...page.data, ...loaded.data], meta: loaded.meta };
    };
    state.data.value = {
      content: await next(pages.content, moderationApi.content),
      messages: await next(pages.messages, moderationApi.messages),
      profiles: await next(pages.profiles, moderationApi.profiles),
    };
  } catch (error) {
    toast.error(errorMessage(error));
  } finally {
    loadingMore.value = false;
  }
}

const decision = ref<Decision | null>(null);
async function onDone() {
  decision.value = null;
  toast.success('Feito. A decisão ficou no histórico.');
  await state.reload();
}
</script>

<template>
  <section class="flex flex-col divide-y divide-line page-x py-8 md:py-10">
    <AdminNav />
    <PageHero
      class="pt-8"
      eyebrow="Administração"
      title="Denúncias"
      subtitle="Resenhas, comentários, mensagens e perfis denunciados. Quem denunciou não é revelado à pessoa."
    />
    <!-- Antes do conteúdo: por último, o divide-y poria uma linha colada nele. -->
    <DecisionDialog :decision="decision" @close="decision = null" @done="onDone" />
    <div class="flex flex-col gap-6 pt-6 pb-8">
      <AppTabs v-model="tab" :tabs="tabs" />
      <div :id="`panel-${tab}`" role="tabpanel" :aria-labelledby="`tab-${tab}`">
        <AsyncState
          :loading="state.loading.value && !state.data.value"
          :error="state.error.value"
          @retry="state.reload"
        >
          <p v-if="!queue.length" class="py-12 text-center text-muted">
            {{
              tab === 'open'
                ? 'Nenhuma denúncia aberta. Tudo em dia!'
                : 'Nenhuma denúncia resolvida ainda.'
            }}
          </p>
          <div v-else class="flex max-w-3xl flex-col gap-4">
            <ReportCard
              v-for="item in queue"
              :key="item.key"
              :item="item"
              @decide="decision = $event"
            />
            <BaseButton
              v-if="hasMore"
              variant="outline"
              class="self-center"
              :loading="loadingMore"
              @click="more"
            >
              Mostrar mais
            </BaseButton>
          </div>
        </AsyncState>
      </div>
    </div>
  </section>
</template>
