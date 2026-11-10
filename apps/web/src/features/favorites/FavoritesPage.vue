<script setup lang="ts">
import { computed, ref } from 'vue';
import { useQuery } from '@tanstack/vue-query';
import { Heart, FolderPlus, Bookmark, ArrowUpRight } from 'lucide-vue-next';
import { page, send, message } from '../../lib/http';
import { queryClient } from '../../lib/query';
import { notify } from '../../lib/feedback';
import { safeUrl } from '../../lib/format';
import type { CatalogFavorite, SavedText, Folder } from '../../types/api';
import AsyncState from '../../components/ui/AsyncState.vue';
import PaginationBar from '../../components/ui/PaginationBar.vue';
import ConfirmDialog from '../../components/ui/ConfirmDialog.vue';
const tab = ref('catalog'),
  type = ref(''),
  folder = ref(''),
  number = ref(1),
  folderPage = ref(1),
  busy = ref(false);
const catalog = useQuery({
  queryKey: ['favorites', 'catalog', type, folder, number],
  queryFn: ({ signal }) =>
    page<CatalogFavorite>(
      '/me/favorites/catalog',
      {
        type: folder.value ? 'list' : type.value || undefined,
        folder_id: folder.value || undefined,
        page: number.value,
      },
      signal,
    ),
  enabled: computed(() => tab.value === 'catalog'),
});
const texts = useQuery({
  queryKey: ['favorites', 'texts', number],
  queryFn: ({ signal }) => page<SavedText>('/me/favorites/texts', { page: number.value }, signal),
  enabled: computed(() => tab.value === 'texts'),
});
const folders = useQuery({
  queryKey: ['folders', folderPage],
  queryFn: ({ signal }) => page<Folder>('/favorite-folders', { page: folderPage.value }, signal),
});
const folderDialog = ref(false),
  folderName = ref(''),
  editingFolder = ref<Folder>(),
  deletingFolder = ref<Folder>();
