import { ref } from 'vue';
export const notices = ref<{ id: number; text: string; error: boolean }[]>([]);
let sequence = 0;
export function notify(text: string, error = false) {
  const id = ++sequence;
  notices.value.push({ id, text, error });
  setTimeout(() => dismiss(id), 6000);
}
export function dismiss(id: number) {
  notices.value = notices.value.filter((item) => item.id !== id);
}
