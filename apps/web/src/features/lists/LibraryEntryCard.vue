<script setup lang="ts">
import { computed } from 'vue';
import { Pencil, MessageSquare, Star } from 'lucide-vue-next';
import type { libraryRows } from './library';
import type { LibraryView } from '../../lib/preferences';
import { workView } from '../catalog/presentation';
import LibraryProgress from './LibraryProgress.vue';
import { date, visibilityLabels } from '../../lib/format';
import CoverImage from '../../components/ui/CoverImage.vue';
import AppMenu from '../../components/ui/AppMenu.vue';
import MenuItem from '../../components/ui/MenuItem.vue';
import LibraryStatus from './LibraryStatus.vue';
import LibraryScore from './LibraryScore.vue';
const props = defineProps<{ row: ReturnType<typeof libraryRows>[number]; mode: LibraryView }>();
defineEmits<{ edit: [trigger: HTMLElement | undefined] }>();
const work = computed(() => workView(props.row.entry.franchise, 'franchise'));
const coverSizes = { compact: 'h-18 w-12', diary: 'h-30 w-20', rating: 'h-36 w-24' };
</script>
<template>
  <li
    class="library-row group relative rounded-lg border-line transition-colors hover:bg-subtle"
    :class="mode === 'compact' ? 'border-b' : 'mb-4 border bg-subtle'"
  >
    <RouterLink
      :to="`/listas/${row.entry.id}`"
      :aria-label="`Ver lista de ${work.title}`"
      class="grid grid-cols-[auto_minmax(0,1fr)] items-center gap-x-4 gap-y-3 rounded-lg py-4 pr-12 pl-2 focus-visible:outline-2 focus-visible:outline-accent sm:grid-cols-[auto_minmax(0,1fr)_auto]"
      :class="{ 'p-4 pr-12': mode !== 'compact' }"
    >
      <div class="row-span-2 flex items-center gap-3 sm:row-span-1">
        <span class="w-5 text-xs text-muted tabular-nums">{{
          String(row.position).padStart(2, '0')
        }}</span
        ><CoverImage
          class="shrink-0 rounded-lg"
          :class="coverSizes[mode]"
          :src="work.image"
          :title="work.title"
        />
      </div>
      <div class="min-w-0">
        <h2
          class="font-semibold wrap-anywhere group-hover:underline"
          :class="mode === 'compact' ? 'text-sm sm:text-base' : 'text-lg'"
        >
          {{ work.title
          }}<Star
            v-if="row.entry.favorite"
            class="ml-1 inline size-3 fill-current text-accent"
            aria-label="Destaque pessoal"
          />
        </h2>
        <p v-if="work.originalTitle" class="mt-0.5 text-xs wrap-anywhere text-muted">
          {{ work.originalTitle }}
        </p>
        <p v-if="work.metadata.length" class="mt-1 text-xs text-muted">
          {{ work.metadata.join(' · ') }}
        </p>
        <LibraryProgress
          class="mt-1 block text-xs text-muted"
          :title="work.title"
          :progress="row.entry.progress"
          :total="row.total"
        />
        <p class="mt-1 text-xs text-muted">{{ visibilityLabels[row.entry.visibility] }}</p>
        <p
          v-if="mode === 'diary' && row.currentReview"
          class="mt-3 line-clamp-3 text-sm whitespace-pre-wrap text-muted italic"
        >
          {{ row.currentReview.review }}
        </p>
        <p v-else-if="mode === 'diary'" class="mt-3 text-sm text-muted">
          Nenhuma resenha disponível.
        </p>
        <p v-if="mode === 'diary' && row.entry.created_at" class="mt-3 text-xs text-muted">
          Adicionado em {{ date(row.entry.created_at) }}
        </p>
      </div>
      <div
        class="col-start-2 flex flex-wrap items-center gap-3 sm:col-start-3 sm:flex-col sm:items-end"
      >
        <LibraryScore :value="row.entry.score" :prominent="mode === 'rating'" /><LibraryStatus
          :status="row.entry.status?.status"
        />
      </div>
    </RouterLink>
    <div class="absolute top-3 right-1">
      <AppMenu v-slot="{ trigger }" :label="`Opções de ${work.title}`"
        ><MenuItem
          :data-edit-list="row.entry.id"
          :aria-label="`Editar ${work.title}`"
          @click="$emit('edit', trigger)"
          ><Pencil class="size-4" />Editar avaliação</MenuItem
        ></AppMenu
      >
    </div>
    <RouterLink
      v-if="row.currentReview"
      :to="`/reviews/franchise/${row.currentReview.id}`"
      class="mb-3 ml-3 inline-flex items-center gap-1.5 text-xs text-muted hover:text-accent"
      ><MessageSquare class="size-3.5" />Ver review</RouterLink
    >
  </li>
</template>
