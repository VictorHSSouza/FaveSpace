<script setup lang="ts">
import { computed, ref } from 'vue';
import { useRouter } from 'vue-router';
import { characterApi, privacyApi } from '@/api';
import type { CharacterEntry, Visibility } from '@/api/types';
import { useAdmin } from '@/composables/useAdmin';
import { useAction, useAsync } from '@/composables/useAsync';
import { useConfirm } from '@/composables/useConfirm';
import { useOwner } from '@/composables/useOwner';
import { useSession } from '@/composables/useSession';
import { useToast } from '@/composables/useToast';
import { favoritesRoute } from '@/lib/favorites';
import { audiences, formatDate, originTitle, quoteAuthor } from '@/lib/format';
import { errorMessage } from '@/lib/http';
import { characterRoute, rateLabel, reviewSocial } from '@/lib/library';
import { vReveal } from '@/lib/reveal';
import ActionMenu from '@/components/ui/ActionMenu.vue';
import AsyncState from '@/components/ui/AsyncState.vue';
import AppIcon from '@/components/ui/AppIcon.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import FavoriteButton from '@/components/ui/FavoriteButton.vue';
import AudienceDialog from '@/components/ui/AudienceDialog.vue';
import CoverImage from '@/components/ui/CoverImage.vue';
import DescriptionBlock from '@/components/ui/DescriptionBlock.vue';
import OwnedMark from '@/components/ui/OwnedMark.vue';
import RecordStrip from '@/components/ui/RecordStrip.vue';
import ReviewBlock from '@/components/ui/ReviewBlock.vue';
import SpoilerGuard from '@/components/ui/SpoilerGuard.vue';
import ReviewActions from '@/components/social/ReviewActions.vue';
import QuoteLikeButton from '@/components/quote/QuoteLikeButton.vue';
import SuggestQuoteDialog from '@/components/quote/SuggestQuoteDialog.vue';
import AddToCollectionDialog from '@/components/collection/AddToCollectionDialog.vue';
import ShareDialog from '@/components/share/ShareDialog.vue';
import CharacterEditor from '@/components/character/CharacterEditor.vue';

/** `userId` vem da rota dentro de um perfil: mostra a nota e a resenha dessa pessoa. */
const props = defineProps<{ id: string; userId?: string }>();
const { isVerified, user } = useSession();
const suggesting = ref(false);
const collecting = ref(false);
const sharing = ref(false);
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
const about = computed(() => character.data.value?.description);
const origin = computed(() => (character.data.value ? originTitle(character.data.value) : ''));
// Até cinco apelidos à vista; "+N" mostra o resto.
const { can } = useAdmin();
const nicknames = computed(() => character.data.value?.nicknames ?? []);
const allNicknames = ref(false);
const shownNicknames = computed(() =>
  allNicknames.value ? nicknames.value : nicknames.value.slice(0, 5),
);
const backRoute = computed(() =>
  isMe.value ? '/personagens' : { name: 'user-characters', params: { id: ownerId.value } },
);
const review = computed(() => entry.data.value?.reviews?.find((item) => item.is_current));

const router = useRouter();
const favorite = useAction(async () => {
  const details = character.data.value;
  if (!details) return;
  const result = await characterApi.favorite(details.id, !!details.viewer_favorited);
  character.data.value = { ...details, viewer_favorited: result.viewer_favorited };
  if (result.viewer_favorited)
    toast.success('Adicionado aos favoritos.', {
      label: 'Ver',
      run: () => void router.push(favoritesRoute('characters')),
    });
  else toast.success('Removido dos favoritos.');
});

// "Privacidade", nos três pontinhos: salva na hora, junto com a resenha atual.
const privacy = useAsync(
  async (signal) => (isMe.value ? await privacyApi.get(signal) : undefined),
  { watch: [isMe] },
);
const choosingAudience = ref(false);
async function setAudience(value: Visibility) {
  const current = entry.data.value;
  if (!current || value === current.visibility) return;
  try {
    const { data } = await characterApi.save(
      { visibility: value, review_visibility: value },
      current.id,
    );
    if (entry.data.value?.id === data.id) entry.data.value = { ...entry.data.value, ...data };
    toast.success(`Privacidade: ${audiences[value].label}.`);
  } catch (error) {
    toast.error(errorMessage(error));
  }
}

