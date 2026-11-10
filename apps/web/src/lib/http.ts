import axios from 'axios';
import type { Page } from '../types/api';
const origin = (import.meta.env.VITE_API_ORIGIN || '').replace(/\/$/, '');
export const http = axios.create({
  baseURL: origin,
  withCredentials: true,
  withXSRFToken: true,
  timeout: 15_000,
  headers: { Accept: 'application/json' },
});
export const csrf = () => http.get('/sanctum/csrf-cookie');
http.interceptors.response.use(
  (response) => response,
  async (error: unknown) => {
    if (axios.isAxiosError(error)) {
      const config = error.config as typeof error.config & { csrfRetried?: boolean };
      if (
        error.response?.status === 419 &&
        config &&
        !config.csrfRetried &&
        config.url !== '/sanctum/csrf-cookie'
      ) {
        config.csrfRetried = true;
        await csrf();
        return http.request(config);
      }
      if (error.response?.status === 401 && !error.config?.url?.endsWith('/login'))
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
    meta: body.meta || {
      current_page: body.current_page || 1,
      last_page: body.last_page || 1,
      total: body.total || 0,
      per_page: body.per_page || 25,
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
export function fields(error: unknown): Record<string, string[]> {
  return axios.isAxiosError(error) ? error.response?.data?.errors || {} : {};
}
export function message(error: unknown): string {
  if (!axios.isAxiosError(error))
    return error instanceof Error ? error.message : 'Não foi possível concluir. Tente novamente.';
  const status = error.response?.status;
  const code = error.response?.data?.code;
  if (code === 'ACCOUNT_SUSPENDED' || error.response?.data?.message === 'Account suspended.')
    return 'Esta conta está suspensa. Entre em contato com a equipe do FaveSpace.';
  if (
    code === 'EMAIL_NOT_VERIFIED' ||
    error.response?.data?.message === 'Your email address is not verified.'
  )
    return 'Verifique seu e-mail para realizar esta ação.';
  if (status === 401)
    return error.config?.url?.endsWith('/login')
      ? 'E-mail ou senha incorretos.'
      : 'Sua sessão expirou. Entre novamente.';
  if (status === 403) return 'Você não tem permissão para realizar esta ação.';
  if (status === 404) return 'Este conteúdo não está disponível.';
  if (status === 422) return 'Confira os campos informados e tente novamente.';
  if (status === 429)
    return `Muitas solicitações. Aguarde ${error.response?.headers['retry-after'] || 'alguns'} segundos e tente novamente.`;
  if (status === 419) return 'Sua sessão precisa ser atualizada. Recarregue a página.';
  return 'Não foi possível conectar ao FaveSpace. Tente novamente em instantes.';
}
