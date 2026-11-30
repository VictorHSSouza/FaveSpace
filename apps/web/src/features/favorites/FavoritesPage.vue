<script setup lang="ts">
import { useFavoritesActions } from './useFavoritesActions';
import FormField from '../../components/ui/FormField.vue';
import PageHeading from '../../components/ui/PageHeading.vue';
import AppTabs from '../../components/ui/AppTabs.vue';
import SavedTextCard from './SavedTextCard.vue';
import { useFoldersQuery, useCatalogFavoritesQuery, useSavedTextsQuery } from './queries';

import AppButton from '../../components/ui/AppButton.vue';
import AppInput from '../../components/ui/AppInput.vue';
import AppSelect from '../../components/ui/AppSelect.vue';

import { ref, watch } from 'vue';

import { canWrite } from '../auth/session';
import AsyncState from '../../components/ui/AsyncState.vue';
import FieldErrors from '../../components/ui/FieldErrors.vue';
import PaginationBar from '../../components/ui/PaginationBar.vue';
import CatalogFavoriteCard from './CatalogFavoriteCard.vue';
import ConfirmDialog from '../../components/ui/ConfirmDialog.vue';
const view = ref<'catalog' | 'texts' | 'folders'>('catalog'),
  currentPage = ref(1),
  folderPage = ref(1),
  type = ref(''),
  folderFilter = ref(''),
  textType = ref('');
watch([view, type, folderFilter, textType], () => {
  currentPage.value = 1;
});
const folders = useFoldersQuery(folderPage);
const catalog = useCatalogFavoritesQuery(type, folderFilter, currentPage, view);
const texts = useSavedTextsQuery(textType, currentPage, view);
const { editing, deleting, name, busy, error, saveFolder, deleteFolder, remove, move } =
  useFavoritesActions(folderFilter);
