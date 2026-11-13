<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { useQuery } from '@tanstack/vue-query';
import type { CatalogFavorite, SavedText, Folder } from '../../types/api';
import { page, send } from '../../lib/http';
import { useAction } from '../../lib/action';
import { changed } from '../../lib/query';
import { canWrite } from '../auth/session';
import AsyncState from '../../components/ui/AsyncState.vue';
import FieldErrors from '../../components/ui/FieldErrors.vue';
import PaginationBar from '../../components/ui/PaginationBar.vue';
import CoverImage from '../../components/ui/CoverImage.vue';
import ConfirmDialog from '../../components/ui/ConfirmDialog.vue';
const view = ref<'catalog' | 'texts' | 'folders'>('catalog'),
  currentPage = ref(1),
  folderPage = ref(1),
  type = ref(''),
  folderFilter = ref(''),
  textType = ref('');
const shown = ref(new Set<number>());
watch([view, type, folderFilter, textType], () => {
  currentPage.value = 1;
});
const folders = useQuery({
  queryKey: ['folders', folderPage],
  queryFn: ({ signal }) => page<Folder>('/favorite-folders', { page: folderPage.value }, signal),
});
const catalog = useQuery({
  queryKey: ['favorites', 'catalog', type, folderFilter, currentPage],
  queryFn: ({ signal }) =>
    page<CatalogFavorite>(
      '/me/favorites/catalog',
      {
        page: currentPage.value,
        type: folderFilter.value !== '' ? 'list' : type.value || undefined,
        folder_id: folderFilter.value !== '' ? Number(folderFilter.value) : undefined,
      },
      signal,
    ),
  enabled: computed(() => view.value === 'catalog'),
});
const texts = useQuery({
  queryKey: ['favorites', 'texts', textType, currentPage],
  queryFn: ({ signal }) =>
    page<SavedText>(
      '/me/favorites/texts',
      { page: currentPage.value, type: textType.value || undefined },
      signal,
    ),
  enabled: computed(() => view.value === 'texts'),
});
const editing = ref<Folder | null>(),
  deleting = ref<Folder>(),
  name = ref('');
const { busy, error, run } = useAction();
const targetPath = (item: CatalogFavorite) =>
  item.target
    ? `/${item.type === 'list' ? 'listas' : item.type === 'anime' ? 'animes' : 'franquias'}/${item.target.id}`
    : '/favoritos';
