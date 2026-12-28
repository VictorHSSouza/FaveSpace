/** Contratos da API (apps/api/app/Http/Resources). */

export interface Page<T> {
  data: T[];
  meta: { current_page: number; last_page: number; total: number; per_page: number };
}

export type Visibility = 'public' | 'followers' | 'friends' | 'close_friends' | 'private';

export interface User {
  id: number;
  name: string;
  username?: string | null;
  /** Termos novos (ou nunca aceitos): pede o aceite antes de continuar. */
  terms_required?: boolean;
  /** Conta criada pelo Google ainda sem senha própria: cria uma em Conta. */
  has_password?: boolean;
  /** Conta Google ligada: entra com ela também. */
  google_linked?: boolean;
  /** Versão dos termos que a conta aceitou. */
  terms_version?: string | null;
  avatar?: string | null;
  email: string;
  email_verified_at: string | null;
  /** Endereço novo esperando o link de confirmação; até lá, `email` continua valendo. */
  pending_email?: string | null;
  /** Mostrar resenhas marcadas como spoiler sem o aviso. */
  show_spoilers?: boolean;
  /** Animes cujas resenhas ficam atrás de um aviso. */
  hidden_review_franchise_ids?: number[];
  /** O que a pessoa pode administrar (vazio nas contas comuns). */
  permissions?: string[];
  /** Chave pública do tempo real; nula quando ele está desligado. */
  realtime_key?: string | null;
  /** Quando terminou (ou pulou) o primeiro acesso; vazio numa conta nova. */
  onboarded_at?: string | null;
  visibility?: 'public' | 'private';
  /** Quem vê os itens novos; vazio enquanto a pessoa nunca escolheu (e aí ficam só para ela). */
  default_visibility?: Visibility | null;
}

export interface UsernameState {
  username: string | null;
  /** Quando dá para trocar de novo; nulo se já dá. */
  next_change_at: string | null;
}

export interface Named {
  id: number;
  name: string;
}

export interface Studio extends Named {
  is_main?: boolean;
}

/** Descrição publicada de um anime, franquia ou personagem, no idioma pedido (pt-BR, senão inglês). */
export interface CatalogDescription {
  text: string;
  language: string;
  /** provider: original do catálogo; favespace: revisada pela moderação; community: sugerida; machine: tradução automática. */
  origin: 'provider' | 'favespace' | 'community' | 'machine';
  provider?: string | null;
  source_credit?: string | null;
  has_spoilers?: boolean;
  author?: { id: number; name: string; username?: string | null } | null;
}

export interface Anime {
  id: number;
  franchise_id: number;
  title: string;
  title_english?: string | null;
  title_japanese?: string | null;
  type?: string | null;
  episodes?: number | null;
  status?: string | null;
  score?: number | null;
  description?: CatalogDescription | null;
  /** Idiomas com descrição publicada. */
  description_languages?: string[];
  season?: string | null;
  season_year?: number | null;
  start_date?: string | null;
  /** Quanto da estreia o catálogo conhece: dia, mês ou só o ano (nulo nos animes mais antigos). */
  start_date_precision?: 'day' | 'month' | 'year' | null;
  image?: string | null;
  genres?: Named[];
  studios?: Studio[];
  /** Série fora da linha principal da franquia (spin-off ou curta). Só nas temporadas de uma franquia. */
  spin_off?: boolean;
}

export interface Franchise {
  id: number;
  title: string;
  title_english?: string | null;
  title_japanese?: string | null;
  description?: CatalogDescription | null;
  /** Idiomas com descrição publicada. */
  description_languages?: string[];
  image?: string | null;
  seasons_count?: number | null;
  episodes_total?: number | null;
  score_average?: number | null;
  year_start?: number | null;
  year_end?: number | null;
  genres?: Named[];
  studios?: Studio[];
  seasons?: Anime[];
  favorites_count?: number;
  viewer_favorited?: boolean;
  /** Só no detalhe: a entrada de quem vê na própria biblioteca, ou null. */
  viewer_list_id?: number | null;
  /** Só no detalhe: franquias ligadas a esta, como Boruto para Naruto. */
  related_franchises?: RelatedFranchise[];
}

/** Tipo da ligação visto da franquia aberta: a outra é a anterior, a continuação ou só relacionada. */
export type FranchiseRelation = 'prequel' | 'sequel' | 'related';

export interface RelatedFranchise {
  id: number;
  title: string;
  title_english?: string | null;
  image?: string | null;
  type?: string | null;
  year?: number | null;
  is_adult?: boolean;
  relation: FranchiseRelation;
}

