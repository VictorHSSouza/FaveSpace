<script setup lang="ts">
defineProps<{ label: string }>();
function move(event: KeyboardEvent) {
  if (!['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(event.key)) return;
  const root = event.currentTarget as HTMLElement;
  const tabs = Array.from(root.querySelectorAll<HTMLButtonElement>('[role="tab"]:not(:disabled)'));
  const index = tabs.indexOf(document.activeElement as HTMLButtonElement);
  if (index < 0 || !tabs.length) return;
  event.preventDefault();
  const next =
    event.key === 'Home'
      ? 0
      : event.key === 'End'
        ? tabs.length - 1
        : (index + (event.key === 'ArrowRight' ? 1 : -1) + tabs.length) % tabs.length;
  tabs[next]?.focus();
  tabs[next]?.click();
}
</script>
<template>
  <div
    class="flex flex-wrap gap-x-6 border-b border-line [&>button]:min-h-touch [&>button]:border-b-2 [&>button]:border-transparent [&>button]:py-3 [&>button]:text-sm [&>button]:text-muted [&>button[aria-selected=true]]:border-accent [&>button[aria-selected=true]]:font-semibold [&>button[aria-selected=true]]:text-ink"
    role="tablist"
    :aria-label="label"
    @keydown="move"
  >
    <slot />
  </div>
</template>
