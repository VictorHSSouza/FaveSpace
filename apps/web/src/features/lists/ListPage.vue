<script setup lang="ts">
import { useListActions } from './useListActions';
import PageHeading from '../../components/ui/PageHeading.vue';
import ButtonLink from '../../components/ui/ButtonLink.vue';
import StatusMessage from '../../components/ui/StatusMessage.vue';
import { useListQuery } from './queries';

import AppButton from '../../components/ui/AppButton.vue';

import { computed, ref } from 'vue';
import { useRoute } from 'vue-router';
import { Bookmark, Star } from 'lucide-vue-next';
import type { SeasonEntry } from './types';

import { score, statusLabel, visibilityLabels } from '../../lib/format';
import { currentUser, canWrite } from '../auth/session';

import CoverImage from '../../components/ui/CoverImage.vue';
import AsyncState from '../../components/ui/AsyncState.vue';
import FieldErrors from '../../components/ui/FieldErrors.vue';
import ConfirmDialog from '../../components/ui/ConfirmDialog.vue';
import ListEditor from './ListEditor.vue';
import HistoryPanel from './HistoryPanel.vue';
const route = useRoute(),
  id = Number(route.params.id);
const list = useListQuery(id);
const owner = computed(() => list.data.value?.user_id === currentUser.value?.id);
const edit = ref(false),
  season = ref<SeasonEntry>(),
  historySeason = ref<SeasonEntry>(),
  historyOpen = ref(false),
  deleting = ref(false);
const { busy, error, favorite, remove } = useListActions(id, list);
</script>
<template>
  <PageHeading>
    <h1>Lista</h1>
    <AppButton
      v-if="owner"
      class="small"
      :disabled="!canWrite()"
      @click="edit = true"
      variant="ghost"
    >
      Atualizar lista
    </AppButton>
  </PageHeading>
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
        ><ButtonLink
          v-if="!owner"
          class="small justify-start border-0 p-0"
          :to="`/perfil/${list.data.value.user_id}`"
          variant="ghost"
          >{{ list.data.value.user?.name || 'Ver perfil do autor' }}</ButtonLink
        ><FieldErrors :error="error" />
        <div class="actions">
          <AppButton
            v-if="list.data.value.visibility !== 'private'"
            class="small"
            :disabled="busy || !canWrite()"
            @click="favorite"
            variant="ghost"
          >
            <Bookmark />{{
              list.data.value.viewer_favorited ? 'Lista favoritada' : 'Favoritar lista'
            }}<span v-if="list.data.value.favorites_count != null">
              · {{ list.data.value.favorites_count }}</span
            ></AppButton
          ><span v-if="list.data.value.favorite && owner" class="badge"
            ><Star />Destaque pessoal</span
          >
        </div>
        <StatusMessage v-if="list.data.value.needs_review && owner">
          Esta franquia concluída ainda precisa de uma review.
        </StatusMessage>
        <div v-for="review in list.data.value.reviews" :key="review.id">
          <p class="body-text">{{ review.review }}</p>
          <ButtonLink
            class="small justify-start border-0 p-0"
            :to="`/reviews/franchise/${review.id}`"
            variant="ghost"
            >Ver review · versão {{ review.version_number }}</ButtonLink
          >
        </div>
        <AppButton
          class="small"
          @click="
            historyOpen = !historyOpen;
            historySeason = undefined;
          "
          variant="ghost"
        >
          {{ historyOpen && !historySeason ? 'Fechar histórico' : 'Histórico da franquia' }}
        </AppButton>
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
          ><AppButton
            v-if="owner"
            class="small"
            :disabled="!canWrite()"
            @click="season = entry"
            variant="ghost"
          >
            Editar
          </AppButton>
        </div>
        <div v-for="review in entry.reviews" :key="review.id" style="margin-top: 12px">
          <p class="body-text small">{{ review.review }}</p>
          <ButtonLink
            class="small justify-start border-0 p-0"
            :to="`/reviews/anime/${review.id}`"
            variant="ghost"
            >Ver review</ButtonLink
          >
        </div>
        <AppButton
          class="small"
          @click="
            historySeason = entry;
            historyOpen = true;
          "
          variant="ghost"
        >
          Histórico da temporada
        </AppButton>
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
        <AppButton
          class="small"
          :disabled="busy || !canWrite()"
          @click="deleting = true"
          variant="ghost"
        >
          Remover franquia da minha lista
        </AppButton>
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
          <AppButton @click="deleting = false">Cancelar</AppButton
          ><AppButton :disabled="busy" @click="remove" variant="danger">Remover</AppButton>
        </div></ConfirmDialog
      ></template
    ></AsyncState
  >
</template>