export interface Tier {
  id: number;
  name: string;
  minimum_score: number;
  rank: number;
  /** Cor escolhida (`TIER_PALETTE` ou `#rrggbb`); nula usa a cor da posição na escala. */
  color?: string | null;
  /** A pessoa arrastou itens neste tier: ele segue a ordem dela, não a nota. */
  custom_order?: boolean;
}

/** Tier de outra pessoa, para copiar a escala (sem id). */
export type TierScaleRow = Omit<Tier, 'id'>;

export interface TierSetting {
  id: number;
  revision: number;
  tiers: Tier[];
}

/** Escalas de tier de cada pessoa: franquias, temporadas e personagens. */
export type TierCategory = 'franchise' | 'anime' | 'character';

export interface TierScaleInput {
  expected_revision: number;
  /** Devolve ao tier da nota os itens fixados num tier removido. */
  release_pinned?: boolean;
  tiers: { id?: number; name: string; minimum_score: number; color: string | null }[];
}

/** Modelo de tier list salvo pela pessoa: só os tiers, na ordem da escala. */
export interface TierTemplateInput {
  name: string;
  tiers: { name: string; minimum_score: number; color: string | null }[];
}

export interface SavedTierTemplate extends TierTemplateInput {
  id: number;
}

export interface TierPlacement {
  expected_revision: number;
  /** Item do mesmo tier que fica logo depois; `null` põe no fim. */
  before_id: number | null;
  tier_id?: number;
  tier_mode?: 'automatic';
}

export interface ListStatus {
  id: number;
  status: string;
}

export interface Review {
  id: number;
  review: string;
  visibility: Visibility;
  version_number: number;
  is_current: boolean;
  /** O autor marcou o texto como spoiler: quem lê vê um aviso antes. */
  contains_spoilers?: boolean;
  likes_count?: number;
  comments_count?: number;
  viewer_liked?: boolean;
  viewer_favorited?: boolean;
  created_at: string;
}

/** Números e capas da coleção automática "Favoritos". */
export interface FavoritesSummary {
  animes_count: number;
  characters_count: number;
  reviews_count: number;
  covers: { title: string; image: string | null }[];
  /** Quem vê os favoritos; só vem para o dono (ausente numa API anterior a esta escolha). */
  visibility?: Visibility;
  allowed_visibilities?: Visibility[];
}

/** Os favoritos de outra pessoa. As resenhas salvas nunca vêm: `reviews_count` é 0. */
export type UserFavorites = FavoritesSummary & {
  owner: Pick<Profile, 'id' | 'name' | 'username' | 'avatar'>;
};

/** Anime ou personagem marcado com o coração. */
export interface CatalogFavorite {
  id: number;
  type: 'anime' | 'franchise' | 'list' | 'character';
  target: {
    id: number;
    title: string;
    title_english: string | null;
    image: string | null;
    /** A nota que eu dei, se dei. */
    viewer_score: number | null;
    /** Só em personagem. */
    origin_title?: string | null;
    origin_title_english?: string | null;
  };
}

/** Resenha salva, com o suficiente para lê-la na lista e abrir a página dela. */
export interface SavedReview {
  id: number;
  type: 'franchise_review' | 'anime_review' | 'character_review';
  target: {
    id: number;
    text: string;
    contains_spoilers: boolean;
    is_current: boolean;
    created_at: string;
    likes_count: number;
    comments_count: number;
    user: { id: number; name: string; username: string | null; avatar: string | null };
    franchise_id: number | null;
    subject: { id: number; title: string; title_english: string | null; image: string | null };
    /** Nota de hoje; versões antigas vêm sem ela. */
    score: number | null;
  };
}

/** Tipo de resenha nas rotas `/reviews/{kind}/{id}`. */
export type ReviewKind = 'franchise' | 'anime' | 'character';

/** Curtidas, comentários e o que eu já fiz numa resenha. */
export interface ReviewSocial {
  likes: number;
  comments: number;
  liked: boolean;
  saved: boolean;
}

export interface ReviewComment {
  id: number;
  parent_id: number | null;
  body: string;
  contains_spoilers: boolean;
  user: PersonSummary;
  /** Pessoas marcadas com `<@id>` no texto que quem lê pode ver. */
  mentions?: PersonSummary[];
  created_at: string;
  updated_at: string;
}

export interface SeasonEntry {
  id: number;
  anime_id: number;
  anime: Anime;
  status_id: number | null;
  status?: ListStatus | null;
  progress: number | null;
  score: number | null;
  tier_mode?: 'automatic' | 'manual';
  tier?: Tier | null;
  /** Resenha atual visível para quem lê (a API manda só ela em `reviews`). */
  reviews?: Review[];
  /** Dia em que concluiu esta temporada (AAAA-MM-DD). */
  completed_at?: string | null;
  /** Instante da conclusão (UTC), só para o dono; nulo quando só o dia é conhecido. */
  completed_time?: string | null;
}

