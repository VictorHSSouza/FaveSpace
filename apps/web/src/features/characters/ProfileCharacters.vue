<script setup lang="ts">
import { ref } from 'vue';
import { useUserCharacters } from './queries';
import CharacterCard from './CharacterCard.vue';
import TierBadge from '../tiers/TierBadge.vue';
import ReviewExcerpt from '../../components/work/ReviewExcerpt.vue';
import AsyncState from '../../components/ui/AsyncState.vue';
import PaginationBar from '../../components/ui/PaginationBar.vue';
const props = defineProps<{ userId: number }>();
const currentPage = ref(1);
const entries = useUserCharacters(props.userId, currentPage);
</script>
<template>
  <AsyncState
    :loading="entries.isPending.value"
    :error="entries.error.value"
    :empty="!entries.data.value?.data.length"
    empty-title="Nenhum personagem acessível"
    @retry="entries.refetch()"
    ><div class="grid gap-5 py-6 lg:grid-cols-2">
      <article
        v-for="entry in entries.data.value?.data"
        :key="entry.id"
        class="flex flex-col gap-4 rounded-xl border border-line p-4"
      >
        <CharacterCard :character="entry.character" :score="entry.score" compact /><TierBadge
          :tier="entry.tier"
        /><ReviewExcerpt
          kind="character"
          :review="entry.reviews?.find((item) => item.is_current)"
        />
      </article>
    </div>
    <PaginationBar :meta="entries.data.value?.meta" @change="currentPage = $event"
  /></AsyncState>
</template>
