import { ref } from 'vue';
let sequence = 0;
export const notices = ref<{ id: number; text: string; error: boolean }[]>([]);
export function dismiss(id: number) {
  notices.value = notices.value.filter((item) => item.id !== id);
}
export function notify(text: string, error = false) {
  const id = ++sequence;
  notices.value.push({ id, text, error });
  window.setTimeout(() => dismiss(id), 7000);
}
