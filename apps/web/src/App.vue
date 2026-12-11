<script setup lang="ts">
import { useRoute } from 'vue-router';
import AppShell from '@/components/layout/AppShell.vue';
import ConfirmDialog from '@/components/ui/ConfirmDialog.vue';
import ToastRegion from '@/components/ui/ToastRegion.vue';

const route = useRoute();
</script>

<template>
  <RouterView v-if="route.meta.public" />
  <AppShell v-else>
    <RouterView v-slot="{ Component, route: current }">
      <component :is="Component" :key="current.path" class="animate-fade-in" />
    </RouterView>
  </AppShell>
  <ConfirmDialog />
  <ToastRegion />
</template>
