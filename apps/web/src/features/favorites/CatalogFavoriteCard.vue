<script setup lang="ts">
import type { CatalogFavorite, Folder } from './types';
import { favoritePath } from './presentation';
import { canWrite } from '../auth/session';
import AppButton from '../../components/ui/AppButton.vue';
import CoverImage from '../../components/ui/CoverImage.vue';
defineProps<{
  item: CatalogFavorite;
  busy: boolean;
  folders?: Folder[];
  foldersUnavailable: boolean;
}>();
defineEmits<{ remove: [id: number]; move: [item: CatalogFavorite, value: string] }>();
</script>
<template>
  <article class="flex flex-col gap-5 border-b border-line py-5 hover:bg-subtle">
    <div class="flex items-start justify-between gap-3 [&>div]:min-w-0">
      <RouterLink
        v-if="item.target"
        class="flex min-w-0 items-center gap-3"
        :to="favoritePath(item)"
        ><CoverImage :src="item.target.image" :title="item.target.title" />
        <div>
          <h3 class="text-base font-semibold wrap-anywhere">{{ item.target.title }}</h3>
          <p class="text-xs text-muted">
            {{
              item.type === 'list'
                ? 'Lista favoritada'
                : item.type === 'anime'
                  ? 'Anime'
                  : 'Franquia'
            }}
          </p>
        </div></RouterLink
      ><span v-else class="text-muted">Conteúdo indisponível</span
      ><AppButton
        class="text-xs"
        :disabled="busy || !canWrite()"
        @click="$emit('remove', item.id)"
        variant="ghost"
      >
        Remover
      </AppButton>
    </div>
    <label class="flex min-w-0 flex-col gap-1.5 text-sm font-medium" v-if="item.type === 'list'"
      >Organizar em pasta<select
        class="field-control"
        :value="item.folder_id ?? ''"
        aria-label="Organizar em pasta"
        :disabled="busy || !canWrite() || Boolean(foldersUnavailable)"
        @change="$emit('move', item, ($event.target as HTMLSelectElement).value)"
      >
        <option value="">Sem pasta</option>
        <option
          v-if="item.folder_id && !folders?.some((folder) => folder.id === item.folder_id)"
          :value="item.folder_id"
        >
          Pasta #{{ item.folder_id }}
        </option>
        <option v-for="folder in folders" :key="folder.id" :value="folder.id">
          {{ folder.name }}
        </option>
      </select></label
    >
  </article>
</template>
