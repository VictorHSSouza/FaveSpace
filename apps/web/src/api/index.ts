/** Endpoints da API agrupados por domínio. As telas só falam com a API por aqui. */
import { ApiError, apiUrl, csrf, getPage, getResource, http, toPage } from '@/lib/http';
import type { UsernameReason } from '@/lib/username';
import type {
  AccountExportState,
  CharacterNickname,
  Achievement,
  Anime,
  AppNotification,
  AttachmentInput,
  Challenge,
  ChallengeEntry,
  ChallengeRanking,
  ChallengeStatus,
  CatalogFavorite,
  Character,
  CharacterEntry,
  ChatMessage,
  CloseFriend,
  CollectionCard,
  CollectionComment,
  CollectionDetail,
  CollectionItem,
  Compatibility,
  ContentReportItem,
  Conversation,
  DescriptionImportResult,
  DiscoverSection,
  FavoritesSummary,
  UserFavorites,
  FeedCardPage,
  FeedItem,
  FeedTab,
  FollowRequest,
  Franchise,
  LegalSummary,
  LibraryEntry,
  LibraryQuery,
  LibraryStats,
  ListStatus,
  MessagePrivacy,
  MessageReportItem,
  Page,
  PersonResult,
  PersonSummary,
  Premieres,
  PrivacySettings,
  Profile,
  ProfileReportCategory,
  PushDevice,
  PushPreferences,
  PushSettings,
  Quote,
  QuoteImportResult,
  Recap,
  Review,
  ReviewComment,
  ReviewDetail,
  ReviewKind,
  SavedReview,
  SavedTierTemplate,
  SeasonEntry,
  SeasonFriends,
  Suggestion,
  TierCategory,
  TierPlacement,
  TierScaleInput,
  TierScaleRow,
  TierSetting,
  TierShare,
  TierTemplateInput,
  User,
  UsernameState,
  UserReportItem,
  Visibility,
  WeeklyRecap,
} from './types';

