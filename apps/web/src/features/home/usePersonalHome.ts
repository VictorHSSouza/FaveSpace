import { computed, ref } from 'vue';
import { useListsQuery } from '../lists/queries';
import { useCatalogFavoritesQuery } from '../favorites/queries';
import { workView } from '../catalog/presentation';
import type { WorkView } from '../../types/work';
export function usePersonalHome() {
  const library = useListsQuery(ref(1), ref({ sort: 'score', order: 'desc' }));
  const perfect = useListsQuery(
    ref(1),
    ref({ sort: 'score', order: 'desc', score_min: 10, score_max: 10 }),
  );
  const favorites = useCatalogFavoritesQuery(ref(''), ref(''), ref(1), ref('catalog'));
  const featured = computed(() => library.data.value?.data.find((entry) => entry.score != null));
  const featuredWork = computed(() =>
    featured.value ? workView(featured.value.franchise, 'franchise') : undefined,
  );
  const cards = computed<WorkView[]>(() =>
    (favorites.data.value?.data ?? [])
      .filter((item) => item.target)
      .slice(0, 6)
      .map((item) => ({
        id: item.target!.id,
        kind: item.type,
        title: item.target!.title,
        image: item.target!.image,
        metadata: [],
        genres: [],
      })),
  );
  return { library, perfect, favorites, featured, featuredWork, cards };
}
