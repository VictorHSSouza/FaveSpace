<script setup lang="ts">
import { computed, ref, watch, onScopeDispose } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import type { TierCategory, TierItem } from './types';
import { useTierScale, useTierItems } from './queries';
import { useTierActions } from './useTierActions';
import { exportTierList } from './export';
import { canWrite } from '../auth/session';
import { statusOf } from '../../lib/http';
import TierSettingsEditor from './TierSettingsEditor.vue';
import PageHeading from '../../components/ui/PageHeading.vue';
import AppButton from '../../components/ui/AppButton.vue';
import AppSelect from '../../components/ui/AppSelect.vue';
import CoverImage from '../../components/ui/CoverImage.vue';
import AsyncState from '../../components/ui/AsyncState.vue';
import FieldErrors from '../../components/ui/FieldErrors.vue';
import ConfirmDialog from '../../components/ui/ConfirmDialog.vue';
const route = useRoute(),
  router = useRouter();
const category = computed<TierCategory>(() =>
  route.query.categoria === 'character'
    ? 'character'
    : route.query.categoria === 'anime'
      ? 'anime'
      : 'franchise',
);
const scale = useTierScale(category),
  items = useTierItems(category);
const editing = ref(false);
const exportController = new AbortController();
onScopeDispose(() => exportController.abort());
const { busy, error, move, run } = useTierActions();
const downloadRequested = ref(false);
watch(
  [scale.data, items.data],
  ([currentScale, currentItems]) => {
    if (route.query.baixar === '1' && currentScale && currentItems && !downloadRequested.value) {
      downloadRequested.value = true;
      if (currentItems.length) download();
      void router.replace({ query: { ...route.query, baixar: undefined } });
    }
  },
  { immediate: true },
);
const conflict = computed(() => statusOf(error.value) === 409);
const groups = computed(
  () =>
    scale.data.value?.tiers.map((tier) => ({
      tier,
      items: items.data.value?.filter((item) => item.tier_id === tier.id) || [],
    })) || [],
);
const unassigned = computed(() => items.data.value?.filter((item) => !item.tier_id) || []);
function reorder(group: TierItem[], index: number, direction: number) {
  const item = group[index];
  if (!item || !scale.data.value) return;
  const before = direction < 0 ? group[index - 1]?.id : group[index + 2]?.id;
  void move(category.value, item.id, scale.data.value, before ?? null);
}
function download() {
  void run(async () => {
    if (!scale.data.value || !items.data.value) return;
    await exportTierList(
      scale.data.value,
      items.data.value,
      category.value,
      exportController.signal,
    );
  });
}
</script>
<template>
  <PageHeading
    ><div>
      <h1>Minha TierList</h1>
      <p>Organize franquias, temporadas e personagens por tiers.</p>
    </div>
    <div class="flex flex-wrap gap-3">
      <AppButton :disabled="!scale.data.value || !canWrite()" @click="editing = true"
        >Configurar faixas</AppButton
      ><AppButton
        variant="primary"
        :disabled="busy || !items.data.value?.length || !scale.data.value"
        @click="download"
        >Baixar minha TierList</AppButton
      >
    </div></PageHeading
  ><label class="mb-8 flex max-w-sm flex-col gap-2 text-sm"
    >Categoria<AppSelect
      :model-value="category"
      @update:model-value="(value) => router.replace({ query: { categoria: String(value) } })"
      ><option value="franchise">Franquias</option>
      <option value="anime">Temporadas</option>
      <option value="character">Personagens</option></AppSelect
    ></label
  ><FieldErrors :error="error" />
  <p v-if="conflict" class="mb-5 text-sm text-danger" role="alert">
    A classificação mudou em outra sessão. Recarregue antes de mover novamente.<AppButton
      @click="
        run(async () => {
          const current = await scale.refetch();
          if (current.error) throw current.error;
          const collection = await items.refetch();
          if (collection.error) throw collection.error;
        })
      "
      >Recarregar classificação</AppButton
    >
  </p>
  <AsyncState
    :loading="scale.isPending.value || items.isPending.value"
    :error="scale.error.value || items.error.value"
    @retry="
      scale.refetch();
      items.refetch();
    "
    ><div class="flex flex-col gap-3">
      <section
        v-for="group in groups"
        :key="group.tier.id"
        class="grid min-w-0 grid-cols-[5rem_minmax(0,1fr)] overflow-hidden rounded-xl border border-line"
      >
        <h2
          class="flex items-center justify-center bg-selected p-3 text-xl font-bold wrap-anywhere text-accent"
        >
          {{ group.tier.name }}
        </h2>
        <ol class="flex min-h-32 flex-wrap gap-4 p-4">
          <li v-for="(item, index) in group.items" :key="item.id" class="w-24 min-w-0">
            <CoverImage class="h-32 w-24" :title="item.title" :src="item.image" />
            <p class="mt-2 line-clamp-2 text-xs">{{ item.title }}</p>
            <div class="mt-2 flex gap-1">
              <AppButton
                size="sm"
                :aria-label="`Mover ${item.title} antes`"
                :disabled="busy || conflict || index === 0 || !canWrite()"
                @click="reorder(group.items, index, -1)"
                >←</AppButton
              ><AppButton
                size="sm"
                :aria-label="`Mover ${item.title} depois`"
                :disabled="busy || conflict || index === group.items.length - 1 || !canWrite()"
                @click="reorder(group.items, index, 1)"
                >→</AppButton
              >
            </div>
          </li>
          <li v-if="!group.items.length" class="self-center text-sm text-muted">
            Nenhuma entrada nesta faixa.
          </li>
        </ol>
      </section>
      <section v-if="unassigned.length" class="rounded-xl border border-line p-5">
        <h2 class="mb-4 font-bold">Sem tier</h2>
        <ul class="flex flex-wrap gap-4">
          <li v-for="item in unassigned" :key="item.id" class="w-24">
            <CoverImage class="h-32 w-24" :title="item.title" :src="item.image" />
            <p class="mt-2 text-xs">{{ item.title }}</p>
          </li>
        </ul>
      </section>
    </div></AsyncState
  ><ConfirmDialog
    v-if="editing && scale.data.value"
    title="Configurar tiers"
    @close="editing = false"
    ><TierSettingsEditor
      :key="category"
      :category="category"
      :scale="scale.data.value"
      @saved="editing = false"
  /></ConfirmDialog>
</template>