/** Entrada da biblioteca (FranchiseList). */
export interface LibraryEntry {
  id: number;
  user_id: number;
  franchise_id: number;
  franchise: Pick<Franchise, 'id' | 'title' | 'title_english' | 'image'>;
  status_id: number | null;
  status?: ListStatus | null;
  progress: number | null;
  score: number | null;
  favorite: boolean;
  visibility: Visibility;
  needs_review?: boolean;
  tier_id?: number | null;
  tier_mode?: 'automatic' | 'manual';
  tier?: Tier | null;
  reviews?: Review[];
  seasons?: SeasonEntry[];
  favorites_count?: number;
  viewer_favorited?: boolean;
  /** Quando começou e terminou de assistir (AAAA-MM-DD). */
  started_at?: string | null;
  completed_at?: string | null;
  /** Instante da conclusão (UTC), só para o dono; nulo quando só o dia é conhecido. */
  completed_time?: string | null;
  created_at: string;
  updated_at: string;
}

export interface Character {
  id: number;
  name: string;
  name_kanji?: string | null;
  description?: CatalogDescription | null;
  /** Idiomas com descrição publicada. */
  description_languages?: string[];
  image?: string | null;
  /** Favoritos na fonte do catálogo (AniList); os daqui são `favorites_count`. */
  favourites?: number | null;
  favorites_count?: number;
  viewer_favorited?: boolean;
  role?: string | null;
  gender?: string | null;
  age?: string | null;
  blood_type?: string | null;
  birth_date?: string | null;
  /** Obra de origem (onde é protagonista, senão a mais antiga). */
  origin_franchise_id?: number | null;
  origin_title?: string | null;
  origin_title_english?: string | null;
  /** Apelidos como o site os mostra ("Deku (デク)" vira "Deku"); só na página do personagem. */
  nicknames?: string[];
  /** Nas buscas com texto: o apelido que trouxe o personagem quando o nome não tem o texto. */
  matched_nickname?: string | null;
}

/** Apelido na administração: `origin` diz se veio da importação ou da equipe. */
export interface CharacterNickname {
  id: number;
  nickname: string;
  label: string;
  origin: 'provider' | 'staff';
  hidden: boolean;
}

export type CharacterOrigin = Pick<
  Character,
  'origin_franchise_id' | 'origin_title' | 'origin_title_english'
>;

export interface CharacterEntry {
  id: number;
  user_id?: number;
  character_id: number;
  character: Character;
  score: number | null;
  tier_mode?: 'automatic' | 'manual';
  tier?: Tier | null;
  visibility: Visibility;
  reviews?: Review[];
}

export interface Quote {
  id: number;
  character_id?: number;
  text: string;
  language: string;
  is_spoiler: boolean;
  character: {
    id: number;
    name: string;
    name_kanji?: string | null;
    image?: string | null;
  } & CharacterOrigin;
  created_at?: string;
  /** Citações sugeridas pela comunidade passam pela moderação. */
  status?: 'pending' | 'approved' | 'rejected';
  submitter?: PersonSummary | null;
  likes_count?: number;
  viewer_liked?: boolean;
}

/** Perfil público (UserProfileResource). Campos de conteúdo somem quando o perfil é fechado. */
export interface Profile {
  id: number;
  name: string;
  username?: string | null;
  bio?: string | null;
  avatar?: string | null;
  followers_count?: number;
  following_count?: number;
  visibility: string;
  can_view_content: boolean;
  viewer_follows: boolean;
  viewer_follow_requested: boolean;
  /** Sininho ligado: avisa resenhas e animes concluídos desta pessoa. */
  viewer_notify_activity?: boolean;
  follows_viewer: boolean;
  /** Só no perfil (`/profile/{id}`): eu bloqueei esta pessoa. */
  viewer_blocked?: boolean;
}

/** Pessoa resumida (pedidos para seguir trazem só isto). */
export type PersonSummary = Pick<Profile, 'id' | 'name' | 'username' | 'avatar'>;

/** Um anime que as duas pessoas avaliaram. */
export interface SharedScore {
  franchise: Pick<Franchise, 'id' | 'title' | 'title_english'> & { image: string | null };
  my_score: number;
  their_score: number;
  difference: number;
}

/** Compatibilidade de gosto (`/users/{id}/compatibility`); `percent` nulo = poucos em comum. */
export interface Compatibility {
  percent: number | null;
  common_count: number;
  agreements: SharedScore[];
  disagreement: SharedScore | null;
}

