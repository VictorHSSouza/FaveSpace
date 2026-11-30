<script setup lang="ts">
import { nextTick, onScopeDispose, ref, useId } from 'vue';
import { Ellipsis } from 'lucide-vue-next';
import IconButton from './IconButton.vue';
defineProps<{ label: string }>();
const id = useId();
const menu = ref<HTMLElement>();
const trigger = ref<HTMLElement>();
const open = ref(false);
const position = ref({ top: '0px', left: '0px' });
function close() {
  if (menu.value?.matches(':popover-open')) menu.value.hidePopover();
}
async function show(event: Event) {
  if (!(event.currentTarget instanceof HTMLElement)) return;
  trigger.value = event.currentTarget;
  if (menu.value?.matches(':popover-open')) {
    close();
    return;
  }
  menu.value?.showPopover();
  await nextTick();
  const button = trigger.value.getBoundingClientRect();
  const box = menu.value?.getBoundingClientRect();
  if (box)
    position.value = {
      top: `${Math.max(8, Math.min(button.bottom + 6, innerHeight - box.height - 8))}px`,
      left: `${Math.max(8, Math.min(button.right - box.width, innerWidth - box.width - 8))}px`,
    };
  menu.value?.querySelector<HTMLElement>('[role="menuitem"]')?.focus();
}
function move(event: KeyboardEvent) {
  if (!['ArrowDown', 'ArrowUp', 'Home', 'End'].includes(event.key)) return;
  const items = Array.from(
    menu.value?.querySelectorAll<HTMLElement>('[role="menuitem"]:not(:disabled)') ?? [],
  );
  if (!items.length) return;
  event.preventDefault();
  const current = items.indexOf(document.activeElement as HTMLElement);
  const index =
    event.key === 'Home'
      ? 0
      : event.key === 'End'
        ? items.length - 1
        : (current + (event.key === 'ArrowDown' ? 1 : -1) + items.length) % items.length;
  items[index]?.focus();
}
function select(event: MouseEvent) {
  if (event.target instanceof Element && event.target.closest('[role="menuitem"]')) close();
}
window.addEventListener('resize', close);
onScopeDispose(() => window.removeEventListener('resize', close));
</script>
<template>
  <IconButton
    :label="label"
    :title="label"
    aria-haspopup="menu"
    :aria-expanded="open"
    :aria-controls="id"
    @click="show"
    @keydown.down.prevent="show"
    ><Ellipsis class="size-5"
  /></IconButton>
  <div
    :id="id"
    ref="menu"
    popover="auto"
    role="menu"
    :aria-label="label"
    class="fixed m-0 max-w-[calc(100vw-2rem)] min-w-48 rounded-xl border border-line bg-paper p-1.5 text-sm text-ink shadow-lg"
    :style="position"
    @toggle="open = ($event as ToggleEvent).newState === 'open'"
    @keydown="move"
    @click="select"
  >
    <slot :trigger="trigger" />
  </div>
</template>
