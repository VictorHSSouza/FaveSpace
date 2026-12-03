<script setup lang="ts">
import { computed, ref } from 'vue';
import { characterApi } from '@/api';
import type { CharacterEntry } from '@/api/types';
import { useAsync } from '@/composables/useAsync';
import { useOwner } from '@/composables/useOwner';
import { useSession } from '@/composables/useSession';
import { useToast } from '@/composables/useToast';
import { cleanAbout, formatDate, originTitle } from '@/lib/format';
import { characterRoute, reviewSocial } from '@/lib/library';
import { vReveal } from '@/lib/reveal';
import AsyncState from '@/components/ui/AsyncState.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import CoverImage from '@/components/ui/CoverImage.vue';
import RecordStrip from '@/components/ui/RecordStrip.vue';
import ReviewBlock from '@/components/ui/ReviewBlock.vue';
import ReviewActions from '@/components/social/ReviewActions.vue';
import QuoteLikeButton from '@/components/quote/QuoteLikeButton.vue';
import SuggestQuoteDialog from '@/components/quote/SuggestQuoteDialog.vue';
import AddToCollectionDialog from '@/components/collection/AddToCollectionDialog.vue';
import CharacterEditor from '@/components/character/CharacterEditor.vue';

/** `userId` vem da rota dentro de um perfil: mostra a nota e a resenha dessa pessoa. */
const props = defineProps<{ id: string; userId?: string }>();
const { isVerified, user } = useSession();
const suggesting = ref(false);
const collecting = ref(false);
// Citações com spoiler ficam escondidas até a pessoa pedir.
const revealed = ref(new Set<number>());
const { ownerId, isMe, name } = useOwner(() => props.userId);
const toast = useToast();

const character = useAsync((signal) => characterApi.show(Number(props.id), signal), {
  watch: [() => props.id],
});
// A entrada na coleção depende do nome do personagem (a API só busca por texto).
const entry = useAsync(
  async (signal) =>
    character.data.value
      ? characterApi.entryFor(character.data.value, signal, ownerId.value)
      : null,
  { watch: [() => character.data.value?.id, ownerId], immediate: false },
);
const quotes = useAsync((signal) => characterApi.quotes(Number(props.id), signal), {
  watch: [() => props.id],
});

const facts = computed(() => {
  const data = character.data.value;
  if (!data) return [];
  return [
    { label: 'Gênero', value: data.gender },
    { label: 'Idade', value: data.age },
    { label: 'Aniversário', value: data.birth_date ? formatDate(data.birth_date, 'long') : '' },
    { label: 'Tipo sanguíneo', value: data.blood_type },
    {
      label: 'Favoritado por',
      value: data.favourites ? data.favourites.toLocaleString('pt-BR') : '',
    },
  ].filter((item) => item.value);
});
const about = computed(() => cleanAbout(character.data.value?.about));
const origin = computed(() => (character.data.value ? originTitle(character.data.value) : ''));
const backRoute = computed(() =>
  isMe.value ? '/personagens' : { name: 'user-characters', params: { id: ownerId.value } },
);
const review = computed(() => entry.data.value?.reviews?.find((item) => item.is_current));

const editing = ref(false);
function onSaved(updated: CharacterEntry) {
  const added = !entry.data.value;
  entry.data.value = updated;
  editing.value = false;
  toast.success(added ? 'Personagem adicionado aos seus favoritos.' : 'Avaliação salva.');
}

// Mesma remoção da biblioteca: some na hora e só vai para a API se ninguém desfizer.
function remove() {
  const removed = entry.data.value;
  if (!removed) return;
  editing.value = false;
  entry.data.value = null;
  toast.undoable({
    message: `"${character.data.value?.name}" saiu dos seus personagens.`,
    commit: () => characterApi.remove(removed.id),
    undo: () => (entry.data.value = removed),
    onError: (error) => {
      entry.data.value = removed;
      toast.error(error instanceof Error ? error.message : 'Não foi possível remover.');
    },
  });
}
</script>