/** Estatísticas de todos os tempos da biblioteca (`/anime/users/{id}/stats`), só com o que o leitor vê. */
export interface LibraryStats {
  total: number;
  scored_count: number;
  average_score: number | null;
  perfect_count: number;
  /** Dez faixas, da nota 1 à 10 (8,5 conta como 8). */
  score_histogram: { score: number; count: number }[];
  /** `id`/`name` nulos = entradas sem status. */
  statuses: { id: number | null; name: string | null; count: number }[];
  /** Até 12 gêneros, dos mais frequentes para os menos. */
  genres: { id: number; name: string; count: number; average_score: number | null }[];
  top_genre: string | null;
}

/** Sugestão de quem seguir (`/me/suggestions`) e o porquê. */
/** Gosto de outra pessoa em relação ao meu (sugestões e busca de pessoas). */
export interface PersonTaste {
  /** Porcentagem só a partir de 3 animes em comum. */
  compatibility: { percent: number | null; common_count: number };
  /** Até 3 das entradas mais bem avaliadas que eu posso ver. */
  favorites: { id: number; title: string; title_english: string | null; image: string | null }[];
}

export interface Suggestion extends Profile, PersonTaste {
  reason: {
    type: 'follows_you' | 'mutuals' | 'popular';
    mutual_count: number;
    mutuals: { id: number; name: string }[];
  };
}

/** Resultado da busca de pessoas: o perfil com o gosto em relação ao meu. */
export type PersonResult = Profile & PersonTaste;

/** Motivo de uma recomendação do Explorar. */
export type DiscoverReason =
  | { type: 'genre'; genre: string | null }
  | { type: 'followed' | 'trending'; count: number }
  | { type: 'popular' | 'season' | 'similar' };

/** Seção do Explorar (`/me/discover`). */
export interface DiscoverSection {
  key: 'for_you' | 'because' | 'season' | 'trending';
  /** Em "Porque você gostou de…": o anime de origem. */
  source?: { id: number; title: string; title_english: string | null };
  items: { franchise: Franchise; reason: DiscoverReason }[];
}

/** Configurações de privacidade (`/me/privacy`). */
export interface PrivacySettings {
  visibility: 'public' | 'private';
  default_visibility: Visibility;
  allowed_visibilities: Visibility[];
  show_spoilers: boolean;
  message_privacy: MessagePrivacy;
}

/** O que avisar no aparelho (`/me/push`). `hide_names` tira os nomes da tela bloqueada. */
export interface PushPreferences {
  messages: boolean;
  message_requests: boolean;
  comments: boolean;
  follows: boolean;
  activity: boolean;
  premieres: boolean;
  /** Ausentes numa API anterior a estes avisos. */
  collections?: boolean;
  achievements?: boolean;
  challenges?: boolean;
  quotes?: boolean;
  weekly_summary?: boolean;
  reactions: boolean;
  hide_names: boolean;
}

export interface PushDevice {
  id: number;
  name: string | null;
  /** SHA-256 do endereço do aparelho. */
  fingerprint: string;
  last_used_at: string | null;
  created_at: string;
}

export interface PushSettings {
  /** `false` quando o servidor não tem as chaves de notificação. */
  enabled: boolean;
  public_key: string | null;
  preferences: PushPreferences;
  devices: PushDevice[];
}

/** Alguém nos meus amigos próximos (`/me/close-friends`). */
export interface CloseFriend {
  id: number;
  member: PersonSummary;
  created_at: string;
}

/** Pedido para seguir um perfil privado (`/me/follow-requests`). */
export interface FollowRequest {
  id: number;
  requester: PersonSummary;
  target: PersonSummary;
  created_at: string;
}

/** Notificação (`/notifications`): quem fez, o quê e para onde levar. */
export type NotificationKind =
  | 'review_like'
  | 'review_share'
  | 'review_comment'
  | 'review_mention'
  | 'list_favorite'
  | 'follow_requested'
  | 'follow_accepted'
  | 'close_friend_invitation'
  | 'season_premiere'
  | 'new_follower'
  | 'followed_activity'
  | 'collection_item'
  | 'achievement'
  | 'challenge_opened'
  | 'challenge_ending'
  | 'challenge_results'
  | 'challenge_suggestion'
  | 'quote_suggestion'
  | 'weekly_summary';

