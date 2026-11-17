import { csrf, get, send } from '../../lib/http';
import type { SessionUser } from './types';
export const getSession = () => get<SessionUser>('/user');
export async function loginOrRegister(path: '/login' | '/register', body: Record<string, string>) {
  await csrf();
  return send<{ user: SessionUser }>('post', path, body);
}
export const endSession = (all: boolean) => send('post', all ? '/logout-all' : '/logout');
export async function requestPasswordReset(email: string) {
  await csrf();
  return send('post', '/password/forgot', { email });
}
export async function resetPassword(body: {
  email: string;
  token: string;
  password: string;
  password_confirmation: string;
}) {
  await csrf();
  return send('post', '/password/reset', body);
}
export const resendVerification = () => send('post', '/email/verification-notification');
export const changePassword = (body: {
  current_password: string;
  password: string;
  password_confirmation: string;
}) => send('put', '/password', body);
