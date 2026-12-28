/**
 * Cliente HTTP da API Laravel (Sanctum stateful: cookie de sessão + XSRF).
 * Sempre envia cookies e repete uma vez a requisição quando o CSRF expira (419).
 */
import type { Page } from '@/api/types';
import { formatDate } from '@/lib/format';

const ORIGIN = (import.meta.env.VITE_API_ORIGIN || '').replace(/\/$/, '');
const API = `${ORIGIN}/api/v1`;

/**
 * Endereço de uma imagem do catálogo servida pela própria API: o CDN do AniList não manda
 * CORS, e sem isso o canvas não consegue desenhar a imagem (para baixar/compartilhar).
 */
/** Endereço completo de uma rota da API, para links que o navegador abre sozinho. */
export const apiUrl = (path: string) => `${API}${path}`;
export const exportableImage = (url: string) => `${API}/media/image?url=${encodeURIComponent(url)}`;

export class ApiError extends Error {
  constructor(
    readonly status: number,
    readonly body: { message?: string; code?: string; errors?: Record<string, string[]> } = {},
    readonly retryAfter = 0,
  ) {
    super(body.message || `HTTP ${status}`);
  }

  /** Erros de validação por campo (422), traduzidos. */
  get fields(): Record<string, string[]> {
    return Object.fromEntries(
      Object.entries(this.body.errors ?? {}).map(([field, messages]) => [
        field,
        messages.map(translateValidation),
      ]),
    );
  }
}

type Query = Record<string, string | number | boolean | null | undefined | (string | number)[]>;
type Method = 'GET' | 'POST' | 'PUT' | 'PATCH' | 'DELETE';

let socketId: string | undefined;
/** Conexão de tempo real desta aba: a API não devolve a ela os avisos do que ela mesma fez. */
export const setSocketId = (id: string | undefined) => {
  socketId = id;
};

function readCookie(name: string) {
  const match = document.cookie.match(new RegExp(`(?:^|; )${name}=([^;]*)`));
  return match ? decodeURIComponent(match[1]) : undefined;
}

export function buildQuery(params: Query = {}) {
  const search = new URLSearchParams();
  for (const [key, value] of Object.entries(params)) {
    if (value === undefined || value === null || value === '') continue;
    if (Array.isArray(value)) value.forEach((item) => search.append(`${key}[]`, String(item)));
    else search.set(key, typeof value === 'boolean' ? (value ? '1' : '0') : String(value));
  }
  const text = search.toString();
  return text ? `?${text}` : '';
}

export const csrf = () => fetch(`${ORIGIN}/sanctum/csrf-cookie`, { credentials: 'include' });

async function request<T>(
  method: Method,
  path: string,
  options: { query?: Query; body?: unknown; signal?: AbortSignal; keepalive?: boolean } = {},
  retried = false,
): Promise<T> {
  const headers: Record<string, string> = {
    Accept: 'application/json',
    // A interface é em português: a API escolhe as descrições do catálogo em pt-BR, senão em inglês.
    'Accept-Language': 'pt-BR',
    'X-Requested-With': 'XMLHttpRequest',
  };
  const xsrf = readCookie('XSRF-TOKEN');
  if (xsrf) headers['X-XSRF-TOKEN'] = xsrf;
  if (socketId) headers['X-Socket-ID'] = socketId;
  // FormData (upload de arquivo) vai como está: o navegador monta o multipart.
  const form = options.body instanceof FormData;
  if (options.body !== undefined && !form) headers['Content-Type'] = 'application/json';

  const response = await fetch(`${API}${path}${buildQuery(options.query)}`, {
    method,
    headers,
    credentials: 'include',
    signal: options.signal,
    keepalive: options.keepalive,
    body:
      options.body === undefined
        ? undefined
        : form
          ? (options.body as FormData)
          : JSON.stringify(options.body),
  });

  if (response.status === 419 && !retried) {
    await csrf();
    return request(method, path, options, true);
  }

  const text = await response.text();
  const data = text ? JSON.parse(text) : undefined;

  if (!response.ok) {
    const error = new ApiError(
      response.status,
      data,
      Number(response.headers.get('retry-after')) || 0,
    );
    // E-mail ainda não confirmado: a sessão é recarregada e o site mostra a tela de confirmação.
    if (response.status === 403 && data?.code === 'EMAIL_UNVERIFIED') {
      window.dispatchEvent(new Event('favespace:email-unverified'));
    }
    const suspended = data?.code === 'ACCOUNT_SUSPENDED' || data?.message === 'Account suspended.';
    if ((response.status === 401 && !path.endsWith('/login') && path !== '/user') || suspended) {
      window.dispatchEvent(new Event('favespace:session-expired'));
    }
    throw error;
  }
  return data as T;
}

const reads = new Set<AbortController>();

/** GET que `cancelReads` consegue cancelar, além do sinal de quem chamou. */
async function read<T>(path: string, query?: Query, signal?: AbortSignal): Promise<T> {
  const controller = new AbortController();
  const abort = () => controller.abort();
  if (signal?.aborted) abort();
  signal?.addEventListener('abort', abort);
  reads.add(controller);
  try {
    return await request<T>('GET', path, { query, signal: controller.signal });
  } finally {
    reads.delete(controller);
    signal?.removeEventListener('abort', abort);
  }
}

/**
 * Cancela as leituras em andamento. Usado ao sair: se o servidor atende uma delas depois do fim
 * da sessão, o cookie de "Continuar conectado" abre outra, e a resposta devolveria a conta.
 */
export function cancelReads() {
  for (const controller of reads) controller.abort();
}

export const isCancelled = (reason: unknown) =>
  reason instanceof DOMException && reason.name === 'AbortError';

