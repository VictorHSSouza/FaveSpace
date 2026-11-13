<script setup lang="ts">
import { computed, ref } from 'vue';
import { useQuery } from '@tanstack/vue-query';
import { useRoute, useRouter } from 'vue-router';
import { Bookmark, Star } from 'lucide-vue-next';
import type { ListEntry, SeasonEntry } from '../../types/api';
import { resource, send } from '../../lib/http';
import { score, statusLabel, visibilityLabels } from '../../lib/format';
import { currentUser, canWrite } from '../auth/session';
import { useAction } from '../../lib/action';
import { changed } from '../../lib/query';
import CoverImage from '../../components/ui/CoverImage.vue';
import AsyncState from '../../components/ui/AsyncState.vue';
import FieldErrors from '../../components/ui/FieldErrors.vue';
import ConfirmDialog from '../../components/ui/ConfirmDialog.vue';
import ListEditor from './ListEditor.vue';
import HistoryPanel from './HistoryPanel.vue';
const route = useRoute(),
  router = useRouter(),
  id = Number(route.params.id);
const list = useQuery({
  queryKey: ['list', id],
  queryFn: ({ signal }) => resource<ListEntry>(`/anime/lists/${id}`, signal),
});
const owner = computed(() => list.data.value?.user_id === currentUser.value?.id);
const edit = ref(false),
  season = ref<SeasonEntry>(),
  historySeason = ref<SeasonEntry>(),
  historyOpen = ref(false),
  deleting = ref(false);
const { busy, error, run } = useAction();
async function favorite() {
  await run(async () => {
    await send(
      list.data.value?.viewer_favorited ? 'delete' : 'post',
      `/anime/lists/${id}/favorite`,
    );
    await changed('list', 'lists', 'favorites', 'folders', 'notifications');
  });
}
async function remove() {
  await run(async () => {
    await send('delete', `/anime/lists/${id}`);
    await changed('lists', 'feed', 'favorites');
    await router.replace('/minha-lista');
  });
}
</script>
<template>
  <header class="page-heading">
    <h1>Lista</h1>
    <button v-if="owner" class="text-button small" :disabled="!canWrite()" @click="edit = true">
      Atualizar lista
    </button>
  </header>
  <AsyncState :loading="list.isPending.value" :error="list.error.value" @retry="list.refetch()"
    ><template v-if="list.data.value"
      ><section class="content-pad stack">
        <RouterLink class="person" :to="`/franquias/${list.data.value.franchise_id}`"
          ><CoverImage
            :src="list.data.value.franchise.image"
            :title="list.data.value.franchise.title"
          />
          <div>
            <h2>{{ list.data.value.franchise.title }}</h2>
            <p class="muted small">
              {{ statusLabel(list.data.value.status?.status) }} ·
              {{ score(list.data.value.score) }} / 10
            </p>
            <span class="badge">{{ visibilityLabels[list.data.value.visibility] }}</span>
          </div></RouterLink
        ><RouterLink
          v-if="!owner"
          class="text-button small"
          :to="`/perfil/${list.data.value.user_id}`"
          >{{ list.data.value.user?.name || 'Ver perfil do autor' }}</RouterLink
        ><FieldErrors :error="error" />
        <div class="actions">
          <button
            v-if="list.data.value.visibility !== 'private'"
            class="text-button small"
            :disabled="busy || !canWrite()"
            @click="favorite"
          >
            <Bookmark />{{
              list.data.value.viewer_favorited ? 'Lista favoritada' : 'Favoritar lista'
            }}<span v-if="list.data.value.favorites_count != null">
              · {{ list.data.value.favorites_count }}</span
            ></button
          ><span v-if="list.data.value.favorite && owner" class="badge"
            ><Star />Destaque pessoal</span
          >
        </div>
        <p v-if="list.data.value.needs_review && owner" class="notice">
          Esta franquia concluída ainda precisa de uma review.
        </p>
        <div v-for="review in list.data.value.reviews" :key="review.id">
          <p class="body-text">{{ review.review }}</p>
          <RouterLink class="text-button small" :to="`/reviews/franchise/${review.id}`"
            >Ver review · versão {{ review.version_number }}</RouterLink
          >
        </div>
        <button
          class="text-button small"
          @click="
            historyOpen = !historyOpen;
            historySeason = undefined;
          "
        >
          {{ historyOpen && !historySeason ? 'Fechar histórico' : 'Histórico da franquia' }}
        </button>
      </section>
      <h2 class="section-label">Temporadas</h2>
      <article v-for="entry in list.data.value.seasons" :key="entry.id" class="row">
        <div class="row-top">
          <RouterLink class="person" :to="`/animes/${entry.anime_id}`"
            ><CoverImage
              :src="entry.anime.image || entry.anime.images?.[0]?.url"
              :title="entry.anime.title"
            />
            <div>
              <h3>{{ entry.anime.title }}</h3>
              <p class="muted small">
                {{ statusLabel(entry.status?.status) }} · {{ entry.progress ?? 0 }} episódios ·
                {{ score(entry.score) }} / 10
              </p>
            </div></RouterLink
          ><button
            v-if="owner"
            class="text-button small"
            :disabled="!canWrite()"
            @click="season = entry"
          >
            Editar
          </button>
        </div>
        <div v-for="review in entry.reviews" :key="review.id" style="margin-top: 12px">
          <p class="body-text small">{{ review.review }}</p>
          <RouterLink class="text-button small" :to="`/reviews/anime/${review.id}`"
            >Ver review</RouterLink
          >
        </div>
        <button
          class="text-button small"
          @click="
            historySeason = entry;
            historyOpen = true;
          "
        >
          Histórico da temporada
        </button>
      </article>
      <HistoryPanel
        v-if="historyOpen"
        :key="historySeason?.id || 'franchise'"
        :list-id="id"
        :season-id="historySeason?.id"
        :owner="owner"
        :completed="list.data.value.status?.status === 'Completed'"
      />
      <div v-if="owner" class="content-pad">
        <button
          class="text-button danger small"
          :disabled="busy || !canWrite()"
          @click="deleting = true"
        >
          Remover franquia da minha lista
        </button>
      </div>
      <ConfirmDialog
        v-if="edit || season"
        :title="season ? 'Atualizar temporada' : 'Atualizar lista'"
        @close="
          edit = false;
          season = undefined;
        "
        ><ListEditor
          :entry="list.data.value"
          :season="season"
          @cancel="
            edit = false;
            season = undefined;
          "
          @saved="
            edit = false;
            season = undefined;
          " /></ConfirmDialog
      ><ConfirmDialog
        v-if="deleting"
        title="Remover da lista?"
        :busy="busy"
        @close="deleting = false"
        ><p>Isso remove a entrada, temporadas e conteúdo vinculado.</p>
        <FieldErrors :error="error" />
        <div class="actions" style="margin-top: 18px">
          <button @click="deleting = false">Cancelar</button
          ><button class="danger" :disabled="busy" @click="remove">Remover</button>
        </div></ConfirmDialog
      ></template
    ></AsyncState
  >
</template>
