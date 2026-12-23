<script setup lang="ts">
import { computed, ref } from 'vue';
import { RouterLink, useRoute, useRouter } from 'vue-router';
import { characterApi, libraryApi, profileApi } from '@/api';
import type { Profile } from '@/api/types';
import { useAsync } from '@/composables/useAsync';
import { useSession } from '@/composables/useSession';
import { useToast } from '@/composables/useToast';
import { entryView } from '@/lib/library';
import { vReveal } from '@/lib/reveal';
import AsyncState from '@/components/ui/AsyncState.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import SectionHeader from '@/components/ui/SectionHeader.vue';
import SkeletonGrid from '@/components/ui/SkeletonGrid.vue';
import UserAvatar from '@/components/ui/UserAvatar.vue';
import AppIcon from '@/components/ui/AppIcon.vue';
import AvatarDialog from '@/components/social/AvatarDialog.vue';
import CoverCard from '@/components/anime/CoverCard.vue';
import CoverCarousel from '@/components/ui/CoverCarousel.vue';
import CharacterGrid from '@/components/character/CharacterGrid.vue';
import ChallengeHighlights from '@/components/challenge/ChallengeHighlights.vue';
import AchievementBadges from '@/components/social/AchievementBadges.vue';
import CollectionsShelf from '@/components/collection/CollectionsShelf.vue';
import CompatibilityBadge from '@/components/social/CompatibilityBadge.vue';
import FollowButton from '@/components/social/FollowButton.vue';
import MessageButton from '@/components/messages/MessageButton.vue';
import ProfileEditor from '@/components/social/ProfileEditor.vue';
import ProfileMenu from '@/components/social/ProfileMenu.vue';
import { textNotice } from '@/lib/spoiler';

/** Sem `id` é o próprio perfil (/perfil); com `id`, o de outra pessoa (/perfil/:id). */
const props = defineProps<{ id?: string }>();
const session = useSession();
const toast = useToast();

const userId = computed(() => (props.id ? Number(props.id) : undefined));
const isMe = computed(() => !userId.value || userId.value === session.user.value?.id);

const profile = useAsync(
  (signal) => profileApi.show(isMe.value ? undefined : userId.value, signal),
  {
    watch: [userId],
  },
);
// Indefinido enquanto a API não informar: aí o menu com "Bloquear" nem aparece.
const blocked = computed(() => profile.data.value?.viewer_blocked);
const canView = computed(() => isMe.value || !!profile.data.value?.can_view_content);

// Animes: a própria biblioteca tem link para a página do anime; a dos outros é só vitrine.
const animes = useAsync(
  async (signal) => {
    const page = isMe.value
      ? await libraryApi.list(1, { sort: 'score', order: 'desc', view: 'card' }, signal)
      : await profileApi.library(userId.value!, signal);
    const items = page.data
      .filter((entry) => entry.score != null)
      .map((entry) => entryView(entry, { userId: isMe.value ? undefined : userId.value }));
    return { items, total: page.meta.total };
  },
  { watch: [userId] },
);
const characters = useAsync(
  (signal) =>
    characterApi.library(
      1,
      { sort: 'score', order: 'desc' },
      signal,
      isMe.value ? undefined : userId.value,
    ),
  { watch: [userId] },
);

// Atalhos para o que a pessoa colecionou (as mesmas telas, só leitura para os outros).
const shelves = computed(() => {
  const id = userId.value;
  return isMe.value
    ? {
        library: '/biblioteca',
        tiers: '/tiers',
        characters: '/personagens',
      }
    : {
        library: { name: 'user-library', params: { id } },
        tiers: { name: 'user-tiers', params: { id } },
        characters: { name: 'user-characters', params: { id } },
      };
});
const shelfLinks = computed(() => [
  { label: 'Biblioteca', to: shelves.value.library },
  { label: 'Tier list', to: shelves.value.tiers },
  { label: 'Personagens', to: shelves.value.characters },
  {
    label: 'Estatísticas',
    to: { name: 'stats', params: isMe.value ? {} : { id: userId.value } },
  },
]);

const connections = (aba: string) => ({
  name: 'connections',
  params: isMe.value ? {} : { id: userId.value },
  query: { aba },
});
const counters = computed(() => [
  // Em perfil fechado a API devolve a lista vazia: o total é desconhecido, não zero.
  {
    value: canView.value ? animes.data.value?.total : undefined,
    label: animes.data.value?.total === 1 ? 'anime' : 'animes',
  },
  {
    value: profile.data.value?.followers_count,
    label: profile.data.value?.followers_count === 1 ? 'seguidor' : 'seguidores',
    to: canView.value ? connections('seguidores') : undefined,
  },
  {
    value: profile.data.value?.following_count,
    label: 'seguindo',
    to: canView.value ? connections('seguindo') : undefined,
  },
]);

// No próprio perfil, avisa dos pedidos para seguir que esperam resposta.
const requests = useAsync(
  (signal) => (isMe.value ? profileApi.requests('received', 1, signal) : Promise.resolve(null)),
  { watch: [userId] },
);
const pendingRequests = computed(() => requests.data.value?.meta.total ?? 0);

