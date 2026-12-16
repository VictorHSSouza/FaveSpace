<script setup lang="ts">
import { computed } from 'vue';
import { useAdmin } from '@/composables/useAdmin';
import { adminNavigation } from './navigation';

const { can } = useAdmin();
const items = computed(() => adminNavigation.filter((item) => can(item.permission!)));
</script>

<!-- Telas de administração: um item só no menu lateral, e esta troca dentro delas. -->
<template>
  <nav
    v-if="items.length > 1"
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
