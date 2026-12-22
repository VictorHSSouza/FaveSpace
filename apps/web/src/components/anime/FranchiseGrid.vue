<script setup lang="ts">
import { reactive } from 'vue';
import { useRouter } from 'vue-router';
import { libraryApi } from '@/api';
import type { Franchise } from '@/api/types';
import { useAsync } from '@/composables/useAsync';
import { useLibraryRemoval } from '@/composables/useLibraryRemoval';
import { useSession } from '@/composables/useSession';
import { useToast } from '@/composables/useToast';
import { ApiError, errorMessage } from '@/lib/http';
import { plural, workTitle, yearRange } from '@/lib/format';
import { animeRoute } from '@/lib/library';
import BaseButton from '@/components/ui/BaseButton.vue';
import IconButton from '@/components/ui/IconButton.vue';
import CoverCard from './CoverCard.vue';

const props = defineProps<{
  franchises: Franchise[];
  dimmed?: boolean;
  /** Linha no lugar do subtítulo, por franquia (ex.: o motivo de uma recomendação). */
  notes?: Record<number, string>;
  /** Mostra "Não tenho interesse" em cada capa. */
  dismissible?: boolean;
  /** A lista já exclui o que está na biblioteca: dispensa a leitura da biblioteca. */
  notOwned?: boolean;
}>();
const emit = defineEmits<{ dismiss: [franchise: Franchise] }>();
const router = useRouter();
const { isVerified } = useSession();
const toast = useToast();

/** Estado do botão "Adicionar" por franquia (o que foi adicionado nesta tela). */
const added = reactive(new Map<number, { entryId?: number; pending?: boolean }>());

// O catálogo não diz o que já está na biblioteca, então ela é lida uma vez: franquia → entrada.
const owned = useAsync(async (signal) =>
  props.notOwned
    ? new Map<number, number>()
    : new Map(
        (await libraryApi.all({ sort: 'title', order: 'asc', view: 'tier' }, signal)).map(
          (entry) => [entry.franchise_id, entry.id],
        ),
      ),
);
const { hidden } = useLibraryRemoval();

const entryRoute = (franchiseId: number) => {
  const entryId = added.get(franchiseId)?.entryId ?? owned.data.value?.get(franchiseId);
  return entryId && !hidden.has(entryId) ? { name: 'entry', params: { id: entryId } } : undefined;
};

async function add(franchise: Franchise) {
  added.set(franchise.id, { pending: true });
  try {
    const { data } = await libraryApi.add(franchise.id);
    added.set(franchise.id, { entryId: data.id });
    toast.success(`"${workTitle(franchise)}" foi adicionado à sua biblioteca.`, {
      label: 'Avaliar',
      run: () => void router.push({ name: 'entry', params: { id: data.id } }),
    });
  } catch (error) {
    const duplicated =
      error instanceof ApiError && error.status === 422 && !!error.fields.franchise_id;
    added.set(franchise.id, {});
    if (duplicated) toast.info(`"${workTitle(franchise)}" já está na sua biblioteca.`);
    else toast.error(errorMessage(error));
    if (duplicated) void router.push({ name: 'library', query: { q: workTitle(franchise) } });
  }
}

const subtitle = (franchise: Franchise) =>
  [
    yearRange(franchise.year_start, franchise.year_end),
    franchise.seasons_count ? plural(franchise.seasons_count, 'temporada', 'temporadas') : '',
    franchise.genres
      ?.slice(0, 2)
      .map((genre) => genre.name)
      .join(' • '),
  ]
    .filter(Boolean)
    .join(' · ');
</script>

<!-- Capas do catálogo com "Adicionar" (ou "Na biblioteca", com link para a entrada); a capa abre a página do anime. -->
<template>
  <div class="cover-grid transition-opacity" :class="dimmed && 'pointer-events-none opacity-60'">
    <CoverCard
      v-for="franchise in franchises"
      :key="franchise.id"
      :title="workTitle(franchise)"
      :image="franchise.image"
      :score="franchise.score_average"
      :subtitle="props.notes?.[franchise.id] ?? subtitle(franchise)"
      :text="franchise.description?.has_spoilers ? undefined : franchise.description?.text"
      :to="entryRoute(franchise.id) ?? animeRoute(franchise.id)"
    >
      <BaseButton
        v-if="entryRoute(franchise.id)"
        size="sm"
        icon="check"
        variant="outline"
        :to="entryRoute(franchise.id)"
      >
        Na biblioteca
      </BaseButton>
      <BaseButton
        v-else
        size="sm"
        icon="plus"
        :loading="added.get(franchise.id)?.pending"
        :disabled="!isVerified || owned.loading.value"
        @click="add(franchise)"
      >
        Adicionar
      </BaseButton>
      <IconButton
        v-if="dismissible"
        icon="close"
        :label="`Não tenho interesse em ${workTitle(franchise)}`"
        class="ms-1 text-gray-300 [&_svg]:size-4"
        @click="emit('dismiss', franchise)"
      />
    </CoverCard>
  </div>
</template>
