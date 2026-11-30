import { afterEach, expect, it, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import QuoteCard from '../src/features/quotes/QuoteCard.vue';
import {
  characterForm,
  characterPatch,
  characterCreateBody,
} from '../src/features/characters/form';
import { getTierItems } from '../src/features/tiers/api';
import { listForm, listPatch } from '../src/features/lists/form';
import { http } from '../src/lib/http';
import { uniqueFeed } from '../src/features/feed/feed';
import type { FeedItem } from '../src/features/feed/types';
afterEach(() => vi.restoreAllMocks());
it('does not mount spoiler text before consent and resets consent for a new quote', async () => {
  const quote = {
    id: 1,
    character_id: 4,
    text: 'Hidden <script>unsafe()</script>',
    language: 'pt-BR',
    is_spoiler: true,
  };
  const wrapper = mount(QuoteCard, { props: { quote, character: 'Name' } });
  expect(wrapper.text()).not.toContain('Hidden');
  await wrapper.get('button').trigger('click');
  expect(wrapper.get('blockquote').text()).toBe(quote.text);
  expect(wrapper.find('script').exists()).toBe(false);
  await wrapper.setProps({ quote: { ...quote, id: 2, text: 'New spoiler' } });
  expect(wrapper.text()).not.toContain('New spoiler');
  wrapper.unmount();
});
it('keeps character PATCH partial, includes null current review identity and clears scores explicitly', () => {
  const initial = characterForm();
  expect(characterPatch(initial, { ...initial, score: 8.5 }, null)).toEqual({ score: 8.5 });
  expect(characterPatch(initial, { ...initial, review: 'New review' }, null)).toEqual({
    review: 'New review',
    expected_review_id: null,
  });
  expect(characterPatch({ ...initial, score: 8 }, { ...initial, score: null }, 3)).toEqual({
    score: null,
  });
  expect(
    characterPatch(
      { ...initial, tier_mode: 'manual', tier_id: 3 },
      { ...initial, tier_mode: 'automatic', tier_id: null },
      3,
    ),
  ).toEqual({ tier_mode: 'automatic', tier_id: null });
});
it('adds tier changes to the franchise transaction without publishing a review', () => {
  const initial = listForm();
  expect(listPatch(initial, { ...initial, tier_mode: 'manual', tier_id: 12 }, null)).toEqual({
    tier_mode: 'manual',
    tier_id: 12,
  });
});
it('loads every authorized collection page for TierList, retaining the cancellation signal', async () => {
  const get = vi.spyOn(http, 'get').mockImplementation(async (_url, config) => {
    const params = config?.params as { page: number };
    return {
      data: {
        data: [{ id: params.page, tier_id: 8, franchise: { title: `Page ${params.page}` } }],
        meta: { current_page: params.page, last_page: 2, total: 26, per_page: 25 },
      },
    } as never;
  });
  const controller = new AbortController();
  const items = await getTierItems('franchise', controller.signal);
  expect(items.map((item) => item.title)).toEqual(['Page 1', 'Page 2']);
  expect(get).toHaveBeenCalledTimes(2);
  expect(get.mock.calls.every(([, config]) => config?.signal === controller.signal)).toBe(true);
});
it('does not merge character and franchise activity IDs', () => {
  const items = [
    { id: 7, type: 'character_review_update' },
    { id: 7, type: 'franchise_list_update' },
    { id: 7, type: 'character_review_update' },
  ] as FeedItem[];
  expect(
    uniqueFeed([{ data: items, meta: { current_page: 1, last_page: 1, total: 3, per_page: 25 } }]),
  ).toHaveLength(2);
});

it('creates a review with expected null identity and the explicit audiences shown in the editor', () => {
  const initial = characterForm();
  expect(
    characterCreateBody(4, initial, { ...initial, visibility: 'public', review: 'First' }),
  ).toMatchObject({
    character_id: 4,
    visibility: 'public',
    review_visibility: 'private',
    history_visibility: 'private',
    review: 'First',
    expected_review_id: null,
  });
});
