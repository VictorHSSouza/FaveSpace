<script setup lang="ts">
import { computed, ref } from 'vue';
import { characterApi, libraryApi, profileApi } from '@/api';
import type { Profile } from '@/api/types';
import { useAction, useAsync } from '@/composables/useAsync';
import { useSession } from '@/composables/useSession';
import { useToast } from '@/composables/useToast';
import { entryView } from '@/lib/library';
import { vReveal } from '@/lib/reveal';
import AsyncState from '@/components/ui/AsyncState.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import SectionHeader from '@/components/ui/SectionHeader.vue';
import SkeletonGrid from '@/components/ui/SkeletonGrid.vue';
import UserAvatar from '@/components/ui/UserAvatar.vue';
import CoverCard from '@/components/anime/CoverCard.vue';
import CharacterTile from '@/components/character/CharacterTile.vue';
import ProfileEditor from '@/components/social/ProfileEditor.vue';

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
const canView = computed(() => isMe.value || !!profile.data.value?.can_view_content);

// Animes: a própria biblioteca tem link para a página do anime; a dos outros é só vitrine.
const animes = useAsync(
  async (signal) => {
    const page = isMe.value
      ? await libraryApi.list(1, { sort: 'score', order: 'desc' }, signal)
      : await profileApi.library(userId.value!, signal);
    const items = page.data
      .filter((entry) => entry.score != null)
      .map((entry) => ({ ...entryView(entry), to: isMe.value ? entryView(entry).to : undefined }));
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

const counters = computed(() => [
  // Em perfil fechado a API devolve a lista vazia: o total é desconhecido, não zero.
  { value: canView.value ? animes.data.value?.total : undefined, label: 'animes' },
  { value: profile.data.value?.followers_count, label: 'seguidores' },
  { value: profile.data.value?.following_count, label: 'seguindo' },
]);

const editing = ref(false);
function onSaved(updated: Profile) {
  profile.data.value = updated;
  if (session.user.value) session.user.value = { ...session.user.value, name: updated.name };
  editing.value = false;
  toast.success('Perfil atualizado.');
}

// Perfil público segue na hora; privado gera um pedido (a API nunca duplica o pedido).
// Com o pedido pendente, o botão vira "Solicitado" e clicar nele cancela o pedido.
const follow = useAction(async () => {
  const current = profile.data.value!;
  if (current.viewer_follows || current.viewer_follow_requested) {
    await profileApi.unfollow(current.id);
    toast.info(
      current.viewer_follows ? `Você deixou de seguir ${current.name}.` : 'Pedido cancelado.',
    );
  } else {
    const { data } = await profileApi.follow(current.id);
    if (data.status === 'following') toast.success(`Agora você segue ${current.name}.`);
    else toast.info(`Pedido enviado. ${current.name} precisa aprovar.`);
  }
  await Promise.all([profile.reload(), animes.reload(), characters.reload()]);
});
const followLabel = computed(() => {
  const value = profile.data.value;
  if (value?.viewer_follows) return 'Seguindo';
  if (value?.viewer_follow_requested) return 'Solicitado';
  return value?.follows_viewer ? 'Seguir de volta' : 'Seguir';
});
const followHint = computed(() => {
  const value = profile.data.value;
  if (value?.viewer_follows) return 'Deixar de seguir';
  if (value?.viewer_follow_requested) return 'Cancelar pedido';
  return value?.visibility === 'public' ? undefined : 'Este perfil aprova quem pode seguir';
});
</script>

<template>
  <section class="flex flex-col divide-y divide-line page-x py-12 md:py-16">
    <AsyncState
      :loading="profile.loading.value && !profile.data.value"
      :error="profile.error.value"
      @retry="profile.reload"
    >
      <template v-if="profile.data.value">
        <!-- Cabeçalho -->
        <header class="flex flex-col gap-8 pb-12 sm:flex-row sm:items-center">
          <UserAvatar :name="profile.data.value.name" :src="profile.data.value.avatar" size="lg" />
          <div class="flex min-w-0 flex-1 flex-col gap-4">
            <div class="flex flex-col gap-1">
              <p class="text-sm font-bold tracking-widest text-accent uppercase">
                {{ isMe ? 'Seu perfil' : 'Perfil' }}
              </p>
              <h1 class="text-3xl font-bold break-words text-ink-strong md:text-5xl">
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
            <p v-if="profile.data.value.bio" class="max-w-2xl leading-relaxed whitespace-pre-line">
              {{ profile.data.value.bio }}
            </p>
            <dl class="flex flex-wrap gap-6 text-sm">
              <div v-for="counter in counters" :key="counter.label" class="flex gap-1.5">
                <dt class="order-2 text-muted">{{ counter.label }}</dt>
                <dd class="font-semibold text-ink-strong tabular-nums">
                  {{ counter.value ?? '–' }}
                </dd>
              </div>
            </dl>
          </div>
          <div class="flex gap-3">
            <BaseButton
              v-if="isMe"
              variant="outline"
              icon="pencil"
              :disabled="!session.isVerified.value"
              @click="editing = true"
            >
              Editar perfil
            </BaseButton>
            <BaseButton
              v-else
              :variant="
                profile.data.value.viewer_follows || profile.data.value.viewer_follow_requested
                  ? 'outline'
                  : 'primary'
              "
              :loading="follow.pending.value"
              :disabled="!session.isVerified.value"
              :title="followHint"
              @click="follow.run"
            >
              {{ followLabel }}
            </BaseButton>
          </div>
        </header>

        <p v-if="!canView" class="py-12 text-muted">
          <template v-if="profile.data.value.viewer_follow_requested">
            Pedido enviado. Os animes e personagens favoritos aparecem quando
            {{ profile.data.value.name }} aprovar.
          </template>
          <template v-else>
            Este perfil é privado. Siga {{ profile.data.value.name }} para ver os animes e
            personagens favoritos.
          </template>
        </p>

        <template v-else>
          <!-- Animes mais bem avaliados -->
          <div class="flex flex-col gap-8 py-8 md:gap-12">
            <SectionHeader
              title="Animes Favoritos"
              :to="isMe ? '/biblioteca' : undefined"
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
              <div class="cover-grid">
                <CoverCard
                  v-for="(entry, index) in animes.data.value?.items.slice(0, 10)"
                  :key="entry.id"
                  v-reveal="index"
                  :to="entry.to"
                  :title="entry.title"
                  :image="entry.image"
                  :score="entry.score"
                  :subtitle="entry.meta"
                  :text="entry.review"
                />
              </div>
            </AsyncState>
          </div>

          <!-- Personagens -->
          <div class="flex flex-col gap-8 py-8 md:gap-12">
            <SectionHeader
              title="Personagens Favoritos"
              :to="isMe ? '/personagens' : undefined"
              link-label="Ver personagens"
            />
            <AsyncState
              :loading="characters.loading.value"
              :error="characters.error.value"
              :empty="!characters.data.value?.data.length"
              empty-text="Nenhum personagem avaliado ainda."
              @retry="characters.reload"
            >
              <template #loading><SkeletonGrid :count="6" /></template>
              <ul class="grid grid-cols-[repeat(auto-fill,minmax(min(100%,150px),1fr))] gap-4">
                <li
                  v-for="(entry, index) in characters.data.value?.data.slice(0, 12)"
                  :key="entry.id"
                  v-reveal="index"
                >
                  <CharacterTile
                    :name="entry.character.name"
                    :subtitle="entry.character.name_kanji"
                    :image="entry.character.image"
                    :score="entry.score"
                    :to="{ name: 'character', params: { id: entry.character_id } }"
                  />
                </li>
              </ul>
            </AsyncState>
          </div>
        </template>

        <ProfileEditor
          v-if="isMe"
          :open="editing"
          :profile="profile.data.value"
          @close="editing = false"
          @saved="onSaved"
        />
      </template>
    </AsyncState>
  </section>
</template>