async function run(path: string, method: 'post' | 'patch' | 'delete', data?: unknown) {
  busy.value = true;
  try {
    await send(method, path, data);
    await queryClient.invalidateQueries({
      predicate: (q) => ['favorites', 'folders', 'detail', 'list'].includes(String(q.queryKey[0])),
    });
    notify('Seus favoritos foram atualizados.');
    return true;
  } catch (error) {
    notify(message(error), true);
    return false;
  } finally {
    busy.value = false;
  }
}
async function saveFolder() {
  if (!folderName.value.trim()) {
    notify('Dê um nome à pasta.', true);
    return;
  }
  if (
    await run(
      editingFolder.value ? `/favorite-folders/${editingFolder.value.id}` : '/favorite-folders',
      editingFolder.value ? 'patch' : 'post',
      { name: folderName.value.trim() },
    )
  )
    folderDialog.value = false;
}
async function removeFolder() {
  if (await run(`/favorite-folders/${deletingFolder.value?.id}`, 'delete')) {
    if (folder.value === String(deletingFolder.value?.id)) folder.value = '';
    deletingFolder.value = undefined;
  }
}
function textLink(item: SavedText) {
  if (item.type !== 'comment')
    return `/reviews/${item.type === 'franchise_review' ? 'franchise' : 'anime'}/${item.target.id}`;
  return item.target.review_id
    ? `/reviews/${item.target.review_kind}/${item.target.review_id}#comment-${item.target.id}`
    : undefined;
}
function move(item: CatalogFavorite, event: Event) {
  void run(`/me/favorites/catalog/${item.id}`, 'patch', {
    folder_id: Number((event.target as HTMLSelectElement).value) || null,
  });
}
</script>
<template>
  <div class="page-heading">
    <div>
      <span class="eyebrow"><Heart :size="15" />O QUE MERECE FICAR POR PERTO</span>
      <h1>Seus <em>favoritos.</em></h1>
      <p class="subtitle">Histórias que marcaram. Opiniões que vale a pena guardar.</p>
    </div>
    <button
      class="button secondary"
      @click="
        editingFolder = undefined;
        folderName = '';
        folderDialog = true;
      "
    >
      <FolderPlus :size="17" />Nova pasta
    </button>
  </div>
  <div class="tabs page-tabs">
    <button
      :class="{ selected: tab === 'catalog' }"
      @click="
        tab = 'catalog';
        number = 1;
      "
    >
      Catálogo e listas</button
    ><button
      :class="{ selected: tab === 'texts' }"
      @click="
        tab = 'texts';
        number = 1;
      "
    >
      <Bookmark :size="15" />Textos salvos</button
    ><button
      :class="{ selected: tab === 'folders' }"
      @click="
        tab = 'folders';
        number = 1;
      "
    >
      Minhas pastas
    </button>
  </div>
  <template v-if="tab === 'catalog'"
    ><div class="filter-row favorites-filters">
      <label
        >Tipo<select
          v-model="type"
          @change="
            folder = '';
            number = 1;
          "
        >
          <option value="">Todos</option>
          <option value="anime">Animes</option>
          <option value="franchise">Franquias</option>
          <option value="list">Listas</option>
        </select></label
      ><label
        >Pasta de listas<select
          v-model="folder"
          @change="
            type = 'list';
            number = 1;
          "
        >
          <option value="">Todas as pastas</option>
          <option value="0">Sem pasta</option>
          <option v-for="item in folders.data.value?.data" :key="item.id" :value="String(item.id)">
            {{ item.name }}
          </option>
        </select></label
      >
    </div>
    <AsyncState
      :loading="catalog.isPending.value"
      :error="catalog.error.value"
      :empty="!catalog.data.value?.data.length"
      title="Um espaço para seus favoritos"
      description="Favorite animes, franquias ou listas públicas para encontrá-los aqui."
      @retry="catalog.refetch()"
      ><article v-for="item in catalog.data.value?.data" :key="item.id" class="panel favorite-card">
        <img
          v-if="safeUrl(item.target.image)"
          :src="safeUrl(item.target.image)"
          alt=""
          loading="lazy"
        />
        <div>
          <span class="eyebrow">{{
            { anime: 'ANIME', franchise: 'FRANQUIA', list: 'LISTA' }[item.type]
          }}</span
          ><RouterLink
            :to="`/${{ anime: 'animes', franchise: 'franquias', list: 'listas' }[item.type]}/${item.target.id}`"
            ><h2>{{ item.target.title }}</h2></RouterLink
          ><label v-if="item.type === 'list'" class="small"
            >Organizar em pasta<select
              :value="item.folder_id || 0"
              :disabled="busy"
              @change="move(item, $event)"
            >
              <option :value="0">Sem pasta</option>
              <option
                v-if="
                  item.folder_id &&
                  !folders.data.value?.data.some((folder) => folder.id === item.folder_id)
                "
                :value="item.folder_id"
              >
                Pasta atual
              </option>
              <option
                v-for="option in folders.data.value?.data"
                :key="option.id"
                :value="option.id"
              >
                {{ option.name }}
              </option>
            </select></label
          >
        </div>
        <button
          class="text-link danger"
          :disabled="busy"
          @click="run(`/me/favorites/catalog/${item.id}`, 'delete')"
        >
          Remover
        </button>
      </article>
      <PaginationBar
        v-if="catalog.data.value"
        :current="number"
        :last="catalog.data.value.meta.last_page"
        @change="number = $event" /></AsyncState
  ></template>
  <template v-else-if="tab === 'texts'"
    ><p class="muted">Só você pode ver seus textos salvos.</p>
    <AsyncState
      :loading="texts.isPending.value"
      :error="texts.error.value"
      :empty="!texts.data.value?.data.length"
      title="Palavras que ficam"
      description="Salve reviews e comentários para voltar a eles depois."
      @retry="texts.refetch()"
      ><article v-for="item in texts.data.value?.data" :key="item.id" class="panel review-card">
        <span class="eyebrow">{{ item.type === 'comment' ? 'COMENTÁRIO' : 'REVIEW' }}</span>
        <details v-if="item.target.contains_spoilers" class="spoiler">
          <summary>Mostrar texto com spoilers</summary>
          <p class="prose">{{ item.target.text }}</p>
        </details>
        <p v-else class="prose">{{ item.target.text }}</p>
        <div class="actions spread">
          <RouterLink v-if="textLink(item)" class="text-link" :to="textLink(item)!"
            >Voltar à conversa <ArrowUpRight :size="15" /></RouterLink
          ><button
            class="text-link danger"
            :disabled="busy"
            @click="run(`/me/favorites/texts/${item.id}`, 'delete')"
          >
            Remover dos salvos
          </button>
        </div>
      </article>
      <PaginationBar
        v-if="texts.data.value"
        :current="number"
        :last="texts.data.value.meta.last_page"
        @change="number = $event" /></AsyncState
  ></template>
  <template v-else
    ><p class="muted">Organize suas listas favoritas em pastas privadas.</p>
    <AsyncState
      :loading="folders.isPending.value"
      :error="folders.error.value"
      :empty="!folders.data.value?.data.length"
      title="Cada coleção tem seu espaço"
      description="Crie uma pasta para organizar as listas públicas que você favoritou."
      @retry="folders.refetch()"
      ><article v-for="item in folders.data.value?.data" :key="item.id" class="panel profile-list">
        <button
          class="text-link"
          @click="
            folder = String(item.id);
            type = 'list';
            tab = 'catalog';
            number = 1;
          "
        >
          <strong>{{ item.name }}</strong
          ><span class="muted">{{ item.favorites_count }} listas</span>
        </button>
        <div class="actions">
          <button
            class="text-link"
            @click="
              editingFolder = item;
              folderName = item.name;
              folderDialog = true;
            "
          >
            Renomear</button
          ><button class="text-link danger" @click="deletingFolder = item">Excluir</button>
        </div>
      </article></AsyncState
    ></template
  >
  <PaginationBar
    v-if="folders.data.value && (tab === 'folders' || tab === 'catalog')"
    :current="folderPage"
    :last="folders.data.value.meta.last_page"
    @change="folderPage = $event"
  /><ConfirmDialog
    :open="folderDialog"
    :title="editingFolder ? 'Renomear pasta' : 'Uma nova coleção'"
    :busy="busy"
    @close="folderDialog = false"
    @confirm="saveFolder"
    ><label
      >Nome da pasta<input v-model="folderName" maxlength="100" required /></label></ConfirmDialog
  ><ConfirmDialog
    :open="!!deletingFolder"
    title="Excluir esta pasta?"
    :busy="busy"
    @close="deletingFolder = undefined"
    @confirm="removeFolder"
    ><p>Seus favoritos serão preservados e ficarão sem pasta.</p></ConfirmDialog
  >
</template>
