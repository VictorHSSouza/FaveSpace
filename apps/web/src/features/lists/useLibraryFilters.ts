import { computed, onUnmounted, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { filterLibrary, libraryStatusOptions } from './filters';
import type { ListEntry, Status } from './types';

const queryText = (value: unknown) => (typeof value === 'string' ? value : '');

export function useLibraryFilters(
  entries: () => ListEntry[],
  statuses: () => Status[] | undefined,
) {
  const route = useRoute();
  const router = useRouter();
  const search = ref(queryText(route.query.q));
  let timer: ReturnType<typeof setTimeout> | undefined;
  const applied = computed(() => ({
    search: queryText(route.query.q).trim(),
    status: queryText(route.query.status_id),
  }));
  const status = computed({
    get: () => applied.value.status,
    set: (value: string) => {
      void router.replace({ query: { ...route.query, status_id: value || undefined } });
    },
  });
  const active = computed(() => Boolean(applied.value.search || applied.value.status));
  const canClear = computed(() => Boolean(search.value.trim() || active.value));
  const filtered = computed(() => filterLibrary(entries(), applied.value));
  const options = computed(() => {
    const choices = libraryStatusOptions(entries(), statuses());
    if (status.value && !choices.some((choice) => choice.value === status.value)) {
      choices.unshift({ value: status.value, label: 'Status selecionado indisponível' });
    }
    return choices;
  });

  function submit() {
    clearTimeout(timer);
    const value = search.value.trim();
    if (value === applied.value.search) return;
    void router.replace({ query: { ...route.query, q: value || undefined } });
  }
  function clear() {
    clearTimeout(timer);
    search.value = '';
    void router.replace({ query: { ...route.query, q: undefined, status_id: undefined } });
  }
  watch(search, () => {
    clearTimeout(timer);
    if (search.value.trim() !== applied.value.search) timer = setTimeout(submit, 350);
  });
  watch(
    () => route.query.q,
    (value) => {
      search.value = queryText(value);
    },
  );
  onUnmounted(() => clearTimeout(timer));

  return { search, status, active, canClear, filtered, options, submit, clear };
}
