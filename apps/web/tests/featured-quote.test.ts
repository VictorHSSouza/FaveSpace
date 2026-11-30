import { afterEach, expect, it, vi } from 'vitest';
import { mount, flushPromises } from '@vue/test-utils';
import { defineComponent, h } from 'vue';
import { VueQueryPlugin } from '@tanstack/vue-query';
import { queryClient } from '../src/lib/query';
import { useFeaturedQuote } from '../src/features/quotes/useFeaturedQuote';
import type { FeaturedQuoteLoader, FeaturedQuote } from '../src/features/quotes/types';
afterEach(() => {
  queryClient.clear();
  vi.restoreAllMocks();
});
const first: FeaturedQuote = {
  id: 4,
  character_id: 3,
  text: 'First quote',
  language: 'pt-BR',
  is_spoiler: false,
  character: { id: 3, name: 'Person' },
};
it('selects once, excludes the current ID and preserves it through errors or an empty replacement', async () => {
  const load = vi
    .fn<FeaturedQuoteLoader>()
    .mockResolvedValueOnce(first)
    .mockRejectedValueOnce(new Error('Offline'))
    .mockResolvedValueOnce(null)
    .mockResolvedValueOnce({ ...first, id: 5, text: 'Next quote' });
  let state!: ReturnType<typeof useFeaturedQuote>;
  const wrapper = mount(
    defineComponent({
      setup() {
        state = useFeaturedQuote(load);
        return () => h('div');
      },
    }),
    { global: { plugins: [[VueQueryPlugin, { queryClient }]] } },
  );
  await flushPromises();
  expect(state.quote.value?.id).toBe(4);
  window.dispatchEvent(new Event('focus'));
  await flushPromises();
  expect(load).toHaveBeenCalledTimes(1);
  const request = state.another();
  expect(state.another()).toBeUndefined();
  await request;
  expect(state.quote.value?.id).toBe(4);
  expect(state.error.value).toBeTruthy();
  await state.another();
  expect(state.noAlternative.value).toBe(true);
  expect(state.quote.value?.id).toBe(4);
  await state.another();
  expect(state.quote.value?.id).toBe(5);
  expect(load.mock.calls[1]?.[0]).toMatchObject({ language: 'pt-BR', excludeId: 4 });
  expect(load.mock.calls[0]?.[0].signal).toBeInstanceOf(AbortSignal);
  wrapper.unmount();
});
it('does not display a spoiler returned in the global selection', async () => {
  const load = vi.fn<FeaturedQuoteLoader>().mockResolvedValue({ ...first, is_spoiler: true });
  let state!: ReturnType<typeof useFeaturedQuote>;
  const wrapper = mount(
    defineComponent({
      setup() {
        state = useFeaturedQuote(load);
        return () => h('div');
      },
    }),
    { global: { plugins: [[VueQueryPlugin, { queryClient }]] } },
  );
  await flushPromises();
  expect(state.quote.value).toBeUndefined();
  expect(state.error.value).toBeTruthy();
  wrapper.unmount();
});
