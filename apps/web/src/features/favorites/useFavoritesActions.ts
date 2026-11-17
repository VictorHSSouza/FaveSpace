import * as api from './api';
import { ref } from 'vue';
import type { CatalogFavorite, Folder } from './types';
import { useAction } from '../../lib/action';
import { invalidateAfter } from '../../lib/query';

import type { Ref } from 'vue';

export function useFavoritesActions(folderFilter: Ref<string>) {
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
      await api.saveFolder(editing.value?.id, name.value.trim());
      editing.value = undefined;
      name.value = '';
      await invalidateAfter('favoritesUpdated');
    });
  }
  async function deleteFolder() {
    await run(async () => {
      const id = deleting.value!.id;
      await api.removeFolder(id);
      if (folderFilter.value === String(id)) folderFilter.value = '';
      deleting.value = undefined;
      await invalidateAfter('favoritesUpdated');
    });
  }
  async function remove(id: number, text = false) {
    await run(async () => {
      await api.removeFavorite(id, text);
      await invalidateAfter('favoriteRemoved');
    });
  }
  async function move(item: CatalogFavorite, value: string) {
    await run(async () => {
      await api.moveFavorite(item.id, value === '' ? null : Number(value));
      await invalidateAfter('favoritesUpdated');
    });
  }

  return {
    editing,
    deleting,
    name,
    busy,
    error,
    targetPath,
    saveFolder,
    deleteFolder,
    remove,
    move,
  };
}