const editing = ref(false);
function onSaved(updated: CharacterEntry) {
  const added = !entry.data.value;
  entry.data.value = updated;
  editing.value = false;
  toast.success(added ? 'Adicionado aos seus personagens.' : 'Avaliação salva.');
}

// Mesma remoção da biblioteca: confirma, some na hora e só vai para a API se ninguém desfizer.
const { confirm } = useConfirm();
async function remove() {
  const removed = entry.data.value;
  if (!removed) return;
  const ok = await confirm({
    title: `Remover "${character.data.value?.name}" dos seus personagens?`,
    message: 'Sua nota e suas resenhas dele(a) também serão apagadas.',
    action: 'Remover',
    danger: true,
  });
  if (!ok) return;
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
  <section class="flex flex-col gap-10 page-x py-8 md:py-10">
    <nav class="-mb-5 flex min-w-0 items-center gap-3 text-sm text-muted" aria-label="Trilha">
      <RouterLink :to="backRoute" class="tap shrink-0 transition-colors hover:text-accent">
        ← {{ isMe ? 'Personagens' : `Personagens de ${name}` }}
      </RouterLink>
      <span aria-hidden="true">/</span>
      <span class="min-w-0 truncate text-ink-strong">{{ character.data.value?.name ?? '…' }}</span>
    </nav>

    <AsyncState
      page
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
              <h1 class="text-2xl font-bold text-ink-strong md:text-4xl">
                {{ character.data.value.name }}
              </h1>
              <p v-if="character.data.value.name_kanji" class="text-muted">
                {{ character.data.value.name_kanji }}
              </p>
              <div
                v-if="nicknames.length || can('character.nicknames.manage')"
                class="flex flex-wrap items-center gap-1.5 text-sm"
              >
                <template v-if="nicknames.length">
                  <span class="mr-0.5 text-muted">Também conhecido como</span>
                  <span
                    v-for="nickname in shownNicknames"
                    :key="nickname"
                    class="rounded-full border border-line px-2.5 py-0.5 text-[0.8125rem] font-semibold"
                  >
                    {{ nickname }}
                  </span>
                  <button
                    v-if="nicknames.length > shownNicknames.length"
                    type="button"
                    class="rounded-full border border-dashed border-line px-2.5 py-0.5 text-[0.8125rem] text-muted focus-ring hover:text-ink"
                    :aria-label="`Mostrar mais ${nicknames.length - shownNicknames.length} apelidos`"
                    @click="allNicknames = true"
                  >
                    +{{ nicknames.length - shownNicknames.length }}
                  </button>
                </template>
                <RouterLink
                  v-if="can('character.nicknames.manage')"
                  :to="{ name: 'admin-nicknames', query: { personagem: character.data.value.id } }"
                  class="inline-flex items-center gap-1 text-[0.8125rem] font-semibold text-accent hover:underline"
                  :class="{ 'ms-1.5': nicknames.length > 0 }"
                >
                  <AppIcon name="pencil" class="size-3.5" />
                  {{ nicknames.length ? 'Editar apelidos' : 'Adicionar apelidos' }}
                </RouterLink>
              </div>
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
                :tier="entry.data.value.tier"
                :score-label="isMe ? 'Sua nota' : `Nota de ${name}`"
              />
              <OwnedMark v-if="isMe && entry.data.value">Nos meus personagens</OwnedMark>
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
                  :icon="entry.data.value ? 'pencil' : 'plus'"
                  :disabled="!isVerified"
                  @click="editing = true"
                >
                  <template v-if="entry.data.value">{{ rateLabel(entry.data.value) }}</template>
                  <!-- No celular só "Adicionar", para caber numa linha; o leitor de tela ouve tudo. -->
                  <span v-else>
                    Adicionar<span class="max-sm:sr-only"> aos meus personagens</span>
                  </span>
                </BaseButton>
                <FavoriteButton
                  subject="personagem"
                  class="p-2!"
                  :active="!!character.data.value.viewer_favorited"
                  :disabled="favorite.pending.value || !isVerified"
                  @click="favorite.run"
                />
                <ActionMenu
                  bordered
                  :label="`Mais opções de ${character.data.value.name}`"
                  :items="[
                    {
                      label: 'Adicionar a uma coleção',
                      icon: 'plus',
                      disabled: !isVerified,
                      run: () => (collecting = true),
                    },
                    ...(isMe && entry.data.value
                      ? [
                          {
                            label: `Privacidade: ${audiences[entry.data.value.visibility].label}`,
                            icon: entry.data.value.visibility === 'private' ? 'lock' : 'eye',
                            disabled: !isVerified || !privacy.data.value,
                            run: () => (choosingAudience = true),
                          } as const,
                        ]
                      : []),
                    { label: 'Compartilhar', icon: 'share', run: () => (sharing = true) },
                    ...(isMe && entry.data.value
                      ? [
                          {
                            label: 'Remover dos meus personagens',
                            icon: 'trash',
                            danger: true,
                            disabled: !isVerified,
                            run: remove,
                          } as const,
                        ]
                      : []),
                  ]"
                />
                <AudienceDialog
                  :open="choosingAudience"
                  :item-name="character.data.value.name"
                  :allowed="privacy.data.value?.allowed_visibilities ?? []"
                  :current="entry.data.value?.visibility"
                  @close="choosingAudience = false"
                  @pick="setAudience"
                />
                <ShareDialog
                  :open="sharing"
                  :attachment="{ type: 'character', id: character.data.value.id }"
                  :item-name="character.data.value.name"
                  @close="sharing = false"
                />
                <AddToCollectionDialog
                  :open="collecting"
                  kind="character"
                  :item-id="character.data.value.id"
                  :item-name="character.data.value.name"
                  @close="collecting = false"
                />
              </div>
              <p
                v-if="favorite.error.value"
                class="text-sm text-red-600 dark:text-red-400"
                role="alert"
              >
                {{ favorite.error.value }}
              </p>
            </template>
          </div>
        </div>

        <!-- Minha resenha -->
        <section v-if="review" class="flex flex-col gap-4">
          <h2 class="text-lg font-bold md:text-xl">
            {{ isMe ? 'Minha resenha' : `Resenha de ${name}` }}
          </h2>
          <ReviewBlock
            :text="review.review"
            :meta="`Escrita em ${formatDate(review.created_at, 'long')}`"
            :spoiler="review.contains_spoilers"
            :owner-id="isMe ? user?.id : ownerId"
          >
            <template v-if="isMe && isVerified" #actions>
              <button
                type="button"
                class="tap underline-offset-4 transition-colors hover:text-ink hover:underline"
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
            <h2 class="text-lg font-bold md:text-xl">Citações</h2>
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
              <SpoilerGuard :spoiler="quote.is_spoiler">
                <blockquote class="font-serif text-lg leading-snug whitespace-pre-line">
                  <span class="me-1 font-serif text-3xl leading-none text-accent" aria-hidden="true"
                    >“</span
                  >{{ quote.text }}
                </blockquote>
              </SpoilerGuard>
              <div class="mt-auto flex items-center justify-between gap-3 text-xs text-muted">
                <span>Sugerida por {{ quoteAuthor(quote) }}</span>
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
            :character="character.data.value"
            @close="suggesting = false"
          />
        </section>

        <!-- Sobre -->
        <section v-if="about" class="flex flex-col gap-4">
          <h2 class="text-lg font-bold md:text-xl">Sobre</h2>
          <div class="max-w-3xl">
            <DescriptionBlock :description="about" empty="" />
          </div>
        </section>

        <CharacterEditor
          v-if="isMe"
          :open="editing"
          :title="character.data.value.name"
          :character-id="character.data.value.id"
          :entry="entry.data.value ?? null"
          :privacy="privacy.data.value"
          @close="editing = false"
          @saved="onSaved"
          @remove="remove"
        />
      </template>
    </AsyncState>
  </section>
</template>
