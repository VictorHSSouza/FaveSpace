import { describe, expect, it } from 'vitest';
import { mount } from '@vue/test-utils';
import LibraryEntryCard from '../src/features/lists/LibraryEntryCard.vue';
import { workView } from '../src/features/catalog/presentation';
import { libraryRows } from '../src/features/lists/library';
import type { ListEntry } from '../src/features/lists/types';

const entry = (overrides: Partial<ListEntry> = {}): ListEntry => ({
  id: 12,
  user_id: 7,
  franchise_id: 3,
  franchise: { id: 3, title: 'Obra' },
  status_id: null,
  progress: null,
  score: null,
  score_manual: false,
  favorite: false,
  visibility: 'private',
  ...overrides,
});
describe('library presentation', () => {
  it('uses pagination metadata and preserves an unknown progress', () => {
    const [row] = libraryRows([entry()], {
      current_page: 2,
      per_page: 25,
      last_page: 2,
      total: 26,
    });
    expect(row?.position).toBe(26);
    expect(row?.total).toBeUndefined();
    expect(row?.percent).toBeUndefined();
  });
  it('does not substitute an old review when the current version is absent', () => {
    const historical = {
      id: 99,
      review: 'Antiga',
      visibility: 'private' as const,
      review_publication_id: 1,
      version_number: 1,
      is_current: false,
      created_at: '2026-01-01',
    };
    expect(libraryRows([entry({ reviews: [historical] })])[0]?.currentReview).toBeUndefined();
  });
  it('calculates progress only when every season has a known positive episode count', () => {
    const season = {
      id: 1,
      anime_id: 2,
      anime: { id: 2, franchise_id: 3, title: 'Temporada', episodes: 12 },
      status_id: null,
      progress: null,
      score: null,
    };
    expect(libraryRows([entry({ progress: 6, seasons: [season] })])[0]?.percent).toBe(50);
    expect(
      libraryRows([
        entry({
          progress: 6,
          seasons: [season, { ...season, anime: { ...season.anime, episodes: null } }],
        }),
      ])[0]?.percent,
    ).toBeUndefined();
  });
});

describe('shared work presentation', () => {
  it('prefers English, preserves a distinct original title and does not fabricate metadata', () => {
    expect(
      workView({ id: 1, title: 'Original', title_english: ' English ', image: null }, 'franchise'),
    ).toMatchObject({
      title: 'English',
      originalTitle: 'Original',
      metadata: [],
      genres: [],
      globalScore: undefined,
    });
    expect(workView({ id: 1, title: 'Original', title_english: '  ' }, 'franchise').title).toBe(
      'Original',
    );
  });
  it.each(['compact', 'diary', 'rating'] as const)(
    '%s preserves identity, status, missing score and inaccessible review',
    (mode) => {
      const row = libraryRows([
        entry({
          status: { id: 4, status: 'Watching' },
          reviews: [{ id: 2, review: 'Historical private text', is_current: false } as never],
        }),
      ])[0]!;
      const wrapper = mount(LibraryEntryCard, {
        props: { row, mode },
        global: { stubs: { RouterLink: { props: ['to'], template: '<a :href="to"><slot/></a>' } } },
      });
      expect(wrapper.find('a').attributes('href')).toBe('/franquias/3');
      expect(wrapper.text()).toContain('Sem nota');
      expect(wrapper.text()).toContain('Assistindo');
      expect(wrapper.text()).not.toContain('Historical private text');
      wrapper.unmount();
    },
  );
});

it('presents available catalogue dates in UTC and omits unavailable information', () => {
  const view = workView(
    {
      id: 1,
      title: 'Work',
      year_start: 1998,
      year_end: 1999,
      start_date: '1998-04-03',
      end_date: null,
      studios: [{ id: 1, name: 'Studio' }],
    },
    'franchise',
  );
  expect(view.metadata).toContain('1998–1999');
  expect(view.information?.find((item) => item.label === 'Estreia')?.value).toContain('1998');
  expect(view.information?.map((item) => item.label)).not.toContain('Término');
  expect(view.information?.find((item) => item.label === 'Estúdios')?.value).toBe('Studio');
});
