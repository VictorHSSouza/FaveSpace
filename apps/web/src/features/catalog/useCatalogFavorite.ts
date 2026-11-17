import { useCatalogDetailQuery } from './queries';
import * as api from './api';

import { useAction } from '../../lib/action';
import { invalidateAfter } from '../../lib/query';

export function useCatalogFavorite(
  isAnime: boolean,
  id: number,
  detail: ReturnType<typeof useCatalogDetailQuery>,
) {
  const { busy, error, run } = useAction();
  async function favorite() {
    await run(async () => {
      await api.favoriteCatalog(
        isAnime ? 'anime' : 'franchise',
        id,
        Boolean(detail.data.value?.viewer_favorited),
      );
      await invalidateAfter('catalogFavorited');
    });
  }

  return { busy, error, favorite };
}
