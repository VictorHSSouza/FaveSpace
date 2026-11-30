import { afterEach, expect, it, vi } from 'vitest';
import { mount, flushPromises } from '@vue/test-utils';
import { defineComponent, h } from 'vue';
import { AxiosError, type AxiosResponse } from 'axios';
import { VueQueryPlugin } from '@tanstack/vue-query';
import { http } from '../src/lib/http';
import { queryClient } from '../src/lib/query';
import { useRandomQuote } from '../src/features/quotes/useRandomQuote';
import type { RandomQuote } from '../src/features/quotes/types';

afterEach(() => {
  queryClient.clear();
  vi.restoreAllMocks();
});

const first: RandomQuote = {
  id: 4,
  character_id: 3,
  text: 'Primeira citação',
  language: 'pt-BR',
  is_spoiler: false,
  character: { id: 3, name: 'Personagem' },
};
const response = (data: RandomQuote) => ({ data: { data } }) as AxiosResponse;
const failure = (status: number, headers = {}) =>
  new AxiosError('Falha de rede', undefined, undefined, undefined, {
    status,
    headers,
  } as AxiosResponse);

function mountDraw(characterId?: number) {
  let state!: ReturnType<typeof useRandomQuote>;
  const wrapper = mount(
    defineComponent({
      setup() {
        state = useRandomQuote(characterId);
        return () => h('div');
      },
    }),
    { global: { plugins: [[VueQueryPlugin, { queryClient }]] } },
  );
  return { state, wrapper };
}

it('uses the global route once and keeps the current quote on temporary failures or repeated draws', async () => {
  const get = vi
    .spyOn(http, 'get')
    .mockResolvedValueOnce(response(first))
    .mockRejectedValueOnce(failure(500))
    .mockResolvedValueOnce(response(first))
    .mockResolvedValueOnce(response({ ...first, id: 5 }));
  const { state, wrapper } = mountDraw();
  await flushPromises();
  expect(state.quote.value?.id).toBe(4);
  expect(get).toHaveBeenCalledWith('/api/v1/character/quotes/random', {
    params: { language: 'pt-BR', is_spoiler: '0' },
    signal: expect.any(AbortSignal),
  });
  window.dispatchEvent(new Event('focus'));
  await flushPromises();
  expect(get).toHaveBeenCalledTimes(1);
  const request = state.draw();
  await state.draw();
  await request;
  expect(get).toHaveBeenCalledTimes(2);
  expect(state.quote.value?.id).toBe(4);
  expect(state.error.value).toBeTruthy();
  await state.draw();
  expect(state.repeated.value).toBe(true);
  expect(state.quote.value?.id).toBe(4);
  await state.draw();
  expect(state.repeated.value).toBe(false);
  expect(state.quote.value?.id).toBe(5);
  wrapper.unmount();
});

it('draws for a specific character only on demand and treats 404 as an empty result', async () => {
  const get = vi
    .spyOn(http, 'get')
    .mockResolvedValueOnce(response(first))
    .mockRejectedValueOnce(failure(404));
  const { state, wrapper } = mountDraw(3);
  await flushPromises();
  expect(state.loading.value).toBe(false);
  expect(get).not.toHaveBeenCalled();
  await state.draw();
  expect(get).toHaveBeenCalledWith('/api/v1/character/quotes/random', {
    params: { language: 'pt-BR', is_spoiler: '0', character_id: 3 },
    signal: expect.any(AbortSignal),
  });
  expect(state.quote.value?.id).toBe(4);
  await state.draw();
  expect(state.quote.value).toBeNull();
  expect(state.error.value).toBeNull();
  wrapper.unmount();
});

it('rejects spoilers, unexpected languages and mismatched characters', async () => {
  vi.spyOn(http, 'get')
    .mockResolvedValueOnce(response({ ...first, is_spoiler: true }))
    .mockResolvedValueOnce(response({ ...first, language: 'en' }))
    .mockResolvedValueOnce(response(first));
  const { state, wrapper } = mountDraw(8);
  for (let attempt = 0; attempt < 3; attempt += 1) {
    await state.draw();
    expect(state.quote.value).toBeUndefined();
    expect(state.error.value).toBeTruthy();
  }
  wrapper.unmount();
});

it('honors Retry-After and clears the drawn quote on loss of access', async () => {
  const get = vi
    .spyOn(http, 'get')
    .mockResolvedValueOnce(response(first))
    .mockRejectedValueOnce(failure(403))
    .mockRejectedValueOnce(failure(429, { 'retry-after': '15' }));
  const { state, wrapper } = mountDraw();
  await flushPromises();
  await state.draw();
  expect(state.quote.value).toBeUndefined();
  await state.draw();
  expect(state.remaining.value).toBe(15);
  await state.draw();
  expect(get).toHaveBeenCalledTimes(3);
  wrapper.unmount();
});