export const authApi = {
  me: () => http.get<User>('/user'),
  /** `login`: e-mail ou nome de usuário (com ou sem `@`); `email` serve à API anterior. */
  async login(body: { login: string; email?: string; password: string; remember?: boolean }) {
    await csrf();
    return http.post<{ user: User; deletion_cancelled?: boolean }>('/login', body);
  },
  async register(body: {
    name: string;
    username: string;
    email: string;
    password: string;
    password_confirmation: string;
    remember?: boolean;
    /** Aceite dos Termos e da Privacidade e a idade mínima: obrigatórios. */
    accept_terms: boolean;
    minimum_age: boolean;
  }) {
    await csrf();
    return http.post<{ user: User }>('/register', body);
  },
  /** Com o endereço de notificações, este aparelho deixa de receber avisos da conta. */
  logout: (pushEndpoint?: string) => http.post('/logout', { push_endpoint: pushEndpoint }),
  /** Encerra a sessão em todos os aparelhos, inclusive neste. */
  logoutAll: () => http.post('/logout-all'),
  changePassword: (body: {
    current_password: string;
    password: string;
    password_confirmation: string;
  }) => http.put('/password', body),
  resendVerification: () => http.post('/email/verification-notification'),
  /** Formas de entrar ligadas no servidor. Sem as chaves do Google, o botão não aparece. */
  providers: async () => (await http.get<{ data: { google: boolean } }>('/auth/providers')).data,
  /** Endereço aberto como página inteira: leva ao Google e volta ao site. */
  googleUrl: (intent: 'login' | 'link' = 'login') =>
    apiUrl(`/auth/google/redirect${intent === 'link' ? '?intent=link' : ''}`),
  googlePending: async () =>
    (await http.get<{ data: { name: string; email: string } }>('/auth/google/pending')).data,
  async googleRegister(body: {
    name: string;
    username: string;
    accept_terms: boolean;
    minimum_age: boolean;
  }) {
    await csrf();
    return http.post<{ user: User }>('/auth/google/register', body);
  },
  /** Conta sem senha própria (criada pelo Google) cria uma sem informar a atual. */
  createPassword: (body: { password: string; password_confirmation: string }) =>
    http.post('/me/password', body),
  unlinkGoogle: () => http.delete('/me/google'),
  /** O endereço novo só vale depois do link enviado a ele. */
  changeEmail: async (body: { email: string; current_password: string }) =>
    (await http.put<{ data: { pending_email: string } }>('/me/email', body)).data,
  cancelEmailChange: () => http.delete('/me/email'),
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

export const usernameApi = {
  /** Funciona sem conta, para o cadastro. */
  availability: (username: string, signal?: AbortSignal) =>
    getResource<{ username: string; available: boolean; reason: UsernameReason | null }>(
      '/usernames/availability',
      { username },
      signal,
    ),
  show: (signal?: AbortSignal) => getResource<UsernameState>('/me/username', undefined, signal),
  save: (username: string) => http.put<{ data: UsernameState }>('/me/username', { username }),
};

/** Lê todas as páginas de uma listagem, com limite de segurança. */
async function allPages<T>(load: (page: number) => Promise<Page<T>>, maxPages = 20) {
  const first = await load(1);
  const pages = Math.min(first.meta.last_page, maxPages);
  const rest = await Promise.all(Array.from({ length: pages - 1 }, (_, i) => load(i + 2)));
  return [first, ...rest].flatMap((page) => page.data);
}

export const libraryApi = {
  /** Biblioteca do usuário logado ou, com `userId`, a parte visível da de outra pessoa. */
  list: (page: number, query: LibraryQuery = {}, signal?: AbortSignal, userId?: number) =>
    getPage<LibraryEntry>(
      userId ? `/anime/users/${userId}/lists` : '/anime/lists',
      { page, ...query },
      signal,
    ),
  show: (id: number, signal?: AbortSignal) =>
    getResource<LibraryEntry>(`/anime/lists/${id}`, undefined, signal),
  statuses: (signal?: AbortSignal) =>
    getResource<ListStatus[]>('/anime/lists/statuses', undefined, signal),
  /** Sem `visibility`, vale a audiência padrão da conta. */
  add: (franchiseId: number, visibility?: Visibility) =>
    http.post<{ data: LibraryEntry }>('/anime/lists', { franchise_id: franchiseId, visibility }),
  update: (id: number, body: Record<string, unknown>) =>
    http.patch<{ data: LibraryEntry }>(`/anime/lists/${id}`, body),
  remove: (id: number, keepalive = false) => http.delete(`/anime/lists/${id}`, { keepalive }),
  /** Todas as versões da resenha (a atual e as anteriores), da mais nova para a mais antiga. */
  reviewHistory: (id: number, page: number, signal?: AbortSignal) =>
    getPage<Review>(`/anime/lists/${id}/history/reviews`, { page }, signal),
  /** Status, progresso, nota, conclusão e resenha de uma temporada, filme ou especial. */
  updateSeason: (id: number, seasonId: number, body: Record<string, unknown>) =>
    http.patch<{ data: SeasonEntry }>(`/anime/lists/${id}/seasons/${seasonId}`, body),
  /** Versões da resenha de uma temporada, da mais nova para a mais antiga. */
  seasonReviewHistory: (id: number, seasonId: number, page: number, signal?: AbortSignal) =>
    getPage<Review>(`/anime/lists/${id}/seasons/${seasonId}/history/reviews`, { page }, signal),
  /** Total de entradas que atendem aos filtros (usa só a primeira página). */
  count: async (query: LibraryQuery = {}, signal?: AbortSignal) =>
    (await libraryApi.list(1, query, signal)).meta.total,
  /** Todas as páginas (para a tier list), com limite de segurança. */
  all: (query: LibraryQuery, signal?: AbortSignal, userId?: number) =>
    allPages((page) => libraryApi.list(page, query, signal, userId)),
  /** Todas as temporadas acompanhadas (para a tier list). */
  allSeasons: (query: LibraryQuery, signal?: AbortSignal, userId?: number) =>
    allPages((page) =>
      getPage<SeasonEntry & { franchise_list_id: number }>(
        userId ? `/anime/users/${userId}/lists/seasons` : '/anime/lists/seasons',
        { page, ...query },
        signal,
      ),
    ),
};

export const catalogApi = {
  /** Fonte do catálogo em uso (anilist, mal, tmdb), para o crédito que cada uma exige. */
  source: () => getResource<{ source: string }>('/public/catalog-source'),
  /** Anime sorteado pela API (sempre com imagem). */
  randomAnime: (signal?: AbortSignal) => getResource<Anime>('/anime/random', undefined, signal),
  /** Estreias da semana (ou as próximas, se a semana não tiver nenhuma). */
  premieres: (signal?: AbortSignal) =>
    getResource<Premieres>('/anime/premieres', undefined, signal),
  franchises: (page: number, q: string, signal?: AbortSignal) =>
    getPage<Franchise>(q ? '/anime/franchises/search' : '/anime/franchises', { page, q }, signal),
  franchise: (id: number, signal?: AbortSignal) =>
    getResource<Franchise>(`/anime/franchises/${id}`, undefined, signal),
  /** Um anime (temporada, filme, OVA) com sinopse, gêneros e estúdios. */
  anime: (id: number, signal?: AbortSignal) =>
    getResource<Anime>(`/anime/${id}`, undefined, signal),
  async favoriteFranchise(id: number, active: boolean, keepalive = false) {
    const path = `/anime/franchises/${id}/favorite`;
    type Result = { data: { viewer_favorited: boolean; favorites_count?: number } };
    return (active ? await http.delete<Result>(path, { keepalive }) : await http.post<Result>(path))
      .data;
  },
  characters: (franchiseId: number, page: number, signal?: AbortSignal) =>
    getPage<Character>('/character', { franchise_id: franchiseId, page }, signal),
};

type CharacterQuery = {
  q?: string;
  character_id?: number;
  sort?: string;
  order?: 'asc' | 'desc';
};

export const characterApi = {
  /** Personagens avaliados por um usuário (o próprio, se `userId` não vier). */
  library: (page: number, query: CharacterQuery, signal?: AbortSignal, userId?: number) =>
    getPage<CharacterEntry>(
      userId ? `/character/users/${userId}/lists` : '/character/lists',
      { page, ...query },
      signal,
    ),
  catalog: (page: number, q: string, signal?: AbortSignal) =>
    getPage<Character>(
      q ? '/character/search' : '/character',
      // Com texto, a API ordena por relevância (nome igual, depois começando com o texto).
      q ? { page, q } : { page, sort: 'favourites', order: 'desc' },
      signal,
    ),
  show: (id: number, signal?: AbortSignal) =>
    getResource<Character>(`/character/${id}`, undefined, signal),
  async favorite(id: number, active: boolean, keepalive = false) {
    const path = `/character/${id}/favorite`;
    type Result = { data: { viewer_favorited: boolean } };
    return (active ? await http.delete<Result>(path, { keepalive }) : await http.post<Result>(path))
      .data;
  },
  /** Catálogo de citações (já vem com o personagem), filtrável por texto. */
  allQuotes: (page: number, q: string, signal?: AbortSignal) =>
    getPage<Quote>('/character/quotes', { page, q: q || undefined }, signal),
  quotes: (id: number, signal?: AbortSignal) =>
    getPage<Omit<Quote, 'character'>>(`/character/${id}/quotes`, {}, signal),
  /** Sugere uma citação; ela só aparece depois que a moderação aprovar. */
  suggestQuote: (body: {
    character_id: number;
    text: string;
    language: string;
    is_spoiler: boolean;
  }) => http.post<{ data: Quote }>('/character/quotes', body),
  likeQuote: async (id: number, on: boolean) =>
    (
      await (on
        ? http.post<{ data: { likes_count: number } }>(`/character/quotes/${id}/like`)
        : http.delete<{ data: { likes_count: number } }>(`/character/quotes/${id}/like`))
    ).data,
  /** Mais curtidas na semana (ou desde sempre). */
  quoteRanking: (period: 'week' | 'all', limit = 6, signal?: AbortSignal) =>
    getResource<Quote[]>('/character/quotes/ranking', { period, limit }, signal),
  mySuggestions: (signal?: AbortSignal) => getPage<Quote>('/me/quote-suggestions', {}, signal),
  /** Todos os personagens avaliados (para a tier list). */
  all: (query: CharacterQuery, signal?: AbortSignal, userId?: number) =>
    allPages((page) => characterApi.library(page, query, signal, userId)),
  /** O personagem na lista da pessoa, se estiver lá. */
  async entryFor(character: Character, signal?: AbortSignal, userId?: number) {
    const page = await characterApi.library(1, { character_id: character.id }, signal, userId);
    return page.data.find((entry) => entry.character_id === character.id) ?? null;
  },
  save: (body: Record<string, unknown>, entryId?: number) =>
    entryId
      ? http.patch<{ data: CharacterEntry }>(`/character/lists/${entryId}`, body)
      : http.post<{ data: CharacterEntry }>('/character/lists', body),
  remove: (entryId: number) => http.delete(`/character/lists/${entryId}`),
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

/** Explorar personalizado e primeiro acesso. */
export const discoverApi = {
  sections: (signal?: AbortSignal) =>
    getResource<{ sections: DiscoverSection[] }>('/me/discover', undefined, signal),
  /** "Não tenho interesse": o anime deixa de ser sugerido. */
  dismiss: (franchiseId: number) => http.put(`/me/discover/dismissals/${franchiseId}`),
  restore: (franchiseId: number) => http.delete(`/me/discover/dismissals/${franchiseId}`),
  /** Populares de gêneros variados para o primeiro acesso. */
  starterPicks: (signal?: AbortSignal) =>
    getResource<Franchise[]>('/me/onboarding/picks', undefined, signal),
  /** Salva as escolhas do primeiro acesso; `complete` encerra (também ao pular). */
  onboard: (body: {
    items?: { franchise_id: number; score?: number | null }[];
    follow_ids?: number[];
    default_visibility?: Visibility;
    complete?: boolean;
  }) =>
    http.post<{
      data: { added: number; onboarded_at: string | null; default_visibility: Visibility | null };
    }>('/me/onboarding', body),
};

export const hiddenReviewsApi = {
  list: (page = 1, signal?: AbortSignal) =>
    getPage<Pick<Franchise, 'id' | 'title' | 'title_english' | 'image'>>(
      '/me/hidden-reviews',
      { page },
      signal,
    ),
  set: (franchiseId: number, hide: boolean) =>
    hide
      ? http.put(`/me/hidden-reviews/${franchiseId}`)
      : http.delete(`/me/hidden-reviews/${franchiseId}`),
};

export const profileApi = {
  show: (id?: number, signal?: AbortSignal) =>
    getResource<Profile>(id ? `/profile/${id}` : '/profile/me', undefined, signal),
  update: (body: { name?: string; bio?: string | null }) =>
    http.put<{ data: Profile }>('/profile/me', body),
  /** Perfil público: segue na hora (`following`). Privado: cria um único pedido (`requested`). */
  follow: (id: number) =>
    http.post<{ data: { status: 'following' | 'requested' } }>(`/users/${id}/follow`),
  /** Deixa de seguir ou cancela o pedido pendente. */
  unfollow: (id: number) => http.delete(`/users/${id}/follow`),
  /** Bloquear desfaz os seguidores dos dois lados; a outra pessoa não é avisada. */
  block: (id: number) => http.post(`/users/${id}/block`),
  unblock: (id: number) => http.delete(`/users/${id}/block`),
  blocks: (page = 1, signal?: AbortSignal) =>
    getPage<{ id: number; blocked: PersonSummary }>('/blocks', { page }, signal),
  /** Liga ou desliga o sininho de alguém que eu sigo. */
  notifyActivity: (id: number, on: boolean) =>
    http.patch(`/users/${id}/follow`, { notify_activity: on }),
  /** Pessoas por nome ou @usuário (perfis privados aparecem só com o cartão público). */
  search: (q: string, page = 1, signal?: AbortSignal) =>
    getPage<PersonResult>('/users/search', { q, page }, signal),
  followers: (id: number, page = 1, signal?: AbortSignal) =>
    getPage<Profile>(`/users/${id}/followers`, { page }, signal),
  following: (id: number, page = 1, signal?: AbortSignal) =>
    getPage<Profile>(`/users/${id}/following`, { page }, signal),
  /** Quão parecido é o meu gosto com o dessa pessoa. */
  compatibility: (id: number, signal?: AbortSignal) =>
    getResource<Compatibility>(`/users/${id}/compatibility`, undefined, signal),
  /** Até 12 pessoas para seguir, cada uma com o motivo, a compatibilidade e até 3 capas. */
  suggestions: (signal?: AbortSignal) =>
    getResource<Suggestion[]>('/me/suggestions', undefined, signal),
  /** Tira alguém dos meus seguidores. */
  removeFollower: (id: number) => http.delete(`/me/followers/${id}`),
  requests: (direction: 'received' | 'sent', page = 1, signal?: AbortSignal) =>
    getPage<FollowRequest>('/me/follow-requests', { direction, page }, signal),
  decide: (requestId: number, decision: 'accepted' | 'declined') =>
    http.patch(`/follow-requests/${requestId}`, { decision }),
  /** Estatísticas da biblioteca de anime (as minhas ou as que a pessoa deixa eu ver). */
  stats: (id: number, signal?: AbortSignal) =>
    getResource<LibraryStats>(`/anime/users/${id}/stats`, undefined, signal),
  /** Biblioteca pública de outro usuário (só o que ele deixou visível). */
  library: (id: number, signal?: AbortSignal) =>
    getPage<LibraryEntry>(
      `/anime/users/${id}/lists`,
      { sort: 'score', order: 'desc', view: 'card' },
      signal,
    ),
};

export const feedApi = {
  list: (page: number, signal?: AbortSignal) => getPage<FeedItem>('/feed', { page }, signal),
  /** Feed novo: "Para você" ou "Seguindo", 20 cartões por vez, continuando por `cursor`. */
  cards: (tab: FeedTab, cursor: string | null, signal?: AbortSignal) =>
    http.get<FeedCardPage>('/feed', { tab, cursor }, signal),
};

/** Citações (só administradores). */
export const quoteAdminApi = {
  list: (page: number, signal?: AbortSignal, status?: 'pending' | 'approved' | 'rejected') =>
    getPage<Quote>('/moderation/character-quotes', { page, status }, signal),
  save: (body: Record<string, unknown>, id?: number) =>
    id
      ? http.patch<{ data: Quote }>(`/moderation/character-quotes/${id}`, body)
      : http.post<{ data: Quote }>('/moderation/character-quotes', body),
  remove: (id: number, keepalive = false) =>
    http.delete(`/moderation/character-quotes/${id}`, { keepalive }),
  /** Lote de citações: `dryRun` só classifica; sem ele, grava as novas. */
  import: async (items: unknown[], dryRun: boolean) =>
    (
      await http.post<{ data: QuoteImportResult }>('/moderation/character-quotes/import', {
        dry_run: dryRun,
        items,
      })
    ).data,
};

/** Apelidos dos personagens (admin e editor). Tirar um da importação só o esconde. */
export const nicknameAdminApi = {
  list: (characterId: number, signal?: AbortSignal) =>
    getResource<CharacterNickname[]>(
      `/moderation/characters/${characterId}/nicknames`,
      undefined,
      signal,
    ),
  add: async (characterId: number, nickname: string) =>
    (
      await http.post<{ data: CharacterNickname }>(
        `/moderation/characters/${characterId}/nicknames`,
        { nickname },
      )
    ).data,
  /** Devolve o apelido escondido (importação) ou `null` (da equipe, apagado de vez). */
  remove: async (id: number) =>
    (await http.delete<{ data: CharacterNickname | null }>(`/moderation/character-nicknames/${id}`))
      .data,
  restore: async (id: number) =>
    (await http.post<{ data: CharacterNickname }>(`/moderation/character-nicknames/${id}/restore`))
      .data,
};

/** Descrições revisadas do catálogo, importadas em lote (só administradores). */
export const descriptionAdminApi = {
  import: async (items: unknown[], dryRun: boolean) =>
    (
      await http.post<{ data: DescriptionImportResult }>('/moderation/descriptions/import', {
        dry_run: dryRun,
        items,
      })
    ).data,
};

export const favoritesApi = {
  summary: (signal?: AbortSignal) =>
    getResource<FavoritesSummary>('/me/favorites', undefined, signal),
  catalog: (type: 'franchise' | 'character', page: number, signal?: AbortSignal) =>
    getPage<CatalogFavorite>('/me/favorites/catalog', { type, page }, signal),
  ofUser: (userId: number, signal?: AbortSignal) =>
    getResource<UserFavorites>(`/users/${userId}/favorites`, undefined, signal),
  catalogOfUser: (
    userId: number,
    type: 'franchise' | 'character',
    page: number,
    signal?: AbortSignal,
  ) => getPage<CatalogFavorite>(`/users/${userId}/favorites/catalog`, { type, page }, signal),
  reviews: (page: number, signal?: AbortSignal) =>
    getPage<SavedReview>('/me/favorites/texts', { type: 'review', page }, signal),
};

export const tierApi = {
  settings: (category: TierCategory, signal?: AbortSignal) =>
    getResource<TierSetting>(`/me/tier-settings/${category}`, undefined, signal),
  save: async (category: TierCategory, body: TierScaleInput) =>
    (await http.put<{ data: TierSetting }>(`/me/tier-settings/${category}`, body)).data,
  templates: (signal?: AbortSignal) =>
    getResource<SavedTierTemplate[]>('/me/tier-templates', undefined, signal),
  /** Os tiers de outra pessoa, para copiar como modelo. */
  ofUser: (userId: number, category: TierCategory) =>
    getResource<TierScaleRow[]>(`/users/${userId}/tier-settings/${category}`),
  /** Salva um modelo; um de mesmo nome é substituído. */
  saveTemplate: async (body: TierTemplateInput) =>
    (await http.post<{ data: SavedTierTemplate }>('/me/tier-templates', body)).data,
  removeTemplate: (id: number) => http.delete(`/me/tier-templates/${id}`),
  /** Muda o item de lugar; com `tier_id`, fixa nesse tier; com `tier_mode`, volta ao da nota. */
  place: async (category: TierCategory, entryId: number, body: TierPlacement) =>
    (
      await http.patch<{ data: TierSetting }>(
        `/me/tier-settings/${category}/items/${entryId}/position`,
        body,
      )
    ).data,
  /** Volta o tier à ordem padrão: maior nota primeiro, empatando pelo que entrou antes. */
  sortByScore: async (category: TierCategory, tierId: number) =>
    (
      await http.delete<{ data: TierSetting }>(
        `/me/tier-settings/${category}/tiers/${tierId}/custom-order`,
      )
    ).data,
};

export const notificationApi = {
  list: (page = 1, signal?: AbortSignal) =>
    getPage<AppNotification>('/notifications', { page }, signal),
  unreadCount: async (signal?: AbortSignal) =>
    (await http.get<{ data: { unread: number } }>('/notifications/unread-count', undefined, signal))
      .data.unread,
  read: (id: string) => http.patch(`/notifications/${id}`),
  readAll: () => http.post('/notifications/read-all'),
};

/** Mensagens privadas: conversas, solicitações, "Visto" e denúncias. */
export const messageApi = {
  conversations: (folder: 'inbox' | 'requests', cursor: string | null, signal?: AbortSignal) =>
    http.get<{ data: Conversation[]; meta: { next_cursor: string | null } }>(
      '/conversations',
      { folder, cursor },
      signal,
    ),
  /** Abre a conversa com uma pessoa (cria se ainda não existe). */
  open: async (userId: number) =>
    (await http.post<{ data: Conversation }>('/conversations', { user_id: userId })).data,
  show: async (id: number, signal?: AbortSignal) =>
    (await http.get<{ data: Conversation }>(`/conversations/${id}`, undefined, signal)).data,
  unread: async (signal?: AbortSignal) =>
    (
      await http.get<{ data: { conversations: number; requests: number } }>(
        '/conversations/unread-count',
        undefined,
        signal,
      )
    ).data,
  accept: async (id: number) =>
    (await http.post<{ data: Conversation }>(`/conversations/${id}/accept`)).data,
  decline: async (id: number) =>
    (await http.post<{ data: Conversation }>(`/conversations/${id}/decline`)).data,
  read: (id: number, messageId?: number) =>
    http.patch(`/conversations/${id}/read`, messageId ? { message_id: messageId } : {}),
  messages: (id: number, params: { before?: number; after?: number }, signal?: AbortSignal) =>
    http.get<{ data: ChatMessage[]; meta: { has_more: boolean } }>(
      `/conversations/${id}/messages`,
      params,
      signal,
    ),
  send: async (id: number, body: { body?: string; attachment?: AttachmentInput }) =>
    (await http.post<{ data: ChatMessage }>(`/conversations/${id}/messages`, body)).data,
  remove: async (messageId: number) =>
    (await http.delete<{ data: ChatMessage }>(`/messages/${messageId}`)).data,
  report: (messageId: number, reason: string) =>
    http.post(`/messages/${messageId}/reports`, { reason }),
};

/** Curtir, salvar e comentar resenhas (de anime ou de personagem). */
export const reviewApi = {
  /** Null quando a resenha não existe ou o leitor não pode vê-la. */
  async show(kind: ReviewKind, id: number, signal?: AbortSignal): Promise<ReviewDetail | null> {
    try {
      return await getResource<ReviewDetail>(`/reviews/${kind}/${id}`, { with: 'entry' }, signal);
    } catch (error) {
      if (error instanceof ApiError && error.status === 404) return null;
      throw error;
    }
  },
  like: (kind: ReviewKind, id: number, on: boolean) =>
    on
      ? http.post<{ data: { count: number } }>(`/reviews/${kind}/${id}/like`)
      : http.delete(`/reviews/${kind}/${id}/like`),
  save: (kind: ReviewKind, id: number, on: boolean, keepalive = false) =>
    on
      ? http.post(`/reviews/${kind}/${id}/favorite`)
      : http.delete(`/reviews/${kind}/${id}/favorite`, { keepalive }),
  /** Quem dá para marcar: pessoas que podem ler a resenha. */
  mentionable: (kind: ReviewKind, id: number, q: string, signal?: AbortSignal) =>
    getResource<PersonSummary[]>(`/reviews/${kind}/${id}/mentions`, q ? { q } : undefined, signal),
  comments: (kind: ReviewKind, id: number, page = 1, signal?: AbortSignal) =>
    getPage<ReviewComment>(`/reviews/${kind}/${id}/comments`, { page }, signal),
  comment: async (
    kind: ReviewKind,
    id: number,
    body: { body: string; parent_id?: number | null; contains_spoilers?: boolean },
  ) => (await http.post<{ data: ReviewComment }>(`/reviews/${kind}/${id}/comments`, body)).data,
  deleteComment: (id: number) => http.delete(`/comments/${id}`),
  report: (kind: ReviewKind, id: number, reason: string) =>
    http.post(`/reviews/${kind}/${id}/reports`, { reason }),
  reportComment: (id: number, reason: string) => http.post(`/comments/${id}/reports`, { reason }),
};

/** Privacidade do perfil, audiência padrão dos itens novos e amigos próximos. */
export const privacyApi = {
  get: (signal?: AbortSignal) => getResource<PrivacySettings>('/me/privacy', undefined, signal),
  update: async (body: {
    visibility?: 'public' | 'private';
    default_visibility?: Visibility;
    favorites_visibility?: Visibility;
    apply_to_existing?: boolean;
    show_spoilers?: boolean;
    message_privacy?: MessagePrivacy;
  }) => (await http.patch<{ data: PrivacySettings }>('/me/privacy', body)).data,
  closeFriends: (page = 1, signal?: AbortSignal) =>
    getPage<CloseFriend>('/me/close-friends', { page }, signal),
  addCloseFriend: (userId: number) => http.post(`/users/${userId}/close-friends`),
  removeCloseFriend: (membershipId: number) => http.delete(`/close-friends/${membershipId}`),
};

/** Notificações no aparelho: preferências da conta e aparelhos ativados. */
export const pushApi = {
  get: (signal?: AbortSignal) => getResource<PushSettings>('/me/push', undefined, signal),
  updatePreferences: async (changes: Partial<PushPreferences>) =>
    (await http.patch<{ data: PushPreferences }>('/me/push/preferences', changes)).data,
  addDevice: async (subscription: PushSubscriptionJSON, name: string) =>
    (
      await http.post<{ data: PushDevice }>('/me/push/devices', {
        endpoint: subscription.endpoint,
        keys: subscription.keys,
        name,
      })
    ).data,
  removeDevice: (id: number) => http.delete(`/me/push/devices/${id}`),
  test: async (id: number) =>
    (
      await http.post<{ data: { status: 'sent' | 'gone' | 'retry' | 'failed' } }>(
        `/me/push/devices/${id}/test`,
      )
    ).data.status,
};

/** Desafios: listar, votar (o Top inteiro de uma vez), ranking e sugerir. */
export const challengeApi = {
  list: (
    query: { status?: 'active' | 'closed'; participated?: boolean; page?: number } = {},
    signal?: AbortSignal,
  ) =>
    getPage<Challenge>(
      '/challenges',
      { ...query, participated: query.participated ? 1 : undefined },
      signal,
    ),
  show: (slug: string, signal?: AbortSignal) =>
    getResource<Challenge>(`/challenges/${slug}`, undefined, signal),
  save: async (
    slug: string,
    body: { picks: { character_ids: number[] }[]; caption?: string | null },
  ) => (await http.put<{ data: ChallengeEntry }>(`/challenges/${slug}/entry`, body)).data,
  remove: (slug: string) => http.delete(`/challenges/${slug}/entry`),
  /** Os Tops de uma pessoa que eu posso ver. */
  userEntries: (userId: number, signal?: AbortSignal) =>
    getPage<ChallengeEntry>(`/users/${userId}/challenge-entries`, {}, signal),
  ranking: (slug: string, scope: 'all' | 'following', signal?: AbortSignal) =>
    getResource<ChallengeRanking>(`/challenges/${slug}/ranking`, { scope }, signal),
  suggest: async (body: { title: string; description?: string | null; group_size: number }) =>
    (await http.post<{ data: Challenge }>('/challenge-suggestions', body)).data,
};

/** Desafios na moderação (só administradores). */
export const challengeAdminApi = {
  list: (status: ChallengeStatus | undefined, page = 1, signal?: AbortSignal) =>
    getPage<Challenge>('/moderation/challenges', { status, page }, signal),
  create: async (body: Partial<Challenge>) =>
    (await http.post<{ data: Challenge }>('/moderation/challenges', body)).data,
  update: async (id: number, body: Partial<Challenge>) =>
    (await http.patch<{ data: Challenge }>(`/moderation/challenges/${id}`, body)).data,
  remove: (id: number) => http.delete(`/moderation/challenges/${id}`),
};

/** Foto de perfil: o site envia o quadrado já recortado (512 px); a API devolve o endereço novo. */
export const legalApi = {
  summary: (signal?: AbortSignal) => getResource<LegalSummary>('/public/legal', undefined, signal),
  accept: (version: string) => http.post('/me/terms', { version }),
};

/** Denúncias e o que a moderação faz com elas (só com `users.manage`). */
export const moderationApi = {
  reportProfile: (userId: number, category: ProfileReportCategory, reason: string) =>
    http.post(`/users/${userId}/reports`, { category, reason: reason || null }),
  open: () =>
    getResource<{ content: number; messages: number; profiles: number }>(
      '/moderation/reports/open',
    ),
  content: (status: 'open' | 'closed', page = 1) =>
    getPage<ContentReportItem>('/moderation/reports', { status, page }),
  messages: (status: 'open' | 'closed', page = 1) =>
    getPage<MessageReportItem>('/moderation/message-reports', { status, page }),
  profiles: (status: 'open' | 'closed', page = 1) =>
    getPage<UserReportItem>('/moderation/user-reports', { status, page }),
  decideContent: (id: number, body: ModerationDecision<'hide'>) =>
    http.patch(`/moderation/reports/${id}`, body),
  decideMessage: (id: number, body: ModerationDecision<'hide'>) =>
    http.patch(`/moderation/message-reports/${id}`, body),
  decideProfile: (id: number, body: ModerationDecision<'remove_photo' | 'clear_bio'>) =>
    http.patch(`/moderation/user-reports/${id}`, body),
  suspend: (userId: number, reason: string) =>
    http.patch(`/moderation/users/${userId}/suspension`, { suspended: true, reason }),
};

/** Papéis da equipe. O papel `user`, de todo mundo, não aparece. */
export type StaffRole = 'admin' | 'editor' | 'moderator';

export interface TeamMember {
  id: number;
  name: string;
  username: string;
  avatar: string | null;
  roles: StaffRole[];
}

/** Só para quem tem `roles.manage`: pela tela, dá e tira o papel de moderador. */
export const teamApi = {
  list: (signal?: AbortSignal) => getResource<TeamMember[]>('/moderation/team', undefined, signal),
  addModerator: async (username: string) =>
    (await http.post<{ data: TeamMember }>('/moderation/team', { username })).data,
  removeModerator: async (userId: number) =>
    (await http.delete<{ data: TeamMember }>(`/moderation/team/${userId}`)).data,
};

export type AccountStatus = 'active' | 'suspended' | 'deletion_requested';
export type AccessEvent =
  | 'registered'
  | 'registered_google'
  | 'login'
  | 'login_google'
  | 'login_failed'
  | 'logout'
  | 'logout_all'
  | 'password_changed'
  | 'password_created'
  | 'password_reset'
  | 'email_changed'
  | 'google_linked'
  | 'google_unlinked'
  | 'sessions_revoked';

export interface AccountSummary {
  id: number;
  name: string;
  username: string | null;
  email: string;
  avatar: string | null;
  status: AccountStatus;
  last_seen_at: string | null;
}

export interface AccountRecord extends AccountSummary {
  pending_email: string | null;
  roles: string[];
  created_at: string | null;
  email_verified_at: string | null;
  terms_accepted_at: string | null;
  last_login_at: string | null;
  password_changed_at: string | null;
  username_changed_at: string | null;
  suspended_at: string | null;
  deletion_requested_at: string | null;
  reports: { received: number; made: number };
  push_devices: { name: string | null; last_used_at: string | null; created_at: string | null }[];
  sessions: {
    kind: 'browser' | 'token';
    name: string | null;
    ip: string | null;
    last_used_at: string | null;
  }[];
}

export interface AccessEntry {
  id: number;
  event: AccessEvent;
  ip: string | null;
  agent: string | null;
  created_at: string;
}

/** Só admin (`accounts.access`): ficha da conta com e-mail, IP e o histórico de acessos. */
export const accountAccessApi = {
  search: (q: string, signal?: AbortSignal) =>
    getResource<AccountSummary[]>('/moderation/accounts', { q }, signal),
  /** Quem usou o site nos últimos `minutes` minutos, e quantos nas últimas 24 horas. */
  online: (signal?: AbortSignal) =>
    http.get<{ data: AccountSummary[]; counts: { now: number; day: number }; minutes: number }>(
      '/moderation/accounts/online',
      undefined,
      signal,
    ),
  show: (userId: number, signal?: AbortSignal) =>
    getResource<AccountRecord>(`/moderation/accounts/${userId}`, undefined, signal),
  logs: (userId: number, cursor?: string | null, signal?: AbortSignal) =>
    http.get<{ data: AccessEntry[]; next_cursor: string | null }>(
      `/moderation/accounts/${userId}/access-logs`,
      cursor ? { cursor } : undefined,
      signal,
    ),
  revoke: (userId: number, reason: string) =>
    http.post(`/moderation/accounts/${userId}/revoke-sessions`, { reason }),
};

export interface ModerationDecision<Action extends string> {
  status: 'resolved' | 'dismissed';
  action?: Action | 'none';
  reason: string;
}

export const accountApi = {
  exportState: (signal?: AbortSignal) =>
    getResource<AccountExportState>('/me/export', undefined, signal),
  requestExport: async () => (await http.post<{ data: AccountExportState }>('/me/export')).data,
  /** Link direto: o navegador baixa com a sessão da conta. */
  exportDownloadUrl: apiUrl('/me/export/download'),
  /** A conta some para os outros e sai de todos os aparelhos; entrar em até 30 dias cancela. */
  requestDeletion: (body: { current_password: string; confirmation: string }) =>
    http.post<{ data: { deletion_requested_at: string; deletes_at: string } }>(
      '/me/deletion',
      body,
    ),
};

export const avatarApi = {
  upload: async (image: Blob) => {
    const body = new FormData();
    body.append('image', image, image.type === 'image/webp' ? 'avatar.webp' : 'avatar.jpg');
    return (await http.post<{ data: { avatar: string } }>('/me/avatar', body)).data.avatar;
  },
  remove: () => http.delete('/me/avatar'),
};

/** Tier list compartilhada por link: publicar a imagem, desativar e abrir a pública. */
export const tierShareApi = {
  mine: (signal?: AbortSignal) => getResource<TierShare[]>('/me/tier-shares', undefined, signal),
  publish: async (category: TierShare['category'], image: Blob) => {
    const body = new FormData();
    body.append('image', image, 'tierlist.png');
    return (await http.post<{ data: TierShare }>(`/me/tier-shares/${category}`, body)).data;
  },
  remove: (category: TierShare['category']) => http.delete(`/me/tier-shares/${category}`),
  show: (token: string, signal?: AbortSignal) =>
    getResource<TierShare>(`/public/tier-shares/${token}`, undefined, signal),
};

/** O que quem eu sigo está vendo na temporada (ou agora, se a temporada estiver vazia). */
export const seasonApi = {
  friends: (signal?: AbortSignal) =>
    getResource<SeasonFriends>('/seasons/current/friends', undefined, signal),
};

/** Conquistas: as de um perfil e o aviso das recém-ganhas. */
export const achievementApi = {
  list: async (userId: number, signal?: AbortSignal) =>
    await http.get<{ data: Achievement[]; meta: { earned: number; total: number } }>(
      `/users/${userId}/achievements`,
      undefined,
      signal,
    ),
  /** Grava as recém-alcançadas e devolve as que eu ainda não vi (só uma vez). */
  check: async () =>
    (
      await http.post<{ data: Pick<Achievement, 'key' | 'name' | 'description' | 'icon'>[] }>(
        '/me/achievements/check',
      )
    ).data,
};

/** Retrospectiva do ano. */
export const recapApi = {
  get: (year: number, signal?: AbortSignal) =>
    getResource<Recap>(`/me/recap/${year}`, undefined, signal),
  /** Anos em que a pessoa começou ou concluiu algum anime, do mais novo ao mais velho. */
  years: (signal?: AbortSignal) => getResource<number[]>('/me/recap/years', undefined, signal),
  /** `start`: a segunda-feira que abre a semana (AAAA-MM-DD). */
  week: (start: string, signal?: AbortSignal) =>
    getResource<WeeklyRecap>(`/me/recap/week/${start}`, undefined, signal),
};

type CollectionBody = Partial<
  Pick<CollectionCard, 'title' | 'description' | 'kind' | 'visibility'>
>;

/** Coleções temáticas: listar, montar, seguir e comentar. */
export const collectionApi = {
  list: (
    query: {
      scope?: 'popular' | 'following' | 'mine';
      kind?: 'anime' | 'character';
      q?: string;
      contains?: number;
      page?: number;
    },
    signal?: AbortSignal,
  ) => getPage<CollectionCard>('/collections', query, signal),
  /** `favorites` é o resumo dos Favoritos da pessoa, quando visível para quem lê. */
  ofUser: async (userId: number, signal?: AbortSignal) => {
    const body = await http.get<
      Parameters<typeof toPage<CollectionCard>>[0] & { favorites?: FavoritesSummary | null }
    >(`/users/${userId}/collections`, {}, signal);
    return { ...toPage(body), favorites: body.favorites ?? null };
  },
  show: (id: number, signal?: AbortSignal) =>
    getResource<CollectionDetail>(`/collections/${id}`, undefined, signal),
  create: async (body: CollectionBody) =>
    (await http.post<{ data: CollectionCard }>('/collections', body)).data,
  update: async (id: number, body: CollectionBody) =>
    (await http.patch<{ data: CollectionCard }>(`/collections/${id}`, body)).data,
  remove: (id: number) => http.delete(`/collections/${id}`),
  addItem: async (
    id: number,
    body: { franchise_id?: number; character_id?: number; note?: string | null },
  ) => (await http.post<{ data: CollectionItem }>(`/collections/${id}/items`, body)).data,
  updateItem: async (id: number, itemId: number, note: string | null) =>
    (await http.patch<{ data: CollectionItem }>(`/collections/${id}/items/${itemId}`, { note }))
      .data,
  removeItem: (id: number, itemId: number) => http.delete(`/collections/${id}/items/${itemId}`),
  reorder: (id: number, itemIds: number[]) =>
    http.put(`/collections/${id}/items/order`, { item_ids: itemIds }),
  follow: async (id: number, on: boolean) =>
    (
      await (on
        ? http.post<{ data: { followers_count: number } }>(`/collections/${id}/follow`)
        : http.delete<{ data: { followers_count: number } }>(`/collections/${id}/follow`))
    ).data,
  comments: (id: number, page = 1, signal?: AbortSignal) =>
    getPage<CollectionComment>(`/collections/${id}/comments`, { page }, signal),
  comment: async (id: number, body: string) =>
    (await http.post<{ data: CollectionComment }>(`/collections/${id}/comments`, { body })).data,
  deleteComment: (commentId: number) => http.delete(`/collection-comments/${commentId}`),
};
