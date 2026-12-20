<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue';
import { catalogApi, characterApi, descriptionAdminApi } from '@/api';
import type { Anime, CatalogIds, Character, Franchise } from '@/api/types';
import { useAction, useAsync } from '@/composables/useAsync';
import { useToast } from '@/composables/useToast';
import { workTitle } from '@/lib/format';
import DescriptionImportDialog from '@/components/admin/DescriptionImportDialog.vue';
import FranchisePicker from '@/components/anime/FranchisePicker.vue';
import CharacterPicker from '@/components/character/CharacterPicker.vue';
import AdminNav from '@/components/layout/AdminNav.vue';
import AppDialog from '@/components/ui/AppDialog.vue';
import AppTabs from '@/components/ui/AppTabs.vue';
import AsyncState from '@/components/ui/AsyncState.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import CoverImage from '@/components/ui/CoverImage.vue';
import DescriptionBlock from '@/components/ui/DescriptionBlock.vue';
import EditorFooter from '@/components/ui/EditorFooter.vue';
import PageHero from '@/components/ui/PageHero.vue';
import ReviewField from '@/components/ui/ReviewField.vue';

/**
 * Sinopses e descrições em português, no mesmo desenho das citações: a busca com a lista do que
 * dá para editar (as temporadas da franquia ou o personagem) e o formulário numa janela. A
 * gravação usa a mesma importação do lote, com um item só: prévia e confirmação.
 */
const toast = useToast();
const batchOpen = ref(false);

type Kind = 'anime' | 'character';
const kind = ref<Kind>('anime');
const kinds = [
  { value: 'anime' as const, label: 'Animes' },
  { value: 'character' as const, label: 'Personagens' },
];

// Animes: a busca acha a franquia; a lista mostra as temporadas dela.
const franchise = ref<Franchise | null>(null);
const seasons = useAsync(
  async (signal) =>
    franchise.value ? ((await catalogApi.franchise(franchise.value.id, signal)).seasons ?? []) : [],
  { watch: [franchise], immediate: false },
);
const character = ref<Pick<Character, 'id' | 'name' | 'name_kanji' | 'image'> | null>(null);

type Target = (Anime | Character) & CatalogIds;
const chosen = ref<{ kind: Kind; id: number } | null>(null);
const target = useAsync<Target | null>(
  async (signal) => {
    if (!chosen.value) return null;
    return chosen.value.kind === 'anime'
      ? catalogApi.anime(chosen.value.id, signal)
      : characterApi.show(chosen.value.id, signal);
  },
  { watch: [chosen], immediate: false },
);
function switchKind(value: Kind) {
  kind.value = value;
  close();
  franchise.value = null;
  character.value = null;
}
function edit(value: { kind: Kind; id: number }) {
  close();
  chosen.value = value;
}

const name = computed(() => {
  const item = target.data.value;
  if (!item) return '';
  return 'title' in item ? workTitle(item) : item.name;
});
const hasPortuguese = (item: { description_languages?: string[] }) =>
  item.description_languages?.includes('pt-BR') ?? false;
const editing = computed(() => target.data.value?.description?.language === 'pt-BR');

// Formulário: começa com o texto em português de hoje, se houver.
const form = reactive({ text: '', source_credit: '', has_spoilers: false });
watch(
  () => target.data.value,
  (item) => {
    const current = item?.description?.language === 'pt-BR' ? item.description : null;
    Object.assign(form, {
      text: current?.text ?? '',
      source_credit: current?.source_credit ?? '',
      has_spoilers: current?.has_spoilers ?? false,
    });
    save.error.value = '';
  },
);
function close() {
  chosen.value = null;
  target.data.value = null;
  Object.assign(form, { text: '', source_credit: '', has_spoilers: false });
  save.error.value = '';
}

/** Como a importação acha o item: pelo id do AniList ou do MAL, iguais em todo ambiente. */
function reference(item: CatalogIds) {
  if (item.source === 'anilist' && item.external_id) return { anilist_id: item.external_id };
  const mal = item.mal_id ?? (item.source === 'jikan' ? item.external_id : null);
  return mal ? { mal_id: mal } : null;
}

const save = useAction(async () => {
  const item = target.data.value!;
  if (!form.text.trim()) throw new Error('Escreva o texto em português.');
  const ids = reference(item);
  if (!ids) throw new Error('Este item não tem id do AniList nem do MyAnimeList.');
  const batch = [
    {
      type: chosen.value!.kind,
      ...ids,
      language: 'pt-BR',
      text: form.text,
      source_credit: form.source_credit.trim() || null,
      has_spoilers: form.has_spoilers,
    },
  ];
  const [checked] = (await descriptionAdminApi.import(batch, true)).items;
  if (checked?.status === 'invalid') throw new Error(checked.error ?? 'O texto não foi aceito.');
  if (checked?.status === 'not_found') throw new Error('O item não foi encontrado no catálogo.');
  if (checked?.status === 'unchanged') {
    toast.info('Nada mudou: o texto já é este.');
    return;
  }
  await descriptionAdminApi.import(batch, false);
  toast.success(checked?.status === 'replace' ? 'Sinopse atualizada.' : 'Sinopse salva.');
  if (chosen.value?.kind === 'anime') void seasons.reload();
  close();
});
</script>

