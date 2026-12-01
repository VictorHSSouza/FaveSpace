/** Endpoints da API agrupados por domínio. As telas só falam com a API por aqui. */
import { ApiError, csrf, getPage, getResource, http } from '@/lib/http';
import type {
  Anime,
  Character,
  CharacterEntry,
  Franchise,
  LibraryEntry,
  LibraryQuery,
  ListStatus,
  Quote,
  Review,
  TierSetting,
  User,
} from './types';

export const authApi = {
  me: () => http.get<User>('/user'),
  async login(body: { email: string; password: string }) {
    await csrf();
    return http.post<{ user: User }>('/login', body);
  },
  async register(body: {
    name: string;
    email: string;
    password: string;
    password_confirmation: string;
  }) {
    await csrf();
    return http.post<{ user: User }>('/register', body);
  },
  logout: () => http.post('/logout'),
  resendVerification: () => http.post('/email/verification-notification'),
  async forgotPassword(email: string) {
    await csrf();
    return http.post('/password/forgot', { email });
  },
  async resetPassword(body: {
    email: string;
    token: string;
    password: string;
    password_confirmation: string;
  }) {
    await csrf();
    return http.post('/password/reset', body);
  },
};

export const libraryApi = {
  list: (page: number, query: LibraryQuery = {}, signal?: AbortSignal) =>
    getPage<LibraryEntry>('/anime/lists', { page, ...query }, signal),
  show: (id: number, signal?: AbortSignal) =>
    getResource<LibraryEntry>(`/anime/lists/${id}`, undefined, signal),
  statuses: (signal?: AbortSignal) =>
    getResource<ListStatus[]>('/anime/lists/statuses', undefined, signal),
  add: (franchiseId: number) =>
    http.post<{ data: LibraryEntry }>('/anime/lists', { franchise_id: franchiseId }),
  update: (id: number, body: Record<string, unknown>) =>
    http.patch<{ data: LibraryEntry }>(`/anime/lists/${id}`, body),
  remove: (id: number, keepalive = false) => http.delete(`/anime/lists/${id}`, { keepalive }),
  /** Todas as versões da resenha (a atual e as anteriores), da mais nova para a mais antiga. */
  reviewHistory: (id: number, page: number, signal?: AbortSignal) =>
    getPage<Review>(`/anime/lists/${id}/history/reviews`, { page }, signal),
  /** Total de entradas que atendem aos filtros (usa só a primeira página). */
  count: async (query: LibraryQuery = {}, signal?: AbortSignal) =>
    (await libraryApi.list(1, query, signal)).meta.total,
  /** Todas as páginas (para a tier list), com limite de segurança. */
  async all(query: LibraryQuery, signal?: AbortSignal, maxPages = 20) {
    const first = await libraryApi.list(1, query, signal);
    const pages = Math.min(first.meta.last_page, maxPages);
    const rest = await Promise.all(
      Array.from({ length: pages - 1 }, (_, i) => libraryApi.list(i + 2, query, signal)),
    );
    return [first, ...rest].flatMap((page) => page.data);
  },
};

export const catalogApi = {
  /** Anime sorteado pela API (sempre com imagem). */
  randomAnime: (signal?: AbortSignal) => getResource<Anime>('/anime/random', undefined, signal),
  franchises: (page: number, q: string, signal?: AbortSignal) =>
    getPage<Franchise>(q ? '/anime/franchises/search' : '/anime/franchises', { page, q }, signal),
  franchise: (id: number, signal?: AbortSignal) =>
    getResource<Franchise>(`/anime/franchises/${id}`, undefined, signal),
  async favoriteFranchise(id: number, active: boolean) {
    const path = `/anime/franchises/${id}/favorite`;
    type Result = { data: { viewer_favorited: boolean; favorites_count?: number } };
    return (active ? await http.delete<Result>(path) : await http.post<Result>(path)).data;
  },
  characters: (franchiseId: number, page: number, signal?: AbortSignal) =>
    getPage<Character>('/character', { franchise_id: franchiseId, page }, signal),
};

export const characterApi = {
  library: (page: number, query: { sort?: string; order?: 'asc' | 'desc' }, signal?: AbortSignal) =>
    getPage<CharacterEntry>('/character/lists', { page, ...query }, signal),
  async randomQuote(signal?: AbortSignal): Promise<Quote | null> {
    try {
      return await getResource<Quote>(
        '/character/quotes/random',
        { language: 'pt-BR', is_spoiler: '0' },
        signal,
      );
    } catch (error) {
      if (error instanceof ApiError && error.status === 404) return null;
      throw error;
    }
  },
};

export const favoritesApi = {
  count: async (signal?: AbortSignal) =>
    (await getPage<unknown>('/me/favorites/catalog', {}, signal)).meta.total,
};

export const tierApi = {
  settings: (category: 'franchise' | 'anime' | 'character', signal?: AbortSignal) =>
    getResource<TierSetting>(`/me/tier-settings/${category}`, undefined, signal),
};