export interface AppNotification {
  id: string;
  kind: NotificationKind | null;
  action: string | null;
  read_at: string | null;
  created_at: string;
  actor: PersonSummary | null;
  target: {
    type: 'entry' | 'character' | 'profile';
    id: number;
    owner_id: number | null;
    /** Anime da entrada. */
    franchise_id?: number;
  } | null;
  excerpt: string | null;
  /** Resenha do aviso, para abrir a tela dela (comentários e marcações). */
  review?: { kind: ReviewKind; id: number } | null;
  follow_request_id: number | null;
  /** Seguidor novo (`new_follower`): se eu já sigo, ou já pedi para seguir, essa pessoa. */
  follow_state?: Pick<Profile, 'visibility' | 'viewer_follows' | 'viewer_follow_requested'> | null;
  /** Novidade de quem tem o sininho ligado (`followed_activity`); `more` soma as seguintes. */
  activity?: {
    kind: 'reviewed' | 'completed' | null;
    title: string | null;
    title_english?: string | null;
    more: number;
  } | null;
  /** Item novo numa coleção seguida (`collection_item`); `title` vazio se ele já saiu dela. */
  collection?: {
    id: number;
    name: string;
    title: string | null;
    title_english?: string | null;
    more: number;
  } | null;
  /** Conquistas desbloqueadas juntas (`achievement`, sem autor): a primeira e quantas são. */
  achievement?: { name: string; icon: string; count: number } | null;
  /**
   * Aviso de desafio (`challenge_*`, sem autor). `more`: quantos outros abriram junto; no
   * resultado, `winner` é o 1º lugar e `rank`, onde ficou o 1º da pessoa.
   */
  challenge?: {
    slug: string;
    title: string;
    more: number;
    winner: string[];
    rank: number | null;
    /** Sugestão recusada: o motivo escrito pela moderação, se houver. */
    reason?: string | null;
  } | null;
  /** Citação sugerida aprovada ou recusada (`quote_suggestion`, sem autor): de qual personagem. */
  quote?: { id: number; character_id: number; character_name: string } | null;
  /** Resumo da semana (`weekly_summary`, sem autor): os números de quando foi enviado. */
  weekly?: {
    week_start: string;
    completed_count: number;
    episodes: number;
    reviews_count: number;
    new_followers: number;
    achievements: number;
  } | null;
  /** Aviso de estreia (`season_premiere`, sem autor): a temporada e a data prevista. */
  anime?: {
    id: number;
    title: string;
    title_english?: string | null;
    type?: string | null;
    image?: string | null;
    start_date?: string | null;
  } | null;
}

interface FeedBase {
  id: number;
  user: { id: number; name: string; username?: string | null; avatar?: string | null };
  score: number | null;
  review: string | null;
  review_id: number | null;
  review_contains_spoilers?: boolean;
  version_number: number | null;
  review_likes_count?: number;
  review_comments_count?: number;
  review_viewer_liked?: boolean;
  review_viewer_saved?: boolean;
  updated_at: string;
}

/** Item do feed: atualização de anime ou resenha de personagem de quem você segue. */
export type FeedItem =
  | (FeedBase & {
      type: 'franchise_list_update';
      franchise: { id: number; title: string; image?: string | null };
      status?: ListStatus | null;
    })
  | (FeedBase & { type: 'character_review_update'; character: Character })
  | (FeedBase & {
      /** Resenha nova de uma temporada, filme ou especial; `id` é o da temporada. */
      type: 'season_review_update';
      franchise_list_id: number;
      franchise: { id: number; title: string; image?: string | null };
      anime: Pick<Anime, 'id' | 'title' | 'title_english' | 'type' | 'season_year' | 'image'>;
      status?: ListStatus | null;
    })
  | {
      type: 'challenge_entry';
      id: number;
      user: { id: number; name: string; username?: string | null; avatar?: string | null };
      challenge: Pick<Challenge, 'slug' | 'title' | 'group_size'>;
      picks: Pick<ChallengePick, 'position' | 'characters'>[];
      caption: string | null;
      updated_at: string;
    };

export type LibrarySort =
  | 'title'
  | 'status'
  | 'score'
  | 'started_at'
  | 'completed_at'
  | 'created_at'
  | 'updated_at'
  | 'tier';

export interface LibraryQuery {
  q?: string;
  status_id?: number | 'none';
  score_min?: number;
  score_max?: number;
  sort?: LibrarySort;
  order?: 'asc' | 'desc';
  /**
   * `tier`: só o que a tier list desenha, 100 por página. `card`: o que o card da entrada mostra
   * (resenha atual sem curtidas, temporadas sem detalhes nem histórico).
   */
  view?: 'tier' | 'card';
}

/** Uma posição do Top num desafio: 1 personagem, um casal, um trio… */
export interface ChallengePick {
  position: number;
  group_key: string;
  characters: Character[];
}

export interface ChallengeEntry {
  id: number;
  caption: string | null;
  visibility: Visibility;
  updated_at: string;
  picks: ChallengePick[];
  /** Na lista de Tops de um perfil. */
  challenge?: Pick<Challenge, 'id' | 'slug' | 'title' | 'group_size' | 'max_picks' | 'is_open'>;
}

export type ChallengeStatus = 'suggested' | 'active' | 'closed' | 'rejected';