<template>
  <section class="flex flex-col divide-y divide-line page-x py-8 md:py-10">
    <AdminNav />
    <PageHero
      class="pt-8"
      eyebrow="Administração"
      title="Sinopses"
      subtitle="Revise as sinopses dos animes e as descrições dos personagens em português."
    >
      <template #actions>
        <BaseButton variant="outline" icon="download" @click="batchOpen = true">
          Importar em lote
        </BaseButton>
      </template>
    </PageHero>
    <DescriptionImportDialog
      :open="batchOpen"
      @close="batchOpen = false"
      @imported="franchise && seasons.reload()"
    />

    <AppDialog :open="!!chosen" :title="editing ? 'Editar sinopse' : 'Nova sinopse'" @close="close">
      <AsyncState
        :loading="target.loading.value && !target.data.value"
        :error="target.error.value"
        @retry="target.reload"
      >
        <form
          v-if="target.data.value"
          class="flex flex-col gap-7"
          novalidate
          @submit.prevent="save.run()"
        >
          <div class="flex gap-4">
            <CoverImage
              :src="target.data.value.image"
              :alt="name"
              class="h-16 w-11 shrink-0 rounded-md text-xs"
            />
            <div class="flex min-w-0 flex-1 flex-col gap-2 text-sm">
              <p class="font-semibold text-ink-strong">{{ name }}</p>
              <p class="text-xs text-muted">Hoje no site</p>
              <DescriptionBlock
                :description="target.data.value.description"
                empty="Ainda sem sinopse."
              />
            </div>
          </div>
          <ReviewField
            id="description-text"
            v-model="form.text"
            label="Texto em português"
            :max="10000"
            placeholder="A sinopse revisada, sem spoilers além do começo da história…"
          />
          <div class="grid gap-7 sm:grid-cols-2">
            <div class="flex flex-col gap-2">
              <label for="description-credit" class="text-sm text-muted">
                Fonte original (opcional)
              </label>
              <input
                id="description-credit"
                v-model="form.source_credit"
                maxlength="120"
                class="field-quiet"
                placeholder="ex.: Crunchyroll"
              />
            </div>
            <label class="flex items-center gap-3 self-end py-2 text-sm">
              <input v-model="form.has_spoilers" type="checkbox" class="size-4 accent-brand-500" />
              Contém spoiler
            </label>
          </div>
          <EditorFooter :saving="save.pending.value" :error="save.error.value" @cancel="close" />
        </form>
      </AsyncState>
    </AppDialog>

    <!-- Lista -->
    <div class="flex flex-col gap-6 py-8">
      <AppTabs :model-value="kind" :tabs="kinds" @update:model-value="switchKind" />
      <div class="sm:max-w-sm">
        <FranchisePicker
          v-if="kind === 'anime'"
          id="descriptions-anime"
          @pick="franchise = $event"
        />
        <CharacterPicker v-else id="descriptions-character" v-model="character" />
      </div>

      <template v-if="kind === 'anime'">
        <p v-if="!franchise" class="text-sm text-muted">
          Busque a franquia para ver as temporadas e quais já têm sinopse em português.
        </p>
        <AsyncState
          v-else
          :loading="seasons.loading.value && !seasons.data.value"
          :error="seasons.error.value"
          :empty="!seasons.data.value?.length"
          empty-text="Esta franquia não tem temporadas no catálogo."
          @retry="seasons.reload"
        >
          <ul class="flex flex-col">
            <li
              v-for="season in seasons.data.value"
              :key="season.id"
              class="flex items-center gap-4 border-b border-line py-5 last:border-b-0"
            >
              <CoverImage
                :src="season.image"
                :alt="workTitle(season)"
                class="h-16 w-11 shrink-0 rounded-md text-xs"
              />
              <div class="flex min-w-0 flex-1 flex-col gap-2">
                <p class="font-semibold text-ink-strong">{{ workTitle(season) }}</p>
                <p class="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-muted">
                  <span v-if="season.type || season.season_year">
                    {{ [season.type, season.season_year].filter(Boolean).join(' · ') }}
                  </span>
                  <span
                    class="rounded-full px-2 py-0.5"
                    :class="
                      hasPortuguese(season)
                        ? 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300'
                        : 'bg-amber-500/15 text-amber-700 dark:text-amber-300'
                    "
                  >
                    {{ hasPortuguese(season) ? 'em português' : 'falta português' }}
                  </span>
                </p>
              </div>
              <button
                type="button"
                class="shrink-0 text-sm text-muted underline-offset-4 hover:text-ink hover:underline"
                @click="edit({ kind: 'anime', id: season.id })"
              >
                Editar
              </button>
            </li>
          </ul>
        </AsyncState>
      </template>
      <template v-else>
        <p v-if="!character" class="text-sm text-muted">
          Busque o personagem para editar a descrição dele.
        </p>
        <ul v-else class="flex flex-col">
          <li class="flex items-center gap-4 py-5">
            <CoverImage
              :src="character.image"
              :alt="character.name"
              class="h-16 w-11 shrink-0 rounded-md text-xs"
            />
            <div class="flex min-w-0 flex-1 flex-col gap-2">
              <p class="font-semibold text-ink-strong">{{ character.name }}</p>
              <p v-if="character.name_kanji" class="text-xs text-muted">
                {{ character.name_kanji }}
              </p>
            </div>
            <button
              type="button"
              class="shrink-0 text-sm text-muted underline-offset-4 hover:text-ink hover:underline"
              @click="edit({ kind: 'character', id: character.id })"
            >
              Editar
            </button>
          </li>
        </ul>
      </template>
    </div>
  </section>
</template>
