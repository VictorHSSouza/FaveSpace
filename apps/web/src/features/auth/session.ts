import { ref } from 'vue';
import { csrf, get, send } from '../../lib/http';
import { queryClient } from '../../lib/query';
import type { User } from '../../types/api';
export const currentUser = ref<User | null>(null);
let bootstrap: Promise<void> | undefined;
let epoch = 0;
export function clearSession() {
  epoch++;
  currentUser.value = null;
  bootstrap = undefined;
  void queryClient.cancelQueries();
  queryClient.clear();
}
export function restoreSession(): Promise<void> {
  if (!bootstrap) {
    const generation = epoch;
    bootstrap = get<User>('/user')
      .then((user) => {
        if (generation === epoch) currentUser.value = user;
      })
      .catch((error) => {
        bootstrap = undefined;
        throw error;
      });
  }
  return bootstrap;
}
export async function authenticate(path: '/login' | '/register', data: Record<string, string>) {
  await csrf();
  const result = await send<{ user: User }>('post', path, data);
  clearSession();
  currentUser.value = result.user;
  bootstrap = Promise.resolve();
}
export async function refreshUser() {
  currentUser.value = await get<User>('/user');
}
export async function logout(all = false) {
  await send('post', all ? '/logout-all' : '/logout');
  clearSession();
}
