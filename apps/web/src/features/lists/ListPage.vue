<script setup lang="ts">
import { computed, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { useQuery } from '@tanstack/vue-query';
import { Heart, Star, Pencil, Globe, Lock } from 'lucide-vue-next';
import { currentUser } from '../auth/session';
import { resource, send, message } from '../../lib/http';
import { queryClient } from '../../lib/query';
import { notify } from '../../lib/feedback';
import { score, safeUrl } from '../../lib/format';
import type { ListEntry } from '../../types/api';
import AsyncState from '../../components/ui/AsyncState.vue';
import ConfirmDialog from '../../components/ui/ConfirmDialog.vue';
import ListEditor from './ListEditor.vue';
import SeasonEditor from './SeasonEditor.vue';
import HistoryPanel from './HistoryPanel.vue';
const route = useRoute(),
  router = useRouter(),
  id = Number(route.params.id);
const list = useQuery({
  queryKey: ['list', id],
  queryFn: ({ signal }) => resource<ListEntry>(`/anime/lists/${id}`, signal),
});
const openSeasons = ref(new Set<number>());
function toggleSeason(event: Event, id: number) {
  const next = new Set(openSeasons.value);
  if ((event.target as HTMLDetailsElement).open) next.add(id);
  else next.delete(id);
  openSeasons.value = next;
}
const owner = computed(() => list.data.value?.user_id === currentUser.value?.id);
const editing = ref(false),
  removing = ref(false),
  busy = ref(false);
async function remove() {
  busy.value = true;
  try {
    await send('delete', `/anime/lists/${id}`);
    await queryClient.invalidateQueries({
      predicate: (q) => ['lists', 'feed', 'favorites'].includes(String(q.queryKey[0])),
    });
    await router.push('/minha-lista');
    notify('Lista removida.');
  } catch (error) {
    notify(message(error), true);
  } finally {
    busy.value = false;
  }
}
async function favorite() {
  busy.value = true;
  try {
    await send(
      list.data.value?.viewer_favorited ? 'delete' : 'post',
      `/anime/lists/${id}/favorite`,
    );
    await list.refetch();
    await queryClient.invalidateQueries({ queryKey: ['favorites'] });
    notify('Favoritos atualizados.');
  } catch (error) {
    notify(message(error), true);
  } finally {
    busy.value = false;
  }
}
</script>
<template>
  <RouterLink class="back-link" to="/minha-lista">← Minhas histórias</RouterLink
  ><AsyncState :loading="list.isPending.value" :error="list.error.value" @retry="list.refetch()"
    ><template v-if="list.data.value"
      ><div class="page-heading">
        <div>
          <span class="eyebrow"
            ><Globe v-if="list.data.value.is_public" :size="14" /><Lock v-else :size="14" />{{
              list.data.value.is_public ? 'LISTA PÚBLICA' : 'SÓ VOCÊ'
            }}</span
          >
          <h1>{{ list.data.value.franchise.title }}</h1>
          <span class="inline-score"
            ><Star :size="16" />{{ score(list.data.value.score) }} / 10
            <small>{{
              list.data.value.score_manual ? '· sua nota' : '· média das temporadas'
            }}</small></span
          >
        </div>
        <div class="actions">
          <button v-if="owner" class="button" @click="editing = !editing">
            <Pencil :size="16" />{{ editing ? 'Fechar edição' : 'Atualizar lista' }}</button
          ><button
            v-if="list.data.value.is_public"
            class="button secondary"
            :disabled="busy"
            :aria-pressed="!!list.data.value.viewer_favorited"
            @click="favorite"
          >
            <Heart :size="17" />{{
              list.data.value.viewer_favorited ? 'Favoritada' : 'Favoritar lista'
            }}
          </button>
        </div>
      </div>
      <section v-if="editing && owner" class="panel padded">
        <ListEditor :entry="list.data.value" @cancel="editing = false" @saved="editing = false" />
      </section>
      <div class="section-heading">
        <h2>Suas temporadas</h2>
        <RouterLink class="text-link" :to="`/franquias/${list.data.value.franchise_id}`"
          >Ver franquia →</RouterLink
        >
      </div>
      <details
        v-for="season in list.data.value.seasons"
        :key="season.id"
        class="panel season-details"
        @toggle="toggleSeason($event, season.id)"
      >
        <summary>
          <img v-if="safeUrl(season.anime.image)" :src="safeUrl(season.anime.image)" alt="" /><span
            ><strong>{{ season.anime.title }}</strong
            ><small
              >{{ season.progress ?? 0 }} episódios · nota {{ score(season.score) }}</small
            ></span
          ><span>+</span>
        </summary>
        <div v-if="openSeasons.has(season.id)" class="padded">
          <SeasonEditor
            v-if="owner"
            :key="season.updated_at"
            :list-id="id"
            :season="season"
            :completed="list.data.value.status?.status === 'Completed'"
          /><HistoryPanel :list-id="id" :season-id="season.id" :owner="owner" />
        </div>
      </details>
      <HistoryPanel :list-id="id" :owner="owner" /><button
        v-if="owner"
        class="text-link danger"
        @click="removing = true"
      >
        Remover esta franquia da minha lista</button
      ><ConfirmDialog
        :open="removing"
        title="Remover esta lista?"
        :busy="busy"
        @close="removing = false"
        @confirm="remove"
        ><p>
          As notas, reviews e interações desta lista serão removidas. Esta ação não pode ser
          desfeita.
        </p></ConfirmDialog
      ></template
    ></AsyncState
  >
</template>