/** Desafio ("Melhor casal"): `group_size` personagens por escolha, até `max_picks` escolhas. */
export interface Challenge {
  id: number;
  slug: string;
  title: string;
  description: string | null;
  group_size: number;
  max_picks: number;
  scope: { franchise_ids?: number[] } | null;
  status: ChallengeStatus;
  featured: boolean;
  is_open: boolean;
  starts_at: string | null;
  ends_at: string | null;
  entries_count?: number;
  viewer_participated?: boolean;
  suggested_by?: PersonSummary | null;
  viewer_entry?: ChallengeEntry | null;
  /** Motivo da recusa, escrito pela moderação (só para quem modera). */
  rejection_reason?: string | null;
  /** Na lista: votos de quem eu sigo (que eu posso ver). */
  following_votes?: number;
  /** Na lista: os três primeiros; nulo enquanto eu não posso ver o ranking (aberto e sem meu voto). */
  leaders?: ChallengeLeader[] | null;
  created_at: string;
}

export interface ChallengeLeader {
  group_key: string;
  characters: Character[];
  /** % dos participantes que colocaram esse grupo no Top. */
  share: number;
  /** Onde eu coloquei esse grupo (ou nulo). */
  viewer_position: number | null;
}

export interface ChallengeRankingRow {
  rank: number;
  group_key: string;
  characters: Character[];
  points: number;
  votes: number;
  first_places: number;
  /** % dos participantes que colocaram esse grupo no Top. */
  share: number;
  /** Onde eu coloquei esse grupo (ou nulo). */
  viewer_position: number | null;
}

export interface ChallengeRanking {
  participants: number;
  rows: ChallengeRankingRow[];
}

/** Itens do feed que são notas e resenhas (e não votos em desafios). */
export type ReviewFeedItem = Exclude<FeedItem, { type: 'challenge_entry' }>;

/** O que aconteceu e fez o item subir no feed. */
export type FeedKind = 'scored' | 'completed' | 'reviewed' | 'challenge';
/** Por que o cartão aparece em "Para você" (`null` em "Seguindo"). */
export type FeedReason = 'following' | 'taste' | 'trending' | 'community';

export interface FeedCardItem {
  kinds: FeedKind[];
  /** Nota que subiu, se houve uma. */
  score: number | null;
  occurred_at: string;
  entry: FeedItem;
}

/** Cartão do feed novo (`/feed?tab=`): um item, ou um grupo de atualizações próximas da mesma pessoa. */
export interface FeedCard {
  key: string;
  type: 'single' | 'group';
  user: { id: number; name: string; username?: string | null; avatar?: string | null };
  occurred_at: string;
  reason: FeedReason | null;
  kinds: FeedKind[];
  items_total: number;
  items: FeedCardItem[];
}

export type FeedTab = 'for_you' | 'following';

export interface FeedCardPage {
  data: FeedCard[];
  meta: { next_cursor: string | null };
}
export type ChallengeFeedItem = Extract<FeedItem, { type: 'challenge_entry' }>;

/** Tier list publicada por link (`/me/tier-shares`). */
export interface TierShare {
  category: 'franchise' | 'character';
  token: string;
  /** Link para as redes (com prévia); leva à página pública. */
  share_url: string;
  app_url: string;
  image_url: string;
  views: number;
  updated_at: string;
  owner?: PersonSummary;
}

/** Um anime da temporada entre quem eu sigo. */
export interface SeasonFriendsItem {
  anime: Pick<Anime, 'id' | 'title' | 'title_english' | 'season' | 'season_year'> & {
    franchise_id: number | null;
    image: string | null;
  };
  people_count: number;
  average_score: number | null;
  people: PersonSummary[];
}

/** `season`: a temporada pedida; `watching`: ela estava vazia e vale o "assistindo agora". */
export interface SeasonFriends {
  mode: 'season' | 'watching';
  season: string;
  year: number;
  items: SeasonFriendsItem[];
}

/** Conquista do perfil; `progress` só vem para quem pode ver o conteúdo do perfil. */
export interface Achievement {
  key: string;
  name: string;
  description: string;
  icon: string;
  /** first_steps: a trilha "Primeiros passos"; goals: as metas maiores. */
  group: 'first_steps' | 'goals';
  target: number;
  progress?: number;
  earned_at: string | null;
}

/** Coleção temática ("Animes para chorar"): cartão das listas e cabeçalho da página. */
export interface CollectionCard {
  id: number;
  title: string;
  description: string | null;
  kind: 'anime' | 'character';
  visibility: Visibility;
  items_count: number;
  followers_count: number;
  comments_count: number;
  viewer_follows: boolean;
  is_mine: boolean;
  owner: PersonSummary;
  /** Capas dos 4 primeiros itens (só nas listas). */
  covers?: { title: string; image: string | null }[];
  /** Em "minhas coleções" com `contains`: se o item já está nela. */
  contains_item?: boolean | null;
  created_at: string;
  updated_at: string;
}

