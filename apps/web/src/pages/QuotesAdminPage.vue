<script setup lang="ts">
import { computed, reactive, ref } from 'vue';
import { characterApi, quoteAdminApi } from '@/api';
import type { Character, Quote } from '@/api/types';
import { useAction, useAsync } from '@/composables/useAsync';
import { useConfirm } from '@/composables/useConfirm';
import { useToast } from '@/composables/useToast';
import { errorMessage } from '@/lib/http';
import { plural } from '@/lib/format';
import AppDialog from '@/components/ui/AppDialog.vue';
import AppTabs from '@/components/ui/AppTabs.vue';
import AsyncState from '@/components/ui/AsyncState.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import EditorFooter from '@/components/ui/EditorFooter.vue';
import AdminNav from '@/components/layout/AdminNav.vue';
import PageHero from '@/components/ui/PageHero.vue';
import PaginationBar from '@/components/ui/PaginationBar.vue';
import ReviewField from '@/components/ui/ReviewField.vue';
import SearchField from '@/components/ui/SearchField.vue';
import CoverImage from '@/components/ui/CoverImage.vue';
import CharacterPicker from '@/components/character/CharacterPicker.vue';
import QuoteImportDialog from '@/components/admin/QuoteImportDialog.vue';

const toast = useToast();
const languages = [
  { value: 'pt-BR', label: 'Português' },
  { value: 'en', label: 'Inglês' },
  { value: 'ja', label: 'Japonês' },
];

// Lista: "Publicadas" usa o catálogo público; "Pendentes" é a fila das sugestões da
// comunidade, que vêm da rota de moderação.
type Tab = 'published' | 'pending';
const tab = ref<Tab>('published');
const page = ref(1);
const search = ref('');
const quotes = useAsync(
  (signal) =>
    tab.value === 'pending'
      ? quoteAdminApi.list(page.value, signal, 'pending')
      : characterApi.allQuotes(page.value, search.value, signal),
  { watch: [tab, page, search] },
);
const pendingCount = useAsync(
  async (signal) => (await quoteAdminApi.list(1, signal, 'pending')).meta.total,
);
const tabs = computed(() => [
  { value: 'published' as const, label: 'Publicadas' },
  {
    value: 'pending' as const,
    label: pendingCount.data.value ? `Sugestões (${pendingCount.data.value})` : 'Sugestões',
  },
]);
function switchTab(value: Tab) {
  tab.value = value;
  page.value = 1;
  hidden.clear();
}

// Aprovar ou rejeitar uma sugestão: some da fila na hora.
const reviewing = reactive(new Set<number>());
async function review(quote: Quote, status: 'approved' | 'rejected') {
  reviewing.add(quote.id);
  try {
    await quoteAdminApi.save({ status }, quote.id);
    hidden.add(quote.id);
    if (pendingCount.data.value) pendingCount.data.value -= 1;
    toast.success(status === 'approved' ? 'Citação publicada.' : 'Sugestão rejeitada.');
  } catch (error) {
    toast.error(errorMessage(error));
  } finally {
    reviewing.delete(quote.id);
  }
}
const hidden = reactive(new Set<number>());
const visible = computed(() =>
  (quotes.data.value?.data ?? []).filter((quote) => !hidden.has(quote.id)),
);

// Formulário numa janela: o mesmo serve para cadastrar e editar.
const editorOpen = ref(false);
type Picked = Pick<Character, 'id' | 'name' | 'name_kanji' | 'image'> | null;
const form = reactive({
  id: undefined as number | undefined,
  character: null as Picked,
  text: '',
  language: 'pt-BR',
  is_spoiler: false,
});
function reset() {
  Object.assign(form, {
    id: undefined,
    character: null,
    text: '',
    language: 'pt-BR',
    is_spoiler: false,
  });
  save.error.value = '';
  save.fields.value = {};
}
function create() {
  reset();
  editorOpen.value = true;
}
function close() {
  editorOpen.value = false;
  reset();
}
function edit(quote: Quote) {
  reset();
  Object.assign(form, {
    id: quote.id,
    character: quote.character,
    text: quote.text,
    language: quote.language,
    is_spoiler: quote.is_spoiler,
  });
  editorOpen.value = true;
}

const save = useAction(async (characterId: number) => {
  await quoteAdminApi.save(
    {
      character_id: characterId,
      text: form.text.trim(),
      language: form.language,
      is_spoiler: form.is_spoiler,
    },
    form.id,
  );
  return true;
});
async function submit() {
  if (!form.character) {
    save.fields.value = { character_id: ['Escolha um personagem.'] };
    return;
  }
  const editing = !!form.id;
  if (!(await save.run(form.character.id))) return;
  toast.success(editing ? 'Citação atualizada.' : 'Citação cadastrada.');
  close();
  page.value = 1;
  await quotes.reload();
}

const { confirm } = useConfirm();
async function remove(quote: Quote) {
  const ok = await confirm({
    title: 'Remover esta citação?',
    message: `A citação de ${quote.character.name} sai do site. Não dá para desfazer.`,
    action: 'Remover',
    danger: true,
  });
  if (!ok) return;
  hidden.add(quote.id);
  if (form.id === quote.id) reset();
  try {
    await quoteAdminApi.remove(quote.id);
    toast.info(`Citação de ${quote.character.name} removida.`);
  } catch (error) {
    hidden.delete(quote.id);
    toast.error(errorMessage(error));
  }
}

const errorOf = (field: string) => save.fields.value[field]?.[0];

// Importação em lote: as novas entram publicadas, então a lista volta para "Publicadas".
const importing = ref(false);
function imported() {
  tab.value = 'published';
  page.value = 1;
  hidden.clear();
  void quotes.reload();
}
</script>

