import { afterEach, expect, it, vi } from 'vitest';
import { mount, flushPromises } from '@vue/test-utils';
import { VueQueryPlugin } from '@tanstack/vue-query';
import HomePage from '../src/features/home/HomePage.vue';
import { http } from '../src/lib/http';
import { queryClient } from '../src/lib/query';
afterEach(() => {
  queryClient.clear();
  vi.restoreAllMocks();
});
it('uses global totals and highest personal score, excludes inaccessible favorites without per-item requests', async () => {
  const get = vi.spyOn(http, 'get').mockImplementation(async (url, config) => {
    if (url.endsWith('/character/quotes/random')) {
      return {
        data: {
          data: {
            id: 1,
            text: 'Uma citação da API',
            character_id: 3,
            character: { id: 3, name: 'Um personagem' },
            language: 'pt-BR',
            is_spoiler: false,
          },
        },
      } as never;
    }
    const params = config?.params as Record<string, unknown> | undefined;
    const body = url.endsWith('/character/lists')
      ? { data: [], meta: { total: 0 } }
      : url.endsWith('/catalog')
        ? {
            data: [
              { id: 1, type: 'anime', target: { id: 5, title: 'Favorite' } },
              { id: 2, type: 'list', target: null },
            ],
            meta: { total: 80 },
          }
        : params?.score_min === 10
          ? { data: [], meta: { total: 31 } }
          : {
              data: [
                {
                  id: 6,
                  score: 9.5,
                  franchise_id: 7,
                  franchise: {
                    id: 7,
                    title: 'Original',
                    title_english: 'Highest personal score',
                    score_average: 6.2,
                  },
                },
              ],
              meta: { total: 120 },
            };
    return { data: body } as never;
  });
  const wrapper = mount(HomePage, {
    global: {
      plugins: [[VueQueryPlugin, { queryClient }]],
      stubs: { RouterLink: { props: ['to'], template: '<a :href="to"><slot/></a>' } },
    },
  });
  await flushPromises();
  expect(wrapper.text()).toContain('120');
  expect(wrapper.text()).toContain('80');
  expect(wrapper.text()).toContain('31');
  expect(
    wrapper.find('a[aria-label="Sua maior nota: Highest personal score"]').attributes('href'),
  ).toBe('/franquias/7');
  expect(wrapper.text()).toContain('9,5');
  expect(wrapper.text()).not.toContain('6,2');
  expect(wrapper.findAll('.work-card')).toHaveLength(1);
  expect(wrapper.get('blockquote').text()).toBe('Uma citação da API');
  expect(wrapper.get('figure figcaption').text()).toContain('Um personagem');
  expect(get).toHaveBeenCalledTimes(5);
  expect(
    get.mock.calls
      .filter(([url]) => url === '/api/v1/anime/lists')
      .map(([, config]) => config?.params),
  ).toEqual([
    { page: 1, sort: 'score', order: 'desc' },
    { page: 1, sort: 'score', order: 'desc', score_min: 10, score_max: 10 },
  ]);
  wrapper.unmount();
});