export interface CollectionItem {
  id: number;
  position: number;
  note: string | null;
  franchise: (Pick<Franchise, 'id' | 'title' | 'title_english'> & { image: string | null }) | null;
  character: Character | null;
}

export interface CollectionDetail extends CollectionCard {
  items: CollectionItem[];
}

export interface CollectionComment {
  id: number;
  body: string;
  user: PersonSummary;
  created_at: string;
}

/** Retrospectiva do ano (só de quem está logado). */
/** Resumo de uma semana, de segunda a domingo (`/me/recap/week/{data}`). */
export interface WeeklyRecap {
  week_start: string;
  week_end: string;
  completed_count: number;
  episodes: number;
  /** Estimativa: 24 minutos por episódio. */
  hours: number;
  reviews_count: number;
  new_followers: number;
  achievements: { key: string; name: string; icon: string }[];
  /** Até 6 animes concluídos na semana, do mais recente. */
  completed: {
    id: number;
    franchise_id: number;
    title: string;
    title_english: string | null;
    image: string | null;
    score: number | null;
  }[];
}

export interface Recap {
  year: number;
  completed_count: number;
  started_count: number;
  episodes: number;
  /** Estimativa: 24 minutos por episódio. */
  hours: number;
  /** Concluídos por mês, de janeiro a dezembro. */
  months: number[];
  top_genres: { name: string; count: number }[];
  top_animes: {
    id: number;
    franchise_id: number;
    title: string;
    title_english: string | null;
    image: string | null;
    score: number;
  }[];
  top_character: {
    id: number;
    name: string;
    image: string | null;
    origin_title: string | null;
    origin_title_english: string | null;
    score: number;
  } | null;
  reviews_count: number;
  challenges: {
    challenge: { slug: string; title: string };
    characters: { id: number; name: string; image: string | null }[];
  }[];
  /** Comparação com quem você segue; `null` se você não segue ninguém. */
  following: { count: number; percent_above: number; average: number } | null;
}

/** Resultado de um item na importação de descrições (prévia ou confirmação). */
export type DescriptionImportStatus = 'new' | 'replace' | 'unchanged' | 'not_found' | 'invalid';

export interface DescriptionImportItem {
  index: number;
  status: DescriptionImportStatus;
  type: 'anime' | 'character' | null;
  anilist_id: number | null;
  mal_id: number | null;
  language: string | null;
  target: { id: number; name: string } | null;
  current: {
    text: string;
    origin: CatalogDescription['origin'];
    source_credit?: string | null;
    has_spoilers?: boolean;
  } | null;
  text: string | null;
  source_credit: string | null;
  has_spoilers: boolean;
  error: string | null;
}

export type QuoteImportStatus = 'new' | 'duplicate' | 'not_found' | 'invalid';

export interface QuoteImportItem {
  index: number;
  status: QuoteImportStatus;
  character_anilist_id: number | null;
  character_mal_id: number | null;
  character: { id: number; name: string } | null;
  text: string | null;
  language: string;
  is_spoiler: boolean;
  error: string | null;
}

export interface QuoteImportResult {
  dry_run: boolean;
  summary: Record<QuoteImportStatus, number>;
  items: QuoteImportItem[];
}

/** Ids do catálogo de origem, para apontar o item na importação de sinopses. */
export interface CatalogIds {
  source?: string;
  external_id?: number | null;
  mal_id?: number | null;
}

export interface DescriptionImportResult {
  dry_run: boolean;
  summary: Record<DescriptionImportStatus, number>;
  items: DescriptionImportItem[];
}

/** Uma resenha na tela própria. `entry` só vem na versão atual. */
export interface ReviewDetail {
  id: number;
  kind: ReviewKind;
  review: string;
  contains_spoilers?: boolean;
  /** Vazio nas resenhas de personagem. */
  franchise_id?: number | null;
  visibility: string;
  is_current: boolean;
  version_number: number;
  user: { id: number; name: string; username?: string | null; avatar?: string | null };
  comments_count: number;
  likes_count: number;
  viewer_liked: boolean;
  viewer_favorited: boolean;
  created_at: string;
  entry: ReviewFeedItem | null;
}

/** Quem pode começar uma conversa comigo. */
export type MessagePrivacy = 'everyone' | 'following' | 'nobody';

export type ReviewKindKey = ReviewKind;