</script>
<template>
  <PageHeading>
    <h1>Favoritos</h1>
    <AppButton
      class="text-xs"
      :disabled="!canWrite()"
      @click="
        editing = null;
        name = '';
      "
      variant="ghost"
    >
      Nova pasta
    </AppButton>
  </PageHeading>
  <AppTabs label="Favoritos">
    <button
      :tabindex="view === key ? 0 : -1"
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
  </AppTabs>
  <FieldErrors :error="error" />
  <div id="favorites-content" role="tabpanel" :aria-labelledby="`favorites-${view}`">
    <template v-if="view === 'catalog'"
      ><div class="grid gap-4 py-6 sm:grid-cols-2">
        <FormField v-slot="{ control }" label="Tipo">
          <AppSelect v-bind="control" v-model="type" @change="folderFilter = ''">
            <option value="">Todos</option>
            <option value="anime">Animes</option>
            <option value="franchise">Franquias</option>
            <option value="list">Listas</option>
          </AppSelect> </FormField
        ><FormField v-slot="{ control }" label="Pasta de listas">
          <AppSelect
            v-bind="control"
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
          </AppSelect>
        </FormField>
      </div>
      <AsyncState
        :loading="catalog.isPending.value"
        :error="catalog.error.value"
        :empty="!catalog.data.value?.data.length"
        empty-title="Nenhum favorito acessível nesta seção"
        @retry="catalog.refetch()"
        ><CatalogFavoriteCard
          v-for="item in catalog.data.value?.data"
          :key="item.id"
          :item="item"
          :busy="busy"
          :folders="folders.data.value?.data"
          :folders-unavailable="!!folders.error.value"
          @remove="remove"
          @move="move" />
        <PaginationBar
          :meta="catalog.data.value?.meta"
          @change="currentPage = $event" /></AsyncState></template
    ><template v-else-if="view === 'texts'"
      ><div class="py-6">
        <FormField v-slot="{ control }" label="Tipo de texto">
          <AppSelect v-bind="control" v-model="textType">
            <option value="">Todos</option>
            <option value="franchise_review">Reviews de franquia</option>
            <option value="anime_review">Reviews de temporada</option>
            <option value="character_review">Reviews de personagens</option>
            <option value="comment">Comentários</option>
          </AppSelect>
        </FormField>
        <p class="mt-3 text-xs text-muted">Seu salvamento de textos é privado.</p>
      </div>
      <AsyncState
        :loading="texts.isPending.value"
        :error="texts.error.value"
        :empty="!texts.data.value?.data.length"
        empty-title="Nenhum texto salvo acessível"
        @retry="texts.refetch()"
        ><SavedTextCard
          v-for="item in texts.data.value?.data"
          :key="item.id"
          :item="item"
          :busy="busy"
          @remove="(id) => remove(id, true)" />
        <PaginationBar
          :meta="texts.data.value?.meta"
          @change="currentPage = $event" /></AsyncState></template
    ><template v-else
      ><p class="py-6 text-xs text-muted">
        Pastas são privadas e organizam somente listas favoritadas. Excluir uma pasta mantém seus
        favoritos sem pasta.
      </p>
      <AsyncState
        :loading="folders.isPending.value"
        :error="folders.error.value"
        :empty="!folders.data.value?.data.length"
        empty-title="Nenhuma pasta criada"
        @retry="folders.refetch()"
        ><article
          v-for="folder in folders.data.value?.data"
          :key="folder.id"
          class="border-b border-line py-5 hover:bg-subtle"
        >
          <h3 class="text-base font-semibold wrap-anywhere">{{ folder.name }}</h3>
          <p class="text-xs text-muted">{{ folder.favorites_count }} listas acessíveis</p>
          <div class="mt-3 flex flex-wrap items-center gap-3">
            <AppButton
              class="text-xs"
              @click="
                folderFilter = String(folder.id);
                type = 'list';
                view = 'catalog';
              "
              variant="ghost"
            >
              Ver listas</AppButton
            ><AppButton
              class="text-xs"
              :disabled="!canWrite()"
              @click="
                editing = folder;
                name = folder.name;
              "
              variant="ghost"
            >
              Renomear</AppButton
            ><AppButton
              class="text-xs"
              :disabled="!canWrite()"
              @click="deleting = folder"
              variant="ghost"
            >
              Excluir
            </AppButton>
          </div>
        </article></AsyncState
      ></template
    ><template v-if="view !== 'texts'"
      ><p
        v-if="folders.data.value && folders.data.value.meta.last_page > 1"
        class="py-6 text-xs text-muted"
      >
        Seleção de pastas · página {{ folderPage }}
      </p>
      <PaginationBar :meta="folders.data.value?.meta" @change="folderPage = $event" />
      <p v-if="folders.error.value && view === 'catalog'" class="py-6 text-xs text-muted">
        Não foi possível carregar as pastas.
        <AppButton @click="folders.refetch()" variant="ghost">Tentar novamente</AppButton>
      </p></template
    >
  </div>
  <ConfirmDialog
    v-if="editing !== undefined"
    :title="editing ? 'Renomear pasta' : 'Nova pasta'"
    :busy="busy"
    @close="editing = undefined"
    ><form class="flex flex-col gap-5" @submit.prevent="saveFolder">
      <FieldErrors :error="error" /><FormField v-slot="{ control }" label="Nome da pasta">
        <AppInput v-bind="control" v-model="name" required maxlength="100" /> </FormField
      ><AppButton :disabled="busy || !name.trim()" variant="primary">Salvar pasta</AppButton>
    </form></ConfirmDialog
  ><ConfirmDialog v-if="deleting" title="Excluir pasta?" :busy="busy" @close="deleting = undefined"
    ><p>Os favoritos serão mantidos sem pasta.</p>
    <FieldErrors :error="error" />
    <div class="mt-5 flex flex-wrap items-center gap-3">
      <AppButton :disabled="busy" @click="deleting = undefined">Cancelar</AppButton
      ><AppButton :disabled="busy" @click="deleteFolder" variant="danger">Excluir pasta</AppButton>
    </div></ConfirmDialog
  >
</template>