const route = useRoute();
const router = useRouter();
// "Escreva sua bio" (Primeiros passos) chega com ?editar=perfil e já abre o editor.
const editing = ref(isMe.value && route.query.editar === 'perfil');
if (route.query.editar !== undefined)
  void router.replace({ query: { ...route.query, editar: undefined } });
function onSaved(updated: Profile) {
  profile.data.value = updated;
  if (session.user.value) session.user.value = { ...session.user.value, name: updated.name };
  editing.value = false;
  toast.success('Perfil atualizado.');
}

const choosingPhoto = ref(false);
function onAvatar(avatar: string | null) {
  if (profile.data.value) profile.data.value = { ...profile.data.value, avatar };
  toast.success(avatar ? 'Foto atualizada.' : 'Foto removida.');
}

// Seguir muda contadores e o que fica visível: recarrega o perfil e as vitrines.
const onFollowChanged = () =>
  void Promise.all([profile.reload(), animes.reload(), characters.reload()]);
</script>

<template>
  <section class="flex flex-col divide-y divide-line page-x py-8 md:py-10">
    <AsyncState
      page
      :loading="profile.loading.value && !profile.data.value"
      :error="profile.error.value"
      @retry="profile.reload"
    >
      <template v-if="profile.data.value">
        <!-- Cabeçalho -->
        <header class="flex flex-col gap-6 pb-8 sm:flex-row sm:items-center">
          <!-- No próprio perfil, a foto é o atalho para trocá-la: a câmera aparece ao passar o mouse. -->
          <button
            v-if="isMe && session.isVerified.value"
            type="button"
            class="group relative self-start rounded-3xl focus-ring sm:self-auto"
            :aria-label="
              profile.data.value.avatar ? 'Trocar foto de perfil' : 'Adicionar foto de perfil'
            "
            @click="choosingPhoto = true"
          >
            <UserAvatar
              :name="profile.data.value.name"
              :src="profile.data.value.avatar"
              size="lg"
            />
            <span
              class="absolute inset-0 grid place-items-center rounded-3xl bg-black/55 text-white opacity-0 transition-opacity group-hover:opacity-100 group-focus-visible:opacity-100"
              aria-hidden="true"
            >
              <span class="flex flex-col items-center gap-1 text-xs font-semibold">
                <AppIcon name="camera" class="size-8" />
                {{ profile.data.value.avatar ? 'Trocar foto' : 'Adicionar foto' }}
              </span>
            </span>
            <!-- Sem mouse (celular), a câmera fica sempre à vista, num canto. -->
            <span
              class="absolute -right-1 -bottom-1 grid size-9 place-items-center rounded-full border-2 border-gray-900 bg-brand text-on-brand [@media(hover:hover)]:hidden"
              aria-hidden="true"
            >
              <AppIcon name="camera" class="size-5" />
            </span>
          </button>
          <UserAvatar
            v-else
            :name="profile.data.value.name"
            :src="profile.data.value.avatar"
            size="lg"
          />
          <div class="flex min-w-0 flex-1 flex-col gap-4">
            <div class="flex flex-col gap-1">
              <p class="text-xs font-bold tracking-widest text-accent uppercase">
                {{ isMe ? 'Seu perfil' : 'Perfil' }}
              </p>
              <h1 class="text-2xl font-bold break-words text-ink-strong md:text-4xl">
                {{ profile.data.value.name }}
              </h1>
              <p v-if="profile.data.value.username" class="text-muted">
                @{{ profile.data.value.username }}
                <span
                  v-if="!isMe && profile.data.value.follows_viewer"
                  class="ms-2 rounded-full bg-hover px-2 py-0.5 text-xs"
                >
                  segue você
                </span>
              </p>
            </div>
            <CompatibilityBadge
              v-if="!isMe && userId && !blocked"
              :user-id="userId"
              :name="profile.data.value.name"
            />
            <p v-if="profile.data.value.bio" class="max-w-2xl leading-relaxed whitespace-pre-line">
              {{ profile.data.value.bio }}
            </p>
            <p v-if="!blocked" class="flex flex-wrap gap-6 text-sm">
              <component
                :is="counter.to ? RouterLink : 'span'"
                v-for="counter in counters"
                :key="counter.label"
                :to="counter.to"
                class="flex gap-1.5"
                :class="counter.to && 'group tap rounded focus-ring'"
              >
                <strong class="font-semibold text-ink-strong tabular-nums">
                  {{ counter.value ?? '–' }}
                </strong>
                <span class="text-muted group-hover:text-accent">{{ counter.label }}</span>
              </component>
            </p>
            <nav
              v-if="canView"
              class="flex flex-wrap gap-x-5 gap-y-2 text-sm"
              aria-label="Coleções"
            >
              <RouterLink
                v-for="link in shelfLinks"
                :key="link.label"
                :to="link.to"
                class="tap rounded font-semibold underline decoration-line decoration-2 underline-offset-4 focus-ring hover:text-accent hover:decoration-brand-strong"
              >
                {{ link.label }}
              </RouterLink>
            </nav>
            <RouterLink
              v-if="isMe && pendingRequests"
              :to="connections('pedidos')"
              class="self-start rounded-full bg-brand/30 px-3 py-1 text-sm font-medium text-accent hover:bg-brand/50"
            >
              {{ pendingRequests === 1 ? '1 pedido' : `${pendingRequests} pedidos` }} para seguir
              você →
            </RouterLink>
          </div>
          <div class="flex shrink-0 flex-wrap items-center gap-2 sm:self-start">
            <BaseButton
              v-if="isMe"
              variant="outline"
              icon="pencil"
              :disabled="!session.isVerified.value"
              @click="editing = true"
            >
              Editar perfil
            </BaseButton>
            <template v-else>
              <template v-if="!blocked">
                <FollowButton :profile="profile.data.value" @changed="onFollowChanged" />
                <MessageButton :user-id="profile.data.value.id" />
              </template>
              <ProfileMenu
                v-if="blocked !== undefined"
                :profile="profile.data.value"
                @changed="onFollowChanged"
              />
            </template>
          </div>
        </header>

        <AchievementBadges
          v-if="!blocked"
          :user-id="profile.data.value.id"
          :is-me="isMe"
          class="border-t border-line py-8"
        />

        <p v-if="!canView" class="py-12 text-muted">
          <template v-if="blocked">
            Você bloqueou {{ profile.data.value.name }}. Vocês não veem as publicações um do outro
            nem trocam mensagens.
          </template>
          <template v-else-if="profile.data.value.viewer_follow_requested">
            Pedido enviado. Os animes e personagens mais bem avaliados aparecem quando
            {{ profile.data.value.name }} aprovar.
          </template>
          <template v-else>
            Este perfil é privado. Siga {{ profile.data.value.name }} para ver os animes e
            personagens mais bem avaliados.
          </template>
        </p>

        <template v-else>
          <!-- Animes mais bem avaliados -->
          <div class="flex flex-col gap-5 py-8">
            <SectionHeader
              title="Animes mais bem avaliados"
              :to="shelves.library"
              link-label="Ver biblioteca"
            />
            <AsyncState
              :loading="animes.loading.value"
              :error="animes.error.value"
              :empty="!animes.data.value?.items.length"
              :empty-text="isMe ? 'Você ainda não deu notas.' : 'Nenhum anime avaliado à vista.'"
              @retry="animes.reload"
            >
              <template #loading><SkeletonGrid :count="5" /></template>
              <CoverCarousel
                v-slot="{ item: entry, index }"
                :items="animes.data.value?.items.slice(0, 15) ?? []"
                :item-key="(entry) => entry.id"
                label="Animes mais bem avaliados"
              >
                <CoverCard
                  v-reveal="index"
                  :to="entry.to"
                  :title="entry.title"
                  :image="entry.image"
                  :score="entry.score"
                  :subtitle="entry.meta"
                  :text="entry.review"
                  :notice="
                    textNotice({ ...entry, spoiler: entry.reviewSpoiler }, session.user.value)
                  "
                />
              </CoverCarousel>
            </AsyncState>
          </div>

          <!-- Personagens -->
          <div class="flex flex-col gap-5 py-8">
            <SectionHeader title="Personagens mais bem avaliados" :to="shelves.characters" />
            <AsyncState
              :loading="characters.loading.value"
              :error="characters.error.value"
              :empty="!characters.data.value?.data.length"
              empty-text="Nenhum personagem avaliado ainda."
              @retry="characters.reload"
            >
              <template #loading><SkeletonGrid :count="6" /></template>
              <CharacterGrid
                :characters="
                  (characters.data.value?.data ?? [])
                    .slice(0, 12)
                    .map((entry) => ({ ...entry.character, score: entry.score }))
                "
                :user-id="isMe ? undefined : userId"
              />
            </AsyncState>
          </div>

          <!-- Coleções temáticas -->
          <CollectionsShelf
            :user-id="profile.data.value.id"
            :is-me="isMe"
            :name="profile.data.value.name"
            class="py-8"
          />

          <!-- Desafios: o 1º lugar de cada Top -->
          <ChallengeHighlights
            :user-id="profile.data.value.id"
            :is-me="isMe"
            :name="profile.data.value.name"
            class="py-8"
          />
        </template>

        <ProfileEditor
          v-if="isMe"
          :open="editing"
          :profile="profile.data.value"
          @close="editing = false"
          @saved="onSaved"
          @avatar="onAvatar"
        />
        <AvatarDialog
          v-if="isMe"
          :open="choosingPhoto"
          :name="profile.data.value.name"
          :current="profile.data.value.avatar"
          @close="choosingPhoto = false"
          @changed="onAvatar"
        />
      </template>
    </AsyncState>
  </section>
</template>