/** Item enviado numa mensagem, como a pessoa que lê consegue vê-lo. */
export type MessageAttachment =
  | { type: MessageAttachmentType; available: false }
  | {
      type: 'franchise';
      available: true;
      id: number;
      title: string;
      title_english: string | null;
      image: string | null;
    }
  | { type: 'character'; available: true; id: number; name: string; image: string | null }
  | {
      type: 'review';
      available: true;
      kind: ReviewKindKey;
      id: number;
      author: Pick<Profile, 'id' | 'name' | 'avatar'> | null;
      title: string | null;
      image: string | null;
      /** Vazio nas resenhas de personagem. */
      franchise_id?: number | null;
      excerpt: string | null;
      contains_spoilers: boolean;
    }
  | {
      type: 'tiers';
      available: true;
      kind: ReviewKindKey;
      owner: Pick<Profile, 'id' | 'name' | 'avatar'>;
    }
  | {
      type: 'favorites';
      available: true;
      owner: Pick<Profile, 'id' | 'name' | 'avatar'>;
    };

export type MessageAttachmentType = 'franchise' | 'character' | 'review' | 'tiers' | 'favorites';

/** O que vai numa mensagem: `id` é o dono para tier list e favoritos e a resenha para resenha. */
export interface AttachmentInput {
  type: MessageAttachmentType;
  id: number;
  kind?: ReviewKindKey;
}

export interface ChatMessage {
  id: number;
  conversation_id: number;
  /** Vazio quando a conta de quem enviou foi apagada. */
  sender_id: number | null;
  body: string | null;
  status: 'sent' | 'deleted' | 'hidden';
  attachment: MessageAttachment | null;
  created_at: string;
}

/** A outra pessoa da conversa; conta excluída vem sem id, nome real, foto ou perfil. */
export type ConversationPeer =
  | (PersonSummary & { deleted?: false })
  | { id: null; name: string; username: null; avatar: null; deleted: true };

/** Dados das páginas de Termos de uso e Política de privacidade. */
export interface LegalSummary {
  version: string;
  updated_at: string;
  minimum_age: number;
  responsible: string;
  contact_email: string | null;
}

export type ProfileReportCategory = 'photo' | 'name' | 'bio' | 'spam' | 'other';
export type ReportStatus = 'open' | 'resolved' | 'dismissed';

interface ReportBase {
  id: number;
  status: ReportStatus;
  created_at: string;
  resolved_at: string | null;
}

/** Denúncia de resenha ou comentário. */
export interface ContentReportItem extends ReportBase {
  reason: string;
  target_type: 'franchise_review' | 'anime_review' | 'character_review' | 'review_comment';
  target_id: number;
  target: {
    id: number;
    review?: string | null;
    body?: string | null;
    hidden_at: string | null;
  } | null;
  user: Pick<User, 'id' | 'name' | 'username'> | null;
}

/** Denúncia de mensagem: a moderação vê só a cópia guardada. */
export interface MessageReportItem extends ReportBase {
  reason: string;
  message_id: number | null;
  context: {
    id: number;
    sender_id: number | null;
    sender_name: string | null;
    body: string | null;
    reported: boolean;
  }[];
  user: Pick<User, 'id' | 'name'> | null;
}

/** Denúncia de perfil, com a cópia de como ele estava. */
export interface UserReportItem extends ReportBase {
  category: ProfileReportCategory;
  reason: string | null;
  snapshot: { name: string; username: string | null; bio: string | null; avatar: string | null };
  user: Pick<User, 'id' | 'name' | 'username'> | null;
  reported_user:
    | (Pick<User, 'id' | 'name' | 'username' | 'avatar'> & {
        bio: string | null;
        suspended_at: string | null;
      })
    | null;
}

/** "Baixar meus dados": o pedido mais recente. */
export interface AccountExportState {
  status: 'pending' | 'ready' | 'failed' | 'expired' | null;
  requested_at: string | null;
  expires_at: string | null;
  size: number | null;
  can_request: boolean;
  next_request_at: string | null;
}

export interface Conversation {
  id: number;
  other: ConversationPeer | null;
  state: 'active' | 'request' | 'declined';
  /** Eu bloqueei a outra pessoa: leio, mas não escrevo. */
  blocked: boolean;
  can_send: boolean;
  send_blocker: string | null;
  unread_count: number;
  /** Até onde a outra pessoa leu: mostra "Visto". */
  other_last_read_message_id: number | null;
  last_message: {
    id: number;
    sender_id: number | null;
    created_at: string;
    preview: string | null;
    attachment_type: MessageAttachmentType | null;
    status: ChatMessage['status'];
  } | null;
  last_message_at: string | null;
}

/** Estreia para a coluna do feed. `mode`: `week` (de hoje a 6 dias) ou `upcoming` (até 60 dias). */
export interface PremiereItem {
  id: number;
  franchise_id: number | null;
  title: string;
  title_english: string | null;
  type: string | null;
  start_date: string;
  image: string | null;
}

export interface Premieres {
  mode: 'week' | 'upcoming';
  items: PremiereItem[];
}
