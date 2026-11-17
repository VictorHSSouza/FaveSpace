import * as api from './api';
import { ref } from 'vue';
import type { SessionUser } from './types';
import { statusOf } from '../../lib/http';
import { queryClient } from '../../lib/query';
export const currentUser = ref<SessionUser | null>(null);
let pending: Promise<void> | undefined;
let restored = false;
let generation = 0;
export function clearSession() {
  generation++;
  pending = undefined;
  restored = false;
  currentUser.value = null;
  void queryClient.cancelQueries();
  queryClient.clear();
  window.dispatchEvent(new Event('favespace:session-cleared'));
}
export async function restoreSession(force = false): Promise<void> {
  if (restored && !force) return;
  if (pending) return pending;
  const epoch = generation;
  pending = api
    .getSession()
    .then((user) => {
      if (epoch === generation) {
        currentUser.value = user;
        restored = true;
      }
    })
    .catch((error) => {
      if (statusOf(error) !== 401) throw error;
      if (epoch === generation) {
        currentUser.value = null;
        restored = true;
      }
    })
    .finally(() => {
      if (epoch === generation) pending = undefined;
    });
  return pending;
}
export async function authenticate(path: '/login' | '/register', body: Record<string, string>) {
  const result = await api.loginOrRegister(path, body);
  clearSession();
  currentUser.value = result.user;
  restored = true;
}
export async function logout(all = false) {
  await api.endSession(all);
  clearSession();
}
export const canWrite = () => Boolean(currentUser.value?.email_verified_at);
