<script setup lang="ts">
import { ref, watch } from 'vue';
import { collectionApi } from '@/api';
import type { CollectionCard } from '@/api/types';
import { useAsync } from '@/composables/useAsync';
import { useToast } from '@/composables/useToast';
import { plural } from '@/lib/format';
import { errorMessage } from '@/lib/http';
import AppDialog from '@/components/ui/AppDialog.vue';
import AppIcon from '@/components/ui/AppIcon.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import CollectionFormDialog from './CollectionFormDialog.vue';

const props = defineProps<{
  open: boolean;
  kind: CollectionCard['kind'];
  /** Id da franquia (animes) ou do personagem. */
  itemId: number;
  itemName: string;
}>();
const emit = defineEmits<{ close: [] }>();
const toast = useToast();

const mine = useAsync(
  (signal) =>
    props.open
      ? collectionApi.list({ scope: 'mine', kind: props.kind, contains: props.itemId }, signal)
      : Promise.resolve(null),
  { watch: [() => props.open] },
);
const added = ref(new Set<number>());
watch(
  () => props.open,
  () => (added.value = new Set()),
);
const busy = ref<number>();
async function add(collection: CollectionCard) {
  busy.value = collection.id;
  try {
    await collectionApi.addItem(
      collection.id,
      props.kind === 'character' ? { character_id: props.itemId } : { franchise_id: props.itemId },
    );
    added.value = new Set(added.value).add(collection.id);
    toast.success(`${props.itemName} entrou em “${collection.title}”.`);
  } catch (error) {
    toast.error(errorMessage(error));
  } finally {
    busy.value = undefined;
  }
}

// Criar uma coleção nova já com o item.
const creating = ref(false);
async function onCreated(collection: CollectionCard) {
  creating.value = false;
  await add(collection);
  void mine.reload();
}
</script>

<!-- Colocar um anime ou personagem numa das minhas coleções (ou numa nova). -->
<template>
  <AppDialog
    :open="open && !creating"
    :title="itemName"
    eyebrow="Adicionar à coleção"
    @close="emit('close')"
  >
    <div class="flex flex-col gap-4">
      <p v-if="mine.loading.value && !mine.data.value" class="text-sm text-muted">Carregando…</p>
      <p v-else-if="!mine.data.value?.data.length" class="text-sm text-muted">
        Você ainda não tem coleções de {{ kind === 'character' ? 'personagens' : 'animes' }}.
      </p>
      <ul v-else class="flex max-h-80 flex-col divide-y divide-line overflow-y-auto">
        <li
          v-for="collection in mine.data.value.data"
          :key="collection.id"
          class="flex items-center justify-between gap-3 py-3"
        >
          <div class="min-w-0">
            <p class="truncate font-semibold">{{ collection.title }}</p>
            <p class="text-xs text-muted">{{ plural(collection.items_count, 'item', 'itens') }}</p>
          </div>
          <span
            v-if="collection.contains_item || added.has(collection.id)"
            class="inline-flex items-center gap-1 text-sm font-semibold text-accent"
          >
            <AppIcon name="check" class="size-4" /> Já está
          </span>
          <BaseButton
            v-else
            size="sm"
            variant="outline"
            :loading="busy === collection.id"
            @click="add(collection)"
          >
            Adicionar
          </BaseButton>
        </li>
      </ul>
      <div class="flex justify-between gap-2">
        <BaseButton icon="plus" variant="ghost" @click="creating = true">Nova coleção</BaseButton>
        <BaseButton variant="outline" @click="emit('close')">Pronto</BaseButton>
      </div>
    </div>
  </AppDialog>
  <CollectionFormDialog
    :open="creating"
    :kind="kind"
    @close="creating = false"
    @saved="onCreated"
  />
</template>
