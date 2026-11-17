import { useListQuery } from './queries';
import * as api from './api';

import { useRouter } from 'vue-router';

import { useAction } from '../../lib/action';
import { invalidateAfter } from '../../lib/query';

export function useListActions(id: number, list: ReturnType<typeof useListQuery>) {
  const router = useRouter();
  const { busy, error, run } = useAction();
  async function favorite() {
    await run(async () => {
      await api.favoriteList(id, Boolean(list.data.value?.viewer_favorited));
      await invalidateAfter('listFavorited');
    });
  }
  async function remove() {
    await run(async () => {
      await api.removeList(id);
      await invalidateAfter('listRemoved');
      await router.replace('/minha-lista');
    });
  }

  return { busy, error, favorite, remove };
}
