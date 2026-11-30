<script setup lang="ts">
import { ArrowRight, Library } from 'lucide-vue-next';
import { computed, ref } from 'vue';
import CharacterCard from '../characters/CharacterCard.vue';
import RandomQuote from '../quotes/RandomQuote.vue';
import { useCharacterLibrary } from '../characters/queries';
import { usePersonalHome } from './usePersonalHome';
import { score } from '../../lib/format';
import ButtonLink from '../../components/ui/ButtonLink.vue';
import AppButton from '../../components/ui/AppButton.vue';
import AsyncState from '../../components/ui/AsyncState.vue';
import CoverImage from '../../components/ui/CoverImage.vue';
import WorkCard from '../../components/work/WorkCard.vue';
const { library, perfect, favorites, featured, featuredWork, cards } = usePersonalHome();
const characters = useCharacterLibrary(ref(1), ref({ sort: 'score', order: 'desc' }));
const characterCards = computed(() => characters.data.value?.data.slice(0, 4) ?? []);
</script>
<template>
  <section
    class="grid items-center gap-12 border-b border-line py-4 pb-16 sm:grid-cols-[minmax(0,1.6fr)_minmax(0,1fr)] lg:gap-20 lg:py-4 lg:pb-16 xl:min-h-[560px]"
  >
    <div>
      <p class="mb-5 text-sm font-semibold text-accent">✦ seu espaço para favoritos</p>
      <h1 class="text-4xl leading-[1.1] font-bold tracking-tight sm:text-5xl xl:text-7xl">
        O que você ama <span class="block text-hero-muted">fala por você.</span>
      </h1>
      <p class="mt-4 max-w-xl leading-relaxed lg:text-lg">
        Monte sua biblioteca de animes, dê notas, crie tiers, escreva reviews e descubra o gosto de
        outras pessoas.
      </p>
      <div class="mt-8 flex flex-wrap gap-3">
        <ButtonLink to="/minha-lista" variant="primary">Montar minha biblioteca</ButtonLink
        ><ButtonLink to="/explorar">Explorar animes</ButtonLink>
      </div>
      <dl
        class="mt-8 flex flex-wrap gap-x-8 gap-y-4 text-xs text-muted"
        aria-label="Resumo da sua coleção"
      >
        <div class="flex flex-row-reverse items-center gap-1.5">
          <dt>Obras na biblioteca</dt>
          <dd class="font-semibold text-ink">{{ library.data.value?.meta.total ?? '—' }}</dd>
        </div>
        <div class="flex flex-row-reverse items-center gap-1.5">
          <dt>Favoritos</dt>
          <dd class="font-semibold text-ink">{{ favorites.data.value?.meta.total ?? '—' }}</dd>
        </div>
        <div class="flex flex-row-reverse items-center gap-1.5">
          <dt>Notas 10</dt>
          <dd class="font-semibold text-ink">{{ perfect.data.value?.meta.total ?? '—' }}</dd>
        </div>
      </dl>
      <div
        v-if="library.error.value || perfect.error.value"
        class="mt-4 text-sm text-muted"
        role="status"
      >
        Não foi possível carregar todo o resumo.<AppButton
          variant="ghost"
          size="sm"
          @click="
            library.refetch();
            perfect.refetch();
          "
          >Tentar novamente</AppButton
        >
      </div>
    </div>
    <div class="mx-auto w-full max-w-64 px-4 py-4 lg:max-w-80 xl:max-w-[350px]">
      <RouterLink
        v-if="featured && featuredWork"
        :to="`/listas/${featured.id}`"
        :aria-label="`Sua maior nota: ${featuredWork.title}`"
        class="relative block motion-safe:rotate-4 motion-safe:transition-transform motion-safe:duration-300 motion-safe:hover:rotate-0"
      >
        <CoverImage
          class="aspect-[2/3] h-auto w-full rounded-2xl border border-line"
          :src="featuredWork.image"
          :title="featuredWork.title"
          priority
        />
        <span
          class="absolute -right-2 bottom-[5%] rounded-xl bg-slate-900 px-4 py-2 text-lg font-bold text-lime-300 shadow-lg sm:-right-5"
          >★ {{ score(featured.score) }}<span class="sr-only">Sua nota pessoal</span></span
        >
        <p class="mt-4 text-center text-sm font-medium wrap-anywhere">{{ featuredWork.title }}</p>
      </RouterLink>
      <div
        v-else
        class="flex aspect-[2/3] flex-col items-center justify-center gap-4 rounded-2xl border border-dashed border-line px-6 text-center text-muted"
      >
        <Library class="size-12" />
        <p class="text-sm">
          {{
            library.isPending.value
              ? 'Carregando sua coleção…'
              : 'Sua próxima obra favorita começa na biblioteca.'
          }}
        </p>
      </div>
    </div>
  </section>
  <section class="py-10 sm:py-12">
    <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
      <h2 class="text-xl font-bold tracking-tight lg:text-2xl xl:text-3xl 2xl:text-5xl">
        Animes favoritos
      </h2>
      <ButtonLink to="/favoritos" variant="ghost"
        >Ver todos<ArrowRight class="size-4"
      /></ButtonLink>
    </div>
    <AsyncState
      :loading="favorites.isPending.value"
      :error="favorites.error.value"
      :empty="!cards.length"
      empty-title="Seus favoritos ficam aqui"
      @retry="favorites.refetch()"
      ><template #empty
        ><p>Favorite obras do catálogo ou listas para encontrá-las neste espaço.</p>
        <ButtonLink to="/explorar">Explorar catálogo</ButtonLink></template
      >
      <div class="grid grid-cols-[repeat(auto-fill,minmax(min(100%,220px),1fr))] gap-5">
        <WorkCard v-for="work in cards" :key="`${work.kind}-${work.id}`" :work="work" /></div
    ></AsyncState>
  </section>
  <section class="border-t border-line py-8 sm:py-10">
    <div class="mb-10 flex flex-wrap items-center justify-between gap-4">
      <h2 class="text-xl font-bold lg:text-2xl xl:text-3xl 2xl:text-5xl">Personagens favoritos</h2>
      <ButtonLink to="/personagens?aba=biblioteca" variant="ghost"
        >Ver mais<ArrowRight class="size-4"
      /></ButtonLink>
    </div>
    <div class="grid items-stretch gap-4 lg:grid-cols-[minmax(0,7fr)_minmax(0,4fr)]">
      <AsyncState
        :loading="characters.isPending.value"
        :error="characters.error.value"
        :empty="!characterCards.length"
        empty-title="Sua biblioteca de personagens começa aqui"
        @retry="characters.refetch()"
        ><template #empty
          ><p>Adicione personagens para reunir suas notas e resenhas.</p>
          <ButtonLink to="/personagens">Explorar personagens</ButtonLink></template
        >
        <div class="grid content-start gap-4 xl:grid-cols-2">
          <CharacterCard
            v-for="entry in characterCards"
            :key="entry.id"
            :character="entry.character"
            :score="entry.score"
            compact
          /></div
      ></AsyncState>
      <RandomQuote />
    </div>
  </section>
  <section class="flex flex-wrap items-center justify-between gap-5 border-t border-line py-8">
    <div>
      <h2 class="text-xl font-semibold">O que seus amigos estão assistindo?</h2>
      <p class="mt-2 text-sm text-muted">Acompanhe notas e reviews nas atividades.</p>
    </div>
    <ButtonLink to="/atividades">Ver atividades<ArrowRight class="size-4" /></ButtonLink>
  </section>
</template>
