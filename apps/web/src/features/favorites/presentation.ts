import type { CatalogFavorite } from './types';
import type { WorkView } from '../../types/work';
const destinations = { anime: 'animes', franchise: 'franquias', list: 'listas' };
export const favoritePath = (item: CatalogFavorite) =>
  item.target ? `/${destinations[item.type]}/${item.target.id}` : '/favoritos';
export function favoriteWork(item: CatalogFavorite): WorkView | undefined {
  if (!item.target) return undefined;
  return {
    id: item.target.id,
    kind: item.type,
    title: item.target.title,
    image: item.target.image,
    metadata: [],
    genres: [],
  };
}