<template>
  <section class="flex flex-col gap-10 page-x py-12">
    <nav class="flex min-w-0 items-center gap-3 text-sm text-muted" aria-label="Trilha">
      <RouterLink :to="backRoute" class="shrink-0 transition-colors hover:text-accent">
        ← {{ isMe ? 'Personagens' : `Personagens de ${name}` }}
      </RouterLink>
      <span aria-hidden="true">/</span>
      <span class="min-w-0 truncate text-ink-strong">{{ character.data.value?.name ?? '…' }}</span>
    </nav>

    <AsyncState
      :loading="character.loading.value && !character.data.value"
      :error="character.error.value"
      @retry="character.reload"
    >
      <template v-if="character.data.value">
        <!-- Apresentação -->
        <div class="flex flex-col items-start gap-8 sm:flex-row">
          <CoverImage
            :src="character.data.value.image"
            :alt="character.data.value.name"
            class="cover-pop text-5xl sm:w-[30%]"
          />
          <div class="flex min-w-0 flex-1 flex-col gap-5">
            <div class="flex flex-col gap-2">
              <p class="text-xs font-semibold tracking-widest text-accent">✦ PERSONAGEM</p>
              <h1 class="text-3xl font-bold text-ink-strong md:text-5xl">
                {{ character.data.value.name }}
              </h1>
              <p v-if="character.data.value.name_kanji" class="text-muted">
                {{ character.data.value.name_kanji }}
              </p>
              <p v-if="origin" class="text-sm text-muted">
                em
                <RouterLink
                  :to="{ name: 'explore', query: { q: origin, aba: 'animes' } }"
                  class="font-medium text-ink hover:text-accent"
                >
                  {{ origin }}
                </RouterLink>
              </p>
            </div>
            <dl v-if="facts.length" class="flex flex-wrap gap-x-8 gap-y-3 text-sm">
              <div v-for="fact in facts" :key="fact.label" class="flex flex-col gap-0.5">
                <dt class="text-xs text-muted">{{ fact.label }}</dt>
                <dd class="font-medium">{{ fact.value }}</dd>
              </div>
            </dl>

            <template v-if="!entry.loading.value">
              <RecordStrip
                v-if="entry.data.value"
                :score="entry.data.value.score"
                :tier="entry.data.value.tier?.name"
                :score-label="isMe ? 'Sua nota' : `Nota de ${name}`"
              />
              <div class="flex flex-wrap items-center gap-3">
                <BaseButton
                  v-if="!isMe"
                  :to="characterRoute(character.data.value.id)"
                  icon="user"
                  variant="outline"
                >
                  Ver nos meus personagens
                </BaseButton>
                <BaseButton
                  v-else
                  :icon="entry.data.value ? 'check' : 'plus'"
                  :disabled="!isVerified"
                  @click="editing = true"
                >
                  {{ entry.data.value ? 'Nos meus personagens' : 'Adicionar aos meus personagens' }}
                </BaseButton>
                <BaseButton
                  icon="plus"
                  variant="outline"
                  :disabled="!isVerified"
                  @click="collecting = true"
                >
                  Coleção
                </BaseButton>
                <AddToCollectionDialog
                  :open="collecting"
                  kind="character"
                  :item-id="character.data.value.id"
                  :item-name="character.data.value.name"
                  @close="collecting = false"
                />
              </div>
            </template>
          </div>
        </div>

        <!-- Minha resenha -->
        <section v-if="review" class="flex flex-col gap-4">
          <h2 class="text-2xl font-bold">
            {{ isMe ? 'Minha resenha' : `Resenha de ${name}` }}
          </h2>
          <ReviewBlock
            :text="review.review"
            :meta="`Escrita em ${formatDate(review.created_at, 'long')}`"
          >
            <template v-if="isMe && isVerified" #actions>
              <button
                type="button"
                class="underline-offset-4 transition-colors hover:text-ink hover:underline"
                @click="editing = true"
              >
                Editar
              </button>
            </template>
          </ReviewBlock>
          <ReviewActions
            kind="character"
            :review-id="review.id"
            :social="reviewSocial(review)"
            :owner-id="isMe ? user?.id : ownerId"
          />
        </section>

        <!-- Citações -->
        <section class="flex flex-col gap-6">
          <div class="flex flex-wrap items-end justify-between gap-3">
            <h2 class="text-2xl font-bold">Citações</h2>
            <BaseButton
              icon="quote"
              variant="outline"
              size="sm"
              :disabled="!isVerified"
              :title="isVerified ? undefined : 'Confirme seu e-mail para sugerir'"
              @click="suggesting = true"
            >
              Sugerir citação
            </BaseButton>
          </div>
          <p v-if="!quotes.data.value?.data.length" class="text-muted">
            Nenhuma citação ainda. Conhece uma frase marcante de {{ character.data.value?.name }}?
          </p>
          <ul v-else class="grid gap-4 md:grid-cols-2">
            <li
              v-for="(quote, index) in quotes.data.value.data"
              :key="quote.id"
              v-reveal="index"
              class="flex flex-col gap-3 card px-6 py-5"
            >
              <button
                v-if="quote.is_spoiler && !revealed.has(quote.id)"
                type="button"
                class="self-start rounded-md bg-hover px-3 py-1.5 text-sm text-muted hover:text-ink"
                @click="revealed = new Set(revealed).add(quote.id)"
              >
                Contém spoiler · mostrar
              </button>
              <blockquote v-else class="font-serif text-lg leading-snug whitespace-pre-line">
                <span class="me-1 font-serif text-3xl leading-none text-accent" aria-hidden="true"
                  >“</span
                >{{ quote.text }}
              </blockquote>
              <div class="mt-auto flex items-center justify-between gap-3 text-xs text-muted">
                <span v-if="quote.submitter">Sugerida por {{ quote.submitter.name }}</span>
                <span v-else />
                <QuoteLikeButton
                  :quote-id="quote.id"
                  :count="quote.likes_count"
                  :liked="quote.viewer_liked"
                  class="-me-2"
                />
              </div>
            </li>
          </ul>
          <SuggestQuoteDialog
            v-if="character.data.value"
            :open="suggesting"
            :character-id="character.data.value.id"
            :character-name="character.data.value.name"
            @close="suggesting = false"
          />
        </section>

        <!-- Sobre -->
        <section v-if="about" class="flex flex-col gap-4">
          <h2 class="text-2xl font-bold">Sobre</h2>
          <p
            class="max-w-3xl leading-relaxed whitespace-pre-line text-slate-600 dark:text-gray-300"
          >
            {{ about }}
          </p>
        </section>

        <CharacterEditor
          v-if="isMe"
          :open="editing"
          :title="character.data.value.name"
          :character-id="character.data.value.id"
          :entry="entry.data.value ?? null"
          @close="editing = false"
          @saved="onSaved"
          @remove="remove"
        />
      </template>
    </AsyncState>
  </section>
</template>
