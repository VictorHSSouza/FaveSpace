<script setup lang="ts">
import { collectionApi } from '@/api';
import { useAsync } from '@/composables/useAsync';
import SectionHeader from '@/components/ui/SectionHeader.vue';
import CollectionCard from './CollectionCard.vue';

const props = defineProps<{ userId: number; isMe: boolean; name: string }>();
const collections = useAsync((signal) => collectionApi.ofUser(props.userId, signal), {
  watch: [() => props.userId],
});
</script>

<!-- Coleções no perfil (as que o leitor pode ver). -->
<template>
  <section
    v-if="collections.data.value?.data.length || (isMe && collections.data.value)"
    class="flex flex-col gap-6"
  >
    <SectionHeader
      :title="isMe ? 'Minhas coleções' : `Coleções de ${name.split(' ')[0]}`"
      :to="isMe ? { name: 'collections', query: { aba: 'minhas' } } : undefined"
      link-label="Ver todas"
    />
    <p v-if="!collections.data.value?.data.length" class="text-muted">
      Você ainda não montou coleções.
      <RouterLink
        :to="{ name: 'collections', query: { aba: 'minhas' } }"
        class="font-semibold text-accent hover:underline"
      >
        Crie a primeira.
      </RouterLink>
    </p>
    <ul v-else class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3 2xl:grid-cols-4">
      <li v-for="collection in collections.data.value.data.slice(0, 8)" :key="collection.id">
        <CollectionCard :collection="collection" />
      </li>
    </ul>
  </section>
</template>
