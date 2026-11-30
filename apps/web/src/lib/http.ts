import axios from 'axios';
import type { Page } from '../types/shared';

export const http = axios.create({
  baseURL: (import.meta.env.VITE_API_ORIGIN || '').replace(/\/$/, ''),
  withCredentials: true,
  withXSRFToken: true,
  timeout: 15000,
  headers: { Accept: 'application/json' },
});
export const csrf = () => http.get('/sanctum/csrf-cookie');
let refreshing: Promise<unknown> | undefined;
export function statusOf(error: unknown): number | undefined {
  return axios.isAxiosError(error) ? error.response?.status : undefined;
}
export function fields(error: unknown): Record<string, string[]> {
  return axios.isAxiosError(error) ? (error.response?.data?.errors ?? {}) : {};
}
export function retryDelay(error: unknown): number {
  if (!axios.isAxiosError(error)) return 0;
  const value = error.response?.headers['retry-after'];
  if (value === undefined) return 0;
  const seconds = Number(value);
  return Number.isFinite(seconds)
    ? Math.max(0, seconds)
    : Math.max(0, Math.ceil((Date.parse(String(value)) - Date.now()) / 1000));
}
export function message(error: unknown): string {
  if (!axios.isAxiosError(error))
    return error instanceof Error ? error.message : 'Não foi possível concluir esta ação.';
  const code = error.response?.data?.code,
    text = error.response?.data?.message;
  if (code === 'ACCOUNT_SUSPENDED' || text === 'Account suspended.')
    return 'Esta conta está suspensa. Entre em contato com a equipe.';
  if (code === 'EMAIL_NOT_VERIFIED' || text === 'Your email address is not verified.')
    return 'Verifique seu e-mail para realizar esta ação.';
  const status = statusOf(error);
  if (status === 401)
    return error.config?.url?.endsWith('/login')
      ? 'E-mail ou senha incorretos.'
      : 'Sua sessão expirou. Entre novamente.';
  if (status === 403) return 'Você não tem acesso a esta ação ou conteúdo.';
  if (status === 404) return 'Este conteúdo não está disponível.';
  if (status === 409 && error.config?.url?.includes('/tier-settings/'))
    return 'A classificação mudou em outra sessão. Recarregue os dados para revisar.';
  if (status === 409)
    return 'A review mudou em outra sessão. Recarregue os dados para revisar seu rascunho.';
  if (status === 419) return 'Não foi possível renovar sua sessão. Recarregue a página.';
  if (status === 422) return 'Confira os campos informados.';
  if (status === 429)
    return `Muitas solicitações. Aguarde ${retryDelay(error) || 'alguns'} segundos.`;
  return 'Não foi possível conectar ao FaveSpace. Tente novamente.';
}
http.interceptors.response.use(
  (response) => response,
  async (error: unknown) => {
    if (axios.isAxiosError(error)) {
      const config = error.config as typeof error.config & { csrfRetried?: boolean };
      if (
        statusOf(error) === 419 &&
        config &&
        !config.csrfRetried &&
        config.url !== '/sanctum/csrf-cookie'
      ) {
        config.csrfRetried = true;
        refreshing ??= csrf().finally(() => {
          refreshing = undefined;
        });
        await refreshing;
        return http.request(config);
      }
      if (statusOf(error) === 401 && !config?.url?.endsWith('/login'))
        window.dispatchEvent(new Event('favespace:session-expired'));
      if (
        error.response?.data?.code === 'ACCOUNT_SUSPENDED' ||
        error.response?.data?.message === 'Account suspended.'
      )
        window.dispatchEvent(new Event('favespace:session-expired'));
    }
    return Promise.reject(error);
  },
);
export async function get<T>(
  path: string,
  params?: Record<string, unknown>,
  signal?: AbortSignal,
): Promise<T> {
  return (await http.get<T>('/api/v1' + path, { params, signal })).data;
}
export async function resource<T>(path: string, signal?: AbortSignal): Promise<T> {
  return (await get<{ data: T }>(path, undefined, signal)).data;
}
export function normalizePage<T>(body: {
  data: T[];
  meta?: Page<T>['meta'];
  current_page?: number;
  last_page?: number;
  total?: number;
  per_page?: number;
}): Page<T> {
  if (!Array.isArray(body.data)) throw new Error('A API retornou uma coleção inválida.');
  return {
    data: body.data,
    meta: body.meta ?? {
      current_page: body.current_page ?? 1,
      last_page: body.last_page ?? 1,
      total: body.total ?? 0,
      per_page: body.per_page ?? 25,
    },
  };
}
export async function page<T>(
  path: string,
  params?: Record<string, unknown>,
  signal?: AbortSignal,
): Promise<Page<T>> {
  return normalizePage(await get(path, params, signal));
}
export async function send<T = unknown>(
  method: 'post' | 'put' | 'patch' | 'delete',
  path: string,
  data?: unknown,
): Promise<T> {
  return (await http.request<T>({ method, url: '/api/v1' + path, data })).data;
}
