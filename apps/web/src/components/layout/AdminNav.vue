<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { useAdmin } from '@/composables/useAdmin';
import { adminNavigation } from './navigation';

const { can } = useAdmin();
const items = computed(() => adminNavigation.filter((item) => can(item.permission!)));

// No celular as abas não cabem: rola só o menu até a atual, sem mexer na página.
const nav = ref<HTMLElement>();
onMounted(() => {
  const current = nav.value?.querySelector<HTMLElement>('[aria-current="page"]');
  if (!nav.value || !current) return;
  const box = nav.value.getBoundingClientRect();
  const item = current.getBoundingClientRect();
  nav.value.scrollLeft += item.left - box.left - (box.width - item.width) / 2;
});
</script>

<!-- Telas de administração: um item só no menu lateral, e esta troca dentro delas. -->
<template>
  <nav
    v-if="items.length > 1"
    ref="nav"
    aria-label="Administração"
    class="flex gap-6 overflow-x-auto text-sm"
  >
    <RouterLink
      v-for="item in items"
      :key="item.to"
      :to="item.to"
      class="shrink-0 border-b-2 border-transparent py-3 text-muted focus-ring transition-colors hover:text-ink aria-[current=page]:border-brand-strong aria-[current=page]:font-bold aria-[current=page]:text-ink-strong"
    >
      {{ item.label }}
    </RouterLink>
  </nav>
</template>