export const http = {
  get: <T>(path: string, query?: Query, signal?: AbortSignal) => read<T>(path, query, signal),
  post: <T = unknown>(path: string, body?: unknown) => request<T>('POST', path, { body }),
  patch: <T = unknown>(path: string, body?: unknown) => request<T>('PATCH', path, { body }),
  put: <T = unknown>(path: string, body?: unknown) => request<T>('PUT', path, { body }),
  /** `keepalive` deixa a requisição terminar mesmo se a aba for fechada. */
  delete: <T = unknown>(path: string, options: { keepalive?: boolean } = {}) =>
    request<T>('DELETE', path, options),
};

/** Lê um recurso no formato `{ data: T }`. */
export async function getResource<T>(path: string, query?: Query, signal?: AbortSignal) {
  return (await http.get<{ data: T }>(path, query, signal)).data;
}

interface PageBody<T> {
  data: T[];
  meta?: Page<T>['meta'];
  current_page?: number;
  last_page?: number;
  total?: number;
  per_page?: number;
}

/** Normaliza as coleções paginadas (Resource `meta` ou paginador Laravel puro). */
export async function getPage<T>(
  path: string,
  query?: Query,
  signal?: AbortSignal,
): Promise<Page<T>> {
  return toPage(await http.get<PageBody<T>>(path, query, signal));
}

export function toPage<T>(body: PageBody<T>): Page<T> {
  return {
    data: body.data ?? [],
    meta: body.meta ?? {
      current_page: body.current_page ?? 1,
      last_page: body.last_page ?? 1,
      total: body.total ?? body.data?.length ?? 0,
      per_page: body.per_page ?? 25,
    },
  };
}

/** Mensagens de validação do Laravel (em inglês) que aparecem nos formulários. */
const validationMessages: [RegExp, (match: RegExpMatchArray) => string][] = [
  [/field is required/, () => 'Campo obrigatório.'],
  [/must be a valid email/, () => 'Informe um e-mail válido.'],
  [/must be at least (\d+) characters/, (m) => `Use pelo menos ${m[1]} caracteres.`],
  [/must not be greater than (\d+) characters/, (m) => `Use no máximo ${m[1]} caracteres.`],
  [/confirmation does not match/, () => 'As senhas não conferem.'],
  [/password is incorrect/, () => 'Senha atual incorreta.'],
  [/password must be different/, () => 'Escolha uma senha diferente da atual.'],
  [/username has already been taken/, () => 'Este nome já está em uso.'],
  [/username is reserved/, () => 'Este nome é reservado. Escolha outro.'],
  [/username must have 3 to 20/, () => 'De 3 a 20 letras sem acento, números ou _.'],
  [
    /username can be changed again on (\S+)\.$/,
    (m) => `Você poderá escolher outro nome em ${formatDate(m[1], 'long')}.`,
  ],
  [/email has already been taken/, () => 'Este e-mail já tem conta no FaveSpace.'],
  [/already your email address/, () => 'Este já é o seu e-mail.'],
  [/has already been taken/, () => 'Este valor já está em uso.'],
  [/Type "excluir minha conta" to confirm/, () => 'Digite "excluir minha conta" para confirmar.'],
  [/reset token is invalid or expired/, () => 'Este link é inválido ou expirou.'],
  [/No account with this username/, () => 'Nenhuma conta com esse nome de usuário.'],
  [/Suspended accounts cannot receive a role/, () => 'Contas suspensas não recebem papéis.'],
  [/credentials do not match|These credentials/, () => 'E-mail ou senha incorretos.'],
  [/Please wait before retrying/, () => 'Aguarde um pouco antes de tentar de novo.'],
  [/before or equal to today/, () => 'A data não pode estar no futuro.'],
  [/(does not|must) match the format/, () => 'Informe uma data válida.'],
  [
    /completion date requires the Completed status/,
    () => 'A data de conclusão exige o status Completo.',
  ],
  [/completion date cannot be before the start/, () => 'A conclusão não pode ser antes do início.'],
];

export function translateValidation(message: string) {
  for (const [pattern, text] of validationMessages) {
    const match = message.match(pattern);
    if (match) return text(match);
  }
  return message;
}

export const NOT_FOUND = 'Este conteúdo não está disponível.';
export const FORBIDDEN = 'Você não tem acesso a este conteúdo.';

/** Mensagem amigável para qualquer erro da API. */
export function errorMessage(error: unknown): string {
  if (error instanceof DOMException && error.name === 'AbortError') return '';
  // Erros de rede (TypeError do fetch) viram mensagem genérica; erros próprios mantêm o texto.
  if (!(error instanceof ApiError))
    return error instanceof Error && !(error instanceof TypeError)
      ? error.message
      : 'Não foi possível conectar ao FaveSpace. Tente novamente.';
  const { status, body } = error;
  if (body.code === 'ACCOUNT_SUSPENDED') return 'Esta conta está suspensa.';
  if (body.code === 'EMAIL_NOT_VERIFIED' || body.message === 'Your email address is not verified.')
    return 'Verifique seu e-mail para realizar esta ação.';
  const messages: Record<number, string> = {
    401: 'Sua sessão expirou. Entre novamente.',
    403: FORBIDDEN,
    404: NOT_FOUND,
    409: 'Os dados mudaram em outra sessão. Recarregue a página.',
    419: 'Não foi possível renovar sua sessão. Recarregue a página.',
    422: 'Confira os campos informados.',
    429: `Muitas solicitações. Aguarde ${error.retryAfter || 'alguns'} segundos.`,
  };
  return messages[status] ?? 'Algo deu errado. Tente novamente.';
}