<template>
  <section class="flex flex-col divide-y divide-line page-x py-8 md:py-10">
    <AdminNav />
    <PageHero
      class="pt-8"
      eyebrow="Administração"
      title="Citações"
      subtitle="Cadastre as falas que aparecem na Home e na página de cada personagem."
    >
      <template #actions>
        <BaseButton variant="outline" icon="download" @click="importing = true">
          Importar em lote
        </BaseButton>
        <BaseButton icon="plus" @click="create">Nova citação</BaseButton>
      </template>
    </PageHero>
    <QuoteImportDialog :open="importing" @close="importing = false" @imported="imported" />

    <AppDialog
      :open="editorOpen"
      :title="form.id ? 'Editar citação' : 'Nova citação'"
      @close="close"
    >
      <form class="flex flex-col gap-7" novalidate @submit.prevent="submit">
        <CharacterPicker
          id="quote-character"
          v-model="form.character"
          :error="errorOf('character_id')"
        />
        <ReviewField
          id="quote-text"
          v-model="form.text"
          label="Citação"
          :max="2000"
          placeholder="A fala, exatamente como o personagem disse…"
          :error="errorOf('text')"
        />
        <div class="grid gap-7 sm:grid-cols-2">
          <div class="flex flex-col gap-2">
            <label for="quote-language" class="text-sm text-muted">Idioma</label>
            <select
              id="quote-language"
              v-model="form.language"
              class="field-quiet cursor-pointer dark:[&>option]:bg-canvas"
            >
              <option v-for="language in languages" :key="language.value" :value="language.value">
                {{ language.label }}
              </option>
            </select>
          </div>
          <label class="flex items-center gap-3 self-end py-2 text-sm">
            <input v-model="form.is_spoiler" type="checkbox" class="size-4 accent-brand-500" />
            Contém spoiler
          </label>
        </div>
        <EditorFooter :saving="save.pending.value" :error="save.error.value" @cancel="close" />
      </form>
    </AppDialog>

    <!-- Lista -->
    <div class="flex flex-col gap-6 py-8">
      <AppTabs :model-value="tab" :tabs="tabs" @update:model-value="switchTab" />
      <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between sm:gap-8">
        <SearchField
          v-if="tab === 'published'"
          :model-value="search"
          quiet
          placeholder="Buscar no texto das citações…"
          class="sm:max-w-sm"
          @update:model-value="((search = $event), (page = 1))"
        />
        <p
          v-if="quotes.data.value"
          class="shrink-0 text-sm text-muted tabular-nums"
          aria-live="polite"
        >
          {{ plural(quotes.data.value.meta.total - hidden.size, 'citação', 'citações') }}
        </p>
      </div>

      <AsyncState
        :loading="quotes.loading.value && !quotes.data.value"
        :error="quotes.error.value"
        :empty="!visible.length"
        :empty-text="
          tab === 'pending' ? 'Nenhuma sugestão esperando revisão.' : 'Nenhuma citação cadastrada.'
        "
        @retry="quotes.reload"
      >
        <ul class="flex flex-col">
          <li
            v-for="quote in visible"
            :key="quote.id"
            class="flex gap-4 border-b border-line py-5 last:border-b-0"
          >
            <CoverImage
              :src="quote.character.image"
              :alt="quote.character.name"
              class="h-16 w-11 shrink-0 rounded-md text-xs"
            />
            <div class="flex min-w-0 flex-1 flex-col gap-2">
              <blockquote class="font-serif text-lg leading-snug whitespace-pre-line">
                {{ quote.text }}
              </blockquote>
              <p class="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-muted">
                <RouterLink
                  :to="{ name: 'character', params: { id: quote.character.id } }"
                  class="font-semibold text-ink hover:text-accent"
                >
                  {{ quote.character.name }}
                </RouterLink>
                <span>{{ quote.language }}</span>
                <span v-if="quote.submitter">sugerida por {{ quote.submitter.name }}</span>
                <span v-if="tab === 'published' && quote.likes_count">
                  ♥ {{ quote.likes_count }}
                </span>
                <span
                  v-if="quote.is_spoiler"
                  class="rounded-full bg-amber-500/15 px-2 py-0.5 text-amber-700 dark:text-amber-300"
                >
                  spoiler
                </span>
              </p>
            </div>
            <div v-if="tab === 'pending'" class="flex shrink-0 flex-col items-end gap-2">
              <BaseButton
                size="sm"
                :loading="reviewing.has(quote.id)"
                @click="review(quote, 'approved')"
              >
                Aprovar
              </BaseButton>
              <BaseButton
                size="sm"
                variant="ghost"
                :disabled="reviewing.has(quote.id)"
                @click="review(quote, 'rejected')"
              >
                Rejeitar
              </BaseButton>
              <button
                type="button"
                class="text-xs text-muted underline-offset-4 hover:text-ink hover:underline"
                @click="edit(quote)"
              >
                Corrigir antes
              </button>
            </div>
            <div v-else class="flex shrink-0 flex-col items-end gap-2 text-sm">
              <button
                type="button"
                class="text-muted underline-offset-4 hover:text-ink hover:underline"
                @click="edit(quote)"
              >
                Editar
              </button>
              <button
                type="button"
                class="text-muted underline-offset-4 hover:text-red-600 hover:underline dark:hover:text-red-400"
                @click="remove(quote)"
              >
                Remover
              </button>
            </div>
          </li>
        </ul>
      </AsyncState>

      <PaginationBar
        v-if="quotes.data.value"
        :page="quotes.data.value.meta.current_page"
        :last-page="quotes.data.value.meta.last_page"
        @change="page = $event"
      />
    </div>
  </section>
</template>
