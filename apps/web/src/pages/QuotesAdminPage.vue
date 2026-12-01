<script setup lang="ts">
import { computed, reactive, ref } from 'vue';
import { characterApi, quoteAdminApi } from '@/api';
import type { Character, Quote } from '@/api/types';
import { useAction, useAsync } from '@/composables/useAsync';
import { useToast } from '@/composables/useToast';
import { errorMessage } from '@/lib/http';
import { plural } from '@/lib/format';
import AsyncState from '@/components/ui/AsyncState.vue';
import EditorFooter from '@/components/ui/EditorFooter.vue';
import PageHero from '@/components/ui/PageHero.vue';
import PaginationBar from '@/components/ui/PaginationBar.vue';
import ReviewField from '@/components/ui/ReviewField.vue';
import SearchField from '@/components/ui/SearchField.vue';
import CoverImage from '@/components/ui/CoverImage.vue';
import CharacterPicker from '@/components/character/CharacterPicker.vue';

const toast = useToast();
const languages = [
  { value: 'pt-BR', label: 'Português' },
  { value: 'en', label: 'Inglês' },
  { value: 'ja', label: 'Japonês' },
];

// Lista: o catálogo público já traz o personagem; a escrita usa as rotas de moderação.
const page = ref(1);
const search = ref('');
const quotes = useAsync((signal) => characterApi.allQuotes(page.value, search.value, signal), {
  watch: [page, search],
});
const hidden = reactive(new Set<number>());
const visible = computed(() =>
  (quotes.data.value?.data ?? []).filter((quote) => !hidden.has(quote.id)),
);

// Formulário: o mesmo serve para cadastrar e editar.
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
function edit(quote: Quote) {
  Object.assign(form, {
    id: quote.id,
    character: quote.character,
    text: quote.text,
    language: quote.language,
    is_spoiler: quote.is_spoiler,
  });
  window.scrollTo({ top: 0, behavior: 'smooth' });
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
  reset();
  page.value = 1;
  await quotes.reload();
}

function remove(quote: Quote) {
  hidden.add(quote.id);
  if (form.id === quote.id) reset();
  toast.undoable({
    message: `Citação de ${quote.character.name} removida.`,
    commit: (leaving) => quoteAdminApi.remove(quote.id, leaving),
    undo: () => hidden.delete(quote.id),
    onError: (error) => {
      hidden.delete(quote.id);
      toast.error(errorMessage(error));
    },
  });
}

const errorOf = (field: string) => save.fields.value[field]?.[0];
</script>

<template>
  <section class="flex flex-col divide-y divide-line page-x py-12 md:py-16">
    <PageHero
      eyebrow="Administração"
      title="Citações"
      subtitle="Cadastre as falas que aparecem na Home e na página de cada personagem."
    />

    <div class="grid items-start gap-12 py-8 xl:grid-cols-[minmax(0,2fr)_minmax(0,3fr)]">
      <!-- Formulário -->
      <form
        class="flex flex-col gap-7 card p-6 xl:sticky xl:top-8"
        novalidate
        @submit.prevent="submit"
      >
        <h2 class="text-xl font-bold text-ink-strong">
          {{ form.id ? 'Editar citação' : 'Nova citação' }}
        </h2>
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
            <input v-model="form.is_spoiler" type="checkbox" class="size-4 accent-lime-500" />
            Contém spoiler
          </label>
        </div>
        <EditorFooter :saving="save.pending.value" :error="save.error.value" @cancel="reset" />
      </form>

      <!-- Lista -->
      <div class="flex flex-col gap-6">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between sm:gap-8">
          <SearchField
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
          empty-text="Nenhuma citação cadastrada."
          @retry="quotes.reload"
        >
          <ul class="flex flex-col">
            <li
              v-for="quote in visible"
              :key="quote.id"
              class="flex gap-4 border-b border-line py-5 last:border-b-0"
              :class="form.id === quote.id && 'bg-hover/60'"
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
                  <span
                    v-if="quote.is_spoiler"
                    class="rounded-full bg-amber-500/15 px-2 py-0.5 text-amber-700 dark:text-amber-300"
                  >
                    spoiler
                  </span>
                </p>
              </div>
              <div class="flex shrink-0 flex-col items-end gap-2 text-sm">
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
    </div>
  </section>
</template>
