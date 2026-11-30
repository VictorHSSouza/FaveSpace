<script setup lang="ts">
import { computed, ref } from 'vue';
import { useRoute } from 'vue-router';
import { canWrite } from '../auth/session';
import { useCatalogFavorite } from './useCatalogFavorite';
import { useCatalogDetailQuery } from './queries';
import { libraryRows } from '../lists/library';
import { useOwnListQuery } from '../lists/queries';
import { workView } from './presentation';
import type { Franchise } from './types';
import AppButton from '../../components/ui/AppButton.vue';
import AsyncState from '../../components/ui/AsyncState.vue';
import FieldErrors from '../../components/ui/FieldErrors.vue';
import ConfirmDialog from '../../components/ui/ConfirmDialog.vue';
import StatusMessage from '../../components/ui/StatusMessage.vue';
import WorkHeader from '../../components/work/WorkHeader.vue';
import PersonalExperience from '../../components/work/PersonalExperience.vue';
import ReviewExcerpt from '../../components/work/ReviewExcerpt.vue';
import WorkContent from './WorkContent.vue';
import ListEditor from '../lists/ListEditor.vue';
const id = Number(useRoute().params.id);
const detail = useCatalogDetailQuery(false, id);
const franchiseId = computed(() => (detail.data.value ? id : undefined));
const own = useOwnListQuery(franchiseId);
const personal = own.data;
const work = computed(() =>
  detail.data.value ? workView(detail.data.value, 'franchise') : undefined,
);
const seasons = computed(() => (detail.data.value as Franchise | undefined)?.seasons);
const total = computed(() =>
  personal.value ? libraryRows([personal.value])[0]?.total : undefined,
);
const editing = ref(false);
const { busy, error, favorite } = useCatalogFavorite(false, id, detail);
const review = computed(() => personal.value?.reviews?.find((item) => item.is_current));
</script>
<template>
  <nav aria-label="Caminho" class="mb-10 text-sm text-muted">
    <RouterLink to="/minha-lista" class="transition-colors hover:text-accent"
      >← Minha lista</RouterLink
    >
  </nav>
  <AsyncState
    :loading="detail.isPending.value"
    :error="detail.error.value"
    @retry="detail.refetch()"
  >
    <template v-if="detail.data.value && work">
      <WorkHeader :work="work">
        <AppButton
          :disabled="!canWrite() || own.isPending.value || !!own.error.value"
          variant="primary"
          @click="editing = true"
          >{{ own.data.value ? 'Editar minha lista' : 'Adicionar à minha lista' }}</AppButton
        >
        <AppButton :disabled="busy || !canWrite()" @click="favorite"
          >{{ detail.data.value.viewer_favorited ? 'Remover favorito' : 'Favoritar'
          }}<span v-if="detail.data.value.favorites_count != null">
            · {{ detail.data.value.favorites_count }}</span
          ></AppButton
        >
      </WorkHeader>
      <FieldErrors :error="error" />
      <StatusMessage v-if="own.error.value" class="mt-5"
        >Não foi possível consultar sua entrada.
        <AppButton variant="ghost" @click="own.refetch()"
          >Tentar novamente</AppButton
        ></StatusMessage
      >
      <div v-if="personal" class="mt-8">
        <PersonalExperience
          :tier="personal.tier"
          :score="personal.score"
          :status="personal.status?.status"
          :progress="personal.progress"
          :total="total"
        ></PersonalExperience>
      </div>
      <WorkContent :work="work" :seasons="seasons"
        ><template #review><ReviewExcerpt :review="review" hide-link /></template
      ></WorkContent>
      <ConfirmDialog
        v-if="editing"
        :title="own.data.value ? 'Atualizar lista' : 'Adicionar franquia à lista'"
        @close="editing = false"
      >
        <ListEditor
          :entry="own.data.value || undefined"
          :franchise-id="franchiseId"
          @cancel="editing = false"
          @saved="editing = false"
        />
      </ConfirmDialog>
    </template>
  </AsyncState>
</template>
