<script setup lang="ts">
import { computed, ref } from 'vue';
import { hiddenReviewsApi } from '@/api';
import { useAsync } from '@/composables/useAsync';
import { useHiddenReviews } from '@/composables/useHiddenReviews';
import { useSession } from '@/composables/useSession';
import { workTitle } from '@/lib/format';
import { animeRoute } from '@/lib/library';
import AsyncState from '@/components/ui/AsyncState.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import CoverImage from '@/components/ui/CoverImage.vue';
import PaginationBar from '@/components/ui/PaginationBar.vue';

const { isVerified } = useSession();
const { busy, set } = useHiddenReviews();
const page = ref(1);
const hidden = useAsync((signal) => hiddenReviewsApi.list(page.value, signal), { watch: [page] });
const animes = computed(() => hidden.data.value?.data ?? []);

async function show(anime: (typeof animes.value)[number]) {
  if (!(await set(anime.id, false, workTitle(anime)))) return;
  // Último da página: volta uma, e a troca de página já recarrega.
  if (animes.value.length === 1 && page.value > 1) page.value--;
  else await hidden.reload();
}
</script>

<template>
  <section class="flex flex-col gap-4 py-8">
    <div>
      <h3 class="text-lg font-bold">Animes com resenhas escondidas</h3>
      <p class="text-sm text-muted">
        Você continua vendo quem assiste e as notas, mas o texto das resenhas e os comentários só
        aparecem se você pedir. Para esconder, use o menu de três pontos na página do anime ou
        embaixo de uma resenha.
      </p>
    </div>
    <AsyncState
      :loading="hidden.loading.value && !hidden.data.value"
      :error="hidden.error.value"
      :empty="!animes.length"
      empty-text="Você não escondeu as resenhas de nenhum anime."
      @retry="hidden.reload"
    >
      <ul class="flex flex-col">
        <li
          v-for="anime in animes"
          :key="anime.id"
          class="flex items-center gap-4 border-b border-line py-4 last:border-b-0"
        >
          <RouterLink
            :to="animeRoute(anime.id)"
            class="group flex min-w-0 flex-1 items-center gap-4 rounded-lg focus-ring"
          >
            <CoverImage
              :src="anime.image"
              :alt="workTitle(anime)"
              class="h-16 w-11 shrink-0 rounded-md"
            />
            <span class="line-clamp-2 font-semibold text-ink-strong group-hover:text-accent">
              {{ workTitle(anime) }}
            </span>
          </RouterLink>
          <BaseButton
            size="sm"
            variant="outline"
            :loading="busy === anime.id"
            :disabled="!isVerified"
            :aria-label="`Mostrar resenhas de ${workTitle(anime)}`"
            @click="show(anime)"
          >
            Mostrar
          </BaseButton>
        </li>
      </ul>
      <PaginationBar
        v-if="hidden.data.value"
        :page="hidden.data.value.meta.current_page"
        :last-page="hidden.data.value.meta.last_page"
        @change="page = $event"
      />
    </AsyncState>
  </section>
</template>
