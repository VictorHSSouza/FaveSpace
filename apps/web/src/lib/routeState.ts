import { onScopeDispose, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';

export const queryText = (value: unknown) => (typeof value === 'string' ? value.trim() : '');
export function pageNumber(value: unknown) {
  if (typeof value !== 'number' && typeof value !== 'string') return 1;
  const page = Number(value);
  return Number.isSafeInteger(page) && page > 0 ? page : 1;
}

export function useSearchQuery() {
  const route = useRoute();
  const router = useRouter();
  const search = ref(queryText(route.query.q));
  let timer: ReturnType<typeof setTimeout> | undefined;
  const cancel = () => clearTimeout(timer);
  function submit() {
    cancel();
    const value = search.value.trim();
    if (value === queryText(route.query.q)) return;
    void router.replace({ query: { ...route.query, q: value || undefined, page: undefined } });
  }
  watch(search, () => {
    cancel();
    if (search.value.trim() !== queryText(route.query.q)) timer = setTimeout(submit, 350);
  });
  watch(
    () => route.query.q,
    (value) => {
      search.value = queryText(value);
    },
  );
  onScopeDispose(cancel);
  return { search, submit, cancel };
}
