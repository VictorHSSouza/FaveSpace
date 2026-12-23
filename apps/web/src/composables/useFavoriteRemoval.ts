import { reactive } from 'vue';
import { catalogApi, characterApi, reviewApi } from '@/api';
import type { FavoritesTab } from '@/lib/favorites';
import { savedReviewKind } from '@/lib/favorites';
import type { CatalogFavorite, SavedReview } from '@/api/types';
import { errorMessage } from '@/lib/http';
import { useToast } from './useToast';

/** Favoritos tirados que ainda aguardam o "Desfazer", por aba: a tela os esconde. */
const hidden = reactive<Record<FavoritesTab, Set<number>>>({
  animes: new Set(),
  characters: new Set(),
  reviews: new Set(),
});
const removed = new Set<() => Promise<unknown> | void>();

/** Tirar dos favoritos com "Desfazer": o item some na hora e a API só é chamada depois do aviso. */
export function useFavoriteRemoval() {
  const toast = useToast();

  function schedule(
    tab: FavoritesTab,
    id: number,
    message: string,
    send: (keepalive: boolean) => Promise<unknown>,
  ) {
    if (hidden[tab].has(id)) return;
    hidden[tab].add(id);
    toast.undoable({
      message,
      commit: async (leaving) => {
        await send(leaving);
        // Só volta a aparecer depois da lista nova, que já vem sem ele: assim não pisca.
        if (!leaving) await Promise.all([...removed].map((listener) => listener()));
        hidden[tab].delete(id);
      },
      undo: () => hidden[tab].delete(id),
      onError: (error) => {
        hidden[tab].delete(id);
        toast.error(errorMessage(error));
      },
    });
  }

  function removeWork(tab: 'animes' | 'characters', item: CatalogFavorite, title: string) {
    const api = tab === 'animes' ? catalogApi.favoriteFranchise : characterApi.favorite;
    schedule(tab, item.id, `"${title}" saiu dos favoritos.`, (keepalive) =>
      api(item.target.id, true, keepalive),
    );
  }

  function removeReview(item: SavedReview) {
    schedule('reviews', item.id, 'Resenha removida dos salvos.', (keepalive) =>
      reviewApi.save(savedReviewKind(item.type), item.target.id, false, keepalive),
    );
  }

  /** Chama `listener` sempre que uma remoção chega à API (ex.: recarregar a lista). */
  function onRemoved(listener: () => Promise<unknown> | void) {
    removed.add(listener);
    return () => removed.delete(listener);
  }

  return { hidden, removeWork, removeReview, onRemoved };
}
