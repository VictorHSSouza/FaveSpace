<script setup lang="ts">
import { ArrowRight, Library, Star, Heart } from 'lucide-vue-next';
import { usePersonalHome } from './usePersonalHome';
import { score } from '../../lib/format';
import ButtonLink from '../../components/ui/ButtonLink.vue';
import AppButton from '../../components/ui/AppButton.vue';
import AsyncState from '../../components/ui/AsyncState.vue';
import CoverImage from '../../components/ui/CoverImage.vue';
import WorkCard from '../../components/work/WorkCard.vue';
const { library, perfect, favorites, featured, featuredWork, cards } = usePersonalHome();
</script>
<template>
  <section
    class="grid items-center gap-12 border-b border-line py-6 pb-12 sm:grid-cols-[minmax(0,1.6fr)_minmax(0,1fr)] lg:gap-20 lg:py-12 lg:pb-16"
  >
    <div>
      <p class="mb-5 text-sm font-semibold text-accent">✦ seu espaço para favoritos</p>
      <h1
        class="text-4xl leading-[1.1] font-bold tracking-tight sm:text-5xl xl:text-6xl 2xl:text-7xl"
      >
        O que você ama <span class="block text-muted">fala por você.</span>
      </h1>
      <p class="mt-6 max-w-xl leading-relaxed text-muted">
        Monte sua biblioteca de animes, dê notas, escreva reviews e descubra o gosto de outras
        pessoas.
      </p>
      <div class="mt-8 flex flex-wrap gap-3">
        <ButtonLink to="/minha-lista" variant="primary">Minha biblioteca</ButtonLink
        ><ButtonLink to="/explorar">Explorar animes</ButtonLink>
      </div>
      <dl
        class="mt-8 flex flex-wrap gap-x-8 gap-y-4 text-xs text-muted"
        aria-label="Resumo da sua coleção"
      >
        <div class="flex items-center gap-2">
          <Library class="size-4" />
          <dt>Obras na biblioteca</dt>
          <dd class="font-semibold text-ink">{{ library.data.value?.meta.total ?? '—' }}</dd>
        </div>
        <div class="flex items-center gap-2">
          <Heart class="size-4" />
          <dt>Favoritos</dt>
          <dd class="font-semibold text-ink">{{ favorites.data.value?.meta.total ?? '—' }}</dd>
        </div>
        <div class="flex items-center gap-2">
          <Star class="size-4" />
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
    <div class="mx-auto w-full max-w-64 px-3 py-4 xl:max-w-80">
      <RouterLink
        v-if="featured && featuredWork"
        :to="`/listas/${featured.id}`"
        :aria-label="`Sua maior nota: ${featuredWork.title}`"
        class="relative block motion-safe:rotate-4"
      >
        <CoverImage
          class="aspect-[2/3] h-auto w-full rounded-2xl border border-line"
          :src="featuredWork.image"
          :title="featuredWork.title"
          priority
        />
        <span
          class="absolute right-0 bottom-5 rounded-xl bg-slate-900 px-4 py-2 text-lg font-bold text-lime-300 shadow-lg"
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
      <h2 class="text-2xl font-bold tracking-tight sm:text-3xl">Seus favoritos</h2>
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
      <div class="grid grid-cols-[repeat(auto-fill,minmax(min(100%,200px),1fr))] gap-5">
        <WorkCard v-for="work in cards" :key="`${work.kind}-${work.id}`" :work="work" /></div
    ></AsyncState>
  </section>
  <section class="flex flex-wrap items-center justify-between gap-5 border-t border-line py-8">
    <div>
      <h2 class="text-xl font-semibold">O que seus amigos estão assistindo?</h2>
      <p class="mt-2 text-sm text-muted">Acompanhe notas e reviews nas atividades.</p>
    </div>
    <ButtonLink to="/atividades">Ver atividades<ArrowRight class="size-4" /></ButtonLink>
  </section>
</template>