async function saveFolder() {
  await run(async () => {
    await send(
      editing.value ? 'patch' : 'post',
      editing.value ? `/favorite-folders/${editing.value.id}` : '/favorite-folders',
      { name: name.value.trim() },
    );
    editing.value = undefined;
    name.value = '';
    await changed('folders', 'favorites');
  });
}
async function deleteFolder() {
  await run(async () => {
    const id = deleting.value!.id;
    await send('delete', `/favorite-folders/${id}`);
    if (folderFilter.value === String(id)) folderFilter.value = '';
    deleting.value = undefined;
    await changed('folders', 'favorites');
  });
}
async function remove(id: number, text = false) {
  await run(async () => {
    await send('delete', `/me/favorites/${text ? 'texts' : 'catalog'}/${id}`);
    await changed(
      'favorites',
      'folders',
      'list',
      'lists',
      'catalog',
      'catalog-detail',
      'review',
      'comments',
    );
  });
}
async function move(item: CatalogFavorite, value: string) {
  await run(async () => {
    await send('patch', `/me/favorites/catalog/${item.id}`, {
      folder_id: value === '' ? null : Number(value),
    });
    await changed('favorites', 'folders');
  });
}
</script>
<template>
  <header class="page-heading">
    <h1>Favoritos</h1>
    <button
      class="text-button small"
      :disabled="!canWrite()"
      @click="
        editing = null;
        name = '';
      "
    >
      Nova pasta
    </button>
  </header>
  <div class="tabs" role="tablist" aria-label="Favoritos">
    <button
      v-for="(label, key) in {
        catalog: 'Catálogo e listas',
        texts: 'Textos salvos',
        folders: 'Pastas',
      }"
      :id="`favorites-${key}`"
      :key="key"
      role="tab"
      aria-controls="favorites-content"
      :aria-selected="view === key"
      @click="view = key"
    >
      {{ label }}
    </button>
  </div>
  <FieldErrors :error="error" />
  <div id="favorites-content" role="tabpanel" :aria-labelledby="`favorites-${view}`">
    <template v-if="view === 'catalog'"
      ><div class="content-pad form-grid">
        <label
          >Tipo<select v-model="type" @change="folderFilter = ''">
            <option value="">Todos</option>
            <option value="anime">Animes</option>
            <option value="franchise">Franquias</option>
            <option value="list">Listas</option>
          </select></label
        ><label
          >Pasta de listas<select
            v-model="folderFilter"
            :disabled="Boolean(folders.error.value)"
            @change="type = 'list'"
          >
            <option value="">Todas as pastas</option>
            <option value="0">Sem pasta</option>
            <option
              v-if="
                folderFilter &&
                folderFilter !== '0' &&
                !folders.data.value?.data.some((folder) => String(folder.id) === folderFilter)
              "
              :value="folderFilter"
            >
              Pasta #{{ folderFilter }}
            </option>
            <option
              v-for="folder in folders.data.value?.data"
              :key="folder.id"
              :value="String(folder.id)"
            >
              {{ folder.name }}
            </option>
          </select></label
        >
      </div>
      <AsyncState
        :loading="catalog.isPending.value"
        :error="catalog.error.value"
        :empty="!catalog.data.value?.data.length"
        empty-title="Nenhum favorito acessível nesta seção"
        @retry="catalog.refetch()"
        ><article v-for="item in catalog.data.value?.data" :key="item.id" class="row stack">
          <div class="row-top">
            <RouterLink v-if="item.target" class="person" :to="targetPath(item)"
              ><CoverImage :src="item.target.image" :title="item.target.title" />
              <div>
                <h3>{{ item.target.title }}</h3>
                <p class="muted small">
                  {{
                    item.type === 'list'
                      ? 'Lista favoritada'
                      : item.type === 'anime'
                        ? 'Anime'
                        : 'Franquia'
                  }}
                </p>
              </div></RouterLink
            ><span v-else class="muted">Conteúdo indisponível</span
            ><button
              class="text-button small"
              :disabled="busy || !canWrite()"
              @click="remove(item.id)"
            >
              Remover
            </button>
          </div>
          <label v-if="item.type === 'list'"
            >Organizar em pasta<select
              :value="item.folder_id ?? ''"
              aria-label="Organizar em pasta"
              :disabled="busy || !canWrite() || Boolean(folders.error.value)"
              @change="move(item, ($event.target as HTMLSelectElement).value)"
            >
              <option value="">Sem pasta</option>
              <option
                v-if="
                  item.folder_id &&
                  !folders.data.value?.data.some((folder) => folder.id === item.folder_id)
                "
                :value="item.folder_id"
              >
                Pasta #{{ item.folder_id }}
              </option>
              <option
                v-for="folder in folders.data.value?.data"
                :key="folder.id"
                :value="folder.id"
              >
                {{ folder.name }}
              </option>
            </select></label
          >
        </article>
        <PaginationBar
          :meta="catalog.data.value?.meta"
          @change="currentPage = $event" /></AsyncState></template
    ><template v-else-if="view === 'texts'"
      ><div class="content-pad">
        <label
          >Tipo de texto<select v-model="textType">
            <option value="">Todos</option>
            <option value="franchise_review">Reviews de franquia</option>
            <option value="anime_review">Reviews de temporada</option>
            <option value="comment">Comentários</option>
          </select></label
        >
        <p class="muted small" style="margin-top: 10px">Seu salvamento de textos é privado.</p>
      </div>
      <AsyncState
        :loading="texts.isPending.value"
        :error="texts.error.value"
        :empty="!texts.data.value?.data.length"
        empty-title="Nenhum texto salvo acessível"
        @retry="texts.refetch()"
        ><article v-for="item in texts.data.value?.data" :key="item.id" class="row stack">
          <template v-if="item.target"
            ><button
              v-if="item.target.contains_spoilers && !shown.has(item.id)"
              class="text-button small"
              @click="shown.add(item.id)"
            >
              Mostrar texto com spoiler
            </button>
            <p v-else class="body-text">{{ item.target.text }}</p>
            <RouterLink
              v-if="item.type !== 'comment'"
              class="text-button small"
              :to="`/reviews/${item.type === 'franchise_review' ? 'franchise' : 'anime'}/${item.target.id}`"
              >Abrir review</RouterLink
            ></template
          ><button
            class="text-button small"
            :disabled="busy || !canWrite()"
            @click="remove(item.id, true)"
          >
            Remover salvamento
          </button>
        </article>
        <PaginationBar
          :meta="texts.data.value?.meta"
          @change="currentPage = $event" /></AsyncState></template
    ><template v-else
      ><p class="content-pad muted small">
        Pastas são privadas e organizam somente listas favoritadas. Excluir uma pasta mantém seus
        favoritos sem pasta.
      </p>
      <AsyncState
        :loading="folders.isPending.value"
        :error="folders.error.value"
        :empty="!folders.data.value?.data.length"
        empty-title="Nenhuma pasta criada"
        @retry="folders.refetch()"
        ><article v-for="folder in folders.data.value?.data" :key="folder.id" class="row">
          <h3>{{ folder.name }}</h3>
          <p class="muted small">{{ folder.favorites_count }} listas acessíveis</p>
          <div class="actions" style="margin-top: 10px">
            <button
              class="text-button small"
              @click="
                folderFilter = String(folder.id);
                type = 'list';
                view = 'catalog';
              "
            >
              Ver listas</button
            ><button
              class="text-button small"
              :disabled="!canWrite()"
              @click="
                editing = folder;
                name = folder.name;
              "
            >
              Renomear</button
            ><button
              class="text-button danger small"
              :disabled="!canWrite()"
              @click="deleting = folder"
            >
              Excluir
            </button>
          </div>
        </article></AsyncState
      ></template
    ><template v-if="view !== 'texts'"
      ><p
        v-if="folders.data.value && folders.data.value.meta.last_page > 1"
        class="content-pad small muted"
      >
        Seleção de pastas · página {{ folderPage }}
      </p>
      <PaginationBar :meta="folders.data.value?.meta" @change="folderPage = $event" />
      <p v-if="folders.error.value && view === 'catalog'" class="content-pad small muted">
        Não foi possível carregar as pastas.
        <button class="text-button" @click="folders.refetch()">Tentar novamente</button>
      </p></template
    >
  </div>
  <ConfirmDialog
    v-if="editing !== undefined"
    :title="editing ? 'Renomear pasta' : 'Nova pasta'"
    :busy="busy"
    @close="editing = undefined"
    ><form class="stack" @submit.prevent="saveFolder">
      <FieldErrors :error="error" /><label
        >Nome da pasta<input v-model="name" required maxlength="100" /></label
      ><button class="button primary" :disabled="busy || !name.trim()">Salvar pasta</button>
    </form></ConfirmDialog
  ><ConfirmDialog v-if="deleting" title="Excluir pasta?" :busy="busy" @close="deleting = undefined"
    ><p>Os favoritos serão mantidos sem pasta.</p>
    <FieldErrors :error="error" />
    <div class="actions" style="margin-top: 18px">
      <button :disabled="busy" @click="deleting = undefined">Cancelar</button
      ><button class="danger" :disabled="busy" @click="deleteFolder">Excluir pasta</button>
    </div></ConfirmDialog
  >
</template>
