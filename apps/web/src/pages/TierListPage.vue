<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { characterApi, libraryApi, tierApi, tierShareApi } from '@/api';
import type {
  SavedTierTemplate,
  Tier,
  TierCategory,
  TierScaleRow,
  TierSetting,
  TierShare,
} from '@/api/types';
import { useAsync } from '@/composables/useAsync';
import { useOwner } from '@/composables/useOwner';
import { useTierDrag, type DropTarget } from '@/composables/useTierDrag';
import { useConfirm } from '@/composables/useConfirm';
import { useToast } from '@/composables/useToast';
import {
  formatScore,
  isLastTier,
  originTitle,
  readableInk,
  tierHex,
  workTitle,
} from '@/lib/format';
import { errorMessage } from '@/lib/http';
import { characterRoute, entryView, seasonRoute } from '@/lib/library';
import {
  MAX_TIERS,
  applyTemplate,
  draftFromTiers,
  moveTier,
  scalePayload,
  tierLabelSize,
  type TierDraft,
  type TierItem,
  type TierTemplate,
} from '@/lib/tiers';
import AppTabs from '@/components/ui/AppTabs.vue';
import AsyncState from '@/components/ui/AsyncState.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import CoverImage from '@/components/ui/CoverImage.vue';
import IconButton from '@/components/ui/IconButton.vue';
import PageHero from '@/components/ui/PageHero.vue';
import CopyTemplateDialog from '@/components/tier/CopyTemplateDialog.vue';
import EditTierDialog from '@/components/tier/EditTierDialog.vue';
import MoveItemDialog from '@/components/tier/MoveItemDialog.vue';
import ShareTierDialog from '@/components/tier/ShareTierDialog.vue';
import ShareButton from '@/components/share/ShareButton.vue';
import ShareDialog from '@/components/share/ShareDialog.vue';
import { useSession } from '@/composables/useSession';
import TemplatesDialog from '@/components/tier/TemplatesDialog.vue';
import TierItems from '@/components/tier/TierItems.vue';

/** Sem `id`: a minha tier list, editável. Com `id`: a de outra pessoa (só leitura). */
const props = defineProps<{ id?: string }>();
const { ownerId, isMe, name, canView, owner } = useOwner(() => props.id);
// Compartilhar via chat: a tier list é de quem estou vendo (eu, quando é a minha).
const { user: viewer, isVerified } = useSession();
const tierOwnerId = computed(() => ownerId.value ?? viewer.value?.id);
const { confirm } = useConfirm();
const toast = useToast();

type Tab = 'animes' | 'seasons' | 'characters';
const tabs = [
  { value: 'animes' as const, label: 'Animes' },
  { value: 'seasons' as const, label: 'Temporadas' },
  { value: 'characters' as const, label: 'Personagens' },
];
const queries: Record<Tab, string | undefined> = {
  animes: undefined,
  seasons: 'temporadas',
  characters: 'personagens',
};
const categories: Record<Tab, TierCategory> = {
  animes: 'franchise',
  seasons: 'anime',
  characters: 'character',
};
const nouns: Record<Tab, string> = {
  animes: 'animes',
  seasons: 'temporadas',
  characters: 'personagens',
};
const route = useRoute();
const router = useRouter();
const tab = computed<Tab>({
  get: () => tabs.find(({ value }) => queries[value] === route.query.aba)?.value ?? 'animes',
  set: (value) => void router.replace({ query: queries[value] ? { aba: queries[value] } : {} }),
});

async function loadItems(
  which: Tab,
  signal?: AbortSignal,
): Promise<{ items: TierItem[]; tiers: Tier[] }> {
  const query = { sort: 'tier', order: 'asc' } as const;
  // Animes e temporadas vêm no formato enxuto: a tier list não usa resenhas nem histórico.
  const slim = { ...query, view: 'tier' } as const;
  const common = (entry: { tier?: Tier | null; tier_mode?: string }) => ({
    tierId: entry.tier?.id ?? null,
    pinned: entry.tier_mode === 'manual',
  });
  if (which === 'characters') {
    const entries = await characterApi.all(query, signal, ownerId.value);
    return {
      tiers: entries.flatMap((entry) => entry.tier ?? []),
      items: entries.map((entry) => ({
        ...common(entry),
        id: entry.id,
        title: [entry.character.name, originTitle(entry.character)].filter(Boolean).join(' · '),
        image: entry.character.image,
        score: entry.score,
        to: characterRoute(entry.character_id, ownerId.value),
      })),
    };
  }
  if (which === 'seasons') {
    const entries = await libraryApi.allSeasons(slim, signal, ownerId.value);
    return {
      tiers: entries.flatMap((entry) => entry.tier ?? []),
      items: entries.map((entry) => ({
        ...common(entry),
        id: entry.id,
        title: workTitle(entry.anime),
        image: entry.anime.image,
        score: entry.score,
        to: seasonRoute(entry.franchise_list_id, entry.id, ownerId.value),
      })),
    };
  }
  const entries = await libraryApi.all(slim, signal, ownerId.value);
  return {
    tiers: entries.flatMap((entry) => entry.tier ?? []),
    items: entries.map((entry) => ({
      ...entryView(entry, { userId: ownerId.value }),
      ...common(entry),
    })),
  };
}

// As faixas configuradas só podem ser lidas por quem é dono; para outra pessoa, elas vêm das
// próprias entradas (cada uma traz o seu tier).
async function loadBoard(signal?: AbortSignal) {
  if (!canView.value) return null;
  const which = tab.value;
  const [settings, loaded] = await Promise.all([
    isMe.value ? tierApi.settings(categories[which], signal) : Promise.resolve(null),
    loadItems(which, signal),
  ]);
  const tiers = new Map((settings?.tiers ?? loaded.tiers).map((tier) => [tier.id, tier]));
  return {
    tab: which,
    revision: settings?.revision ?? 0,
    tiers: [...tiers.values()].sort((a, b) => a.rank - b.rank),
    items: loaded.items,
  };
}
const board = useAsync(loadBoard, { watch: [tab, ownerId, canView] });
const tiers = computed(() => board.data.value?.tiers ?? []);

// Itens na ordem da tela: mudam na hora ao arrastar, antes da resposta da API.
const items = ref<TierItem[]>([]);
// Ordem própria ligada ou desligada na tela antes da resposta (por id do tier).
const customOrder = ref(new Map<number, boolean>());
watch(board.data, (loaded) => {
  items.value = loaded?.items ?? [];
  customOrder.value = new Map();
});
const setCustom = (tierId: number, custom: boolean) =>
  (customOrder.value = new Map(customOrder.value).set(tierId, custom));

const rows = computed(() =>
  tiers.value.map((tier) => ({
    key: String(tier.id),
    name: tier.name,
    color: tierHex(tier.rank, tier.color, isLastTier(tier)),
    hint: `nota ≥ ${formatScore(tier.minimum_score)}`,
    // Sem ordem própria, os itens seguem a nota (maior primeiro).
    custom: customOrder.value.get(tier.id) ?? !!tier.custom_order,
    items: items.value.filter((item) => item.tierId === tier.id),
  })),
);
const visibleRows = computed(() => rows.value.filter((row) => isMe.value || row.items.length));
const loose = computed(() => items.value.filter((item) => item.tierId === null));

// Cada mudança espera a anterior terminar, porque a API confere a revisão da escala. A tela só é
// recarregada (sem o "Carregando") quando a fila esvazia, para não desfazer o que ainda vai.
let queue = Promise.resolve();
let waiting = 0;
let stale = false;
function enqueue(action: (category: TierCategory, revision: number) => Promise<TierSetting>) {
  const state = board.data.value;
  if (!state) return queue;
  waiting++;
  queue = queue.then(async () => {
    // Um recarregamento pode ter trocado o estado desde que a mudança entrou na fila.
    const current = board.data.value?.tab === state.tab ? board.data.value : state;
    try {
      current.revision = (await action(categories[state.tab], current.revision)).revision;
    } catch (error) {
      toast.error(errorMessage(error));
      stale = true;
    }
    waiting--;
    if (!stale || waiting) return;
    stale = false;
    if (tab.value !== state.tab) return;
    try {
      const fresh = await loadBoard();
      if (fresh?.tab === tab.value) board.data.value = fresh;
    } catch (error) {
      toast.error(errorMessage(error));
    }
  });
  return queue;
}

function place(id: number, { tier, before }: DropTarget) {
  const item = items.value.find((other) => other.id === id);
  if (!item) return;
  if (tier === 'none') {
    if (item.pinned) unpin(item);
    else if (item.tierId !== null)
      toast.info('Este item está no tier da nota dele. Para deixá-lo sem tier, apague a nota.');
    return;
  }
  const tierId = Number(tier);
  const moved = tierId !== item.tierId;
  const rest = items.value.filter((other) => other.id !== id);
  const at = before === null ? -1 : rest.findIndex((other) => other.id === before);
  rest.splice(at < 0 ? rest.length : at, 0, { ...item, tierId, pinned: item.pinned || moved });
  items.value = rest;
  setCustom(tierId, true);
  void enqueue((category, revision) =>
    tierApi.place(category, id, {
      expected_revision: revision,
      before_id: before,
      ...(moved && { tier_id: tierId }),
    }),
  );
}
/** "Ordenar por nota": maior nota primeiro; empatando, o que entrou antes na biblioteca. */
function sortByScore(tierId: number) {
  const inTier = items.value
    .filter((item) => item.tierId === tierId)
    .sort((a, b) => (b.score ?? -1) - (a.score ?? -1) || a.id - b.id);
  let next = 0;
  items.value = items.value.map((item) => (item.tierId === tierId ? inTier[next++] : item));
  setCustom(tierId, false);
  stale = true;
  void enqueue((category) => tierApi.sortByScore(category, tierId));
}
function unpin(item: TierItem) {
  stale = true;
  void enqueue((category, revision) =>
    tierApi.place(category, item.id, {
      expected_revision: revision,
      before_id: null,
      tier_mode: 'automatic',
    }),
  );
}
const drag = useTierDrag(place);
const { target, pointer } = drag;
const carried = computed(() => items.value.find((item) => item.id === drag.dragging.value));
const moving = ref<TierItem | null>(null);

// Edição da escala: cada mudança é salva na hora.
const editing = ref<{ index: number; add?: boolean } | null>(null);
const savingScale = ref(false);
async function saveScale(draft: TierDraft[]) {
  if (savingScale.value) return;
  savingScale.value = true;
  stale = true;
  await enqueue((category, revision) =>
    tierApi.save(category, {
      expected_revision: revision,
      release_pinned: true,
      tiers: scalePayload(draft),
    }),
  );
  savingScale.value = false;
  editing.value = null;
}
const currentDraft = () => draftFromTiers(tiers.value);
const pinnedIn = (index: number) =>
  items.value.filter((item) => item.pinned && item.tierId === tiers.value[index]?.id).length;
async function useTemplate(template: TierTemplate) {
  const ok = await confirm({
    title: 'Trocar os tiers?',
    message: `Os seus tiers atuais dão lugar aos do modelo “${template.label}”.`,
    action: 'Trocar',
  });
  if (!ok) return;
  showTemplates.value = false;
  void saveScale(applyTemplate(currentDraft(), template));
}

// Modelos salvos pela pessoa (valem para as três abas).
const templates = useAsync((signal) => tierApi.templates(signal));
const savedTemplates = computed(() => templates.data.value ?? []);
const showTemplates = ref(false);
function onTemplateSaved(template: SavedTierTemplate, action?: { label: string; run: () => void }) {
  const others = savedTemplates.value.filter(({ id }) => id !== template.id);
  templates.data.value = [...others, template].sort((a, b) => a.id - b.id);
  toast.success(`Modelo “${template.name}” salvo.`, action);
}
async function removeTemplate(template: SavedTierTemplate) {
  const ok = await confirm({
    title: 'Apagar modelo?',
    message: `O modelo “${template.name}” será apagado. A sua tier list não muda.`,
    action: 'Apagar',
    danger: true,
  });
  if (!ok) return;
  try {
    await tierApi.removeTemplate(template.id);
    templates.data.value = savedTemplates.value.filter(({ id }) => id !== template.id);
  } catch (error) {
    toast.error(errorMessage(error));
  }
}

// Na tier list de outra pessoa: copiar os tiers dela para os meus modelos.
const copying = ref<TierScaleRow[] | null>(null);
const loadingCopy = ref(false);
async function openCopy() {
  if (!ownerId.value) return;
  const which = tab.value;
  loadingCopy.value = true;
  try {
    const scale = await tierApi.ofUser(ownerId.value, categories[which]);
    if (which === tab.value) copying.value = scale;
  } catch (error) {
    toast.error(errorMessage(error));
  } finally {
    loadingCopy.value = false;
  }
}
function onTemplateCopied(template: SavedTierTemplate) {
  const { aba } = route.query;
  copying.value = null;
  onTemplateSaved(template, {
    label: 'Ver minha tier list',
    run: () => void router.push({ name: 'tiers', query: { aba } }),
  });
}

// Link público da tier list (só a minha): o que está publicado e o diálogo para publicar.
// Temporadas não têm link público.
const shares = useAsync(
  (signal) => (isMe.value ? tierShareApi.mine(signal) : Promise.resolve([])),
  {
    watch: [isMe],
  },
);
// Temporadas não têm link público: a janela só mostra a imagem para baixar.
const shareCategory = computed<TierShare['category'] | null>(() =>
  tab.value === 'seasons' ? null : tab.value === 'characters' ? 'character' : 'franchise',
);
const changedShares = ref(new Map<TierShare['category'], TierShare | null>());
const currentShare = computed(() => {
  const category = shareCategory.value;
  if (!category) return null;
  return changedShares.value.has(category)
    ? changedShares.value.get(category)
    : (shares.data.value?.find((share) => share.category === category) ?? null);
});
function onShareChanged(share: TierShare | null) {
  const category = shareCategory.value;
  if (category) changedShares.value = new Map(changedShares.value).set(category, share);
}
const sharing = ref(false);
const sharingInChat = ref(false);
function shareInChat() {
  sharing.value = false;
  sharingInChat.value = true;
}
const headings: Record<Tab, string> = {
  animes: 'Animes',
  seasons: 'Temporadas',
  characters: 'Personagens',
};
// A imagem (para o link e para baixar) segue a tela: mesmos tiers, cores e ordem.
const shareBoard = computed(() => ({
  heading: `Minha tier list · ${headings[tab.value]}`,
  tiers: tiers.value,
  items: items.value.map((item) => ({
    id: item.id,
    title: item.title,
    image: item.image,
    tierId: item.tierId,
  })),
}));

const emptyText = computed(() =>
  isMe.value
    ? `Você ainda não tem ${nouns[tab.value]} na sua lista.`
    : `${name.value} ainda não tem ${nouns[tab.value]} na tier list.`,
);
</script>

<template>
  <section class="flex flex-col divide-y divide-line page-x py-12 md:py-16">
    <PageHero
      :eyebrow="isMe ? 'Tier List' : `Tier list de ${name}`"
      :title="isMe ? 'Do S ao F, sem medo.' : `O ranking de ${name}.`"
      :subtitle="
        isMe
          ? 'Tudo começa no tier da nota que você deu. Arraste para mudar de tier e clique no nome de um tier para editá-lo.'
          : 'Só aparece o que essa pessoa deixou visível para você.'
      "
    >
      <template #actions>
        <BaseButton v-if="isMe" icon="share" :disabled="!items.length" @click="sharing = true">
          Compartilhar
        </BaseButton>
        <ShareButton
          v-if="!isMe && tierOwnerId && canView && items.length"
          :attachment="{ type: 'tiers', kind: categories[tab], id: tierOwnerId }"
          :item-name="`Tier list de ${name}`"
        />
        <BaseButton
          v-if="isMe"
          :to="tab === 'characters' ? '/personagens' : '/biblioteca'"
          icon="list"
          variant="outline"
        >
          {{ tab === 'characters' ? 'Ver meus personagens' : 'Voltar à biblioteca' }}
        </BaseButton>
        <BaseButton
          v-if="!isMe && canView"
          icon="bookmark"
          :loading="loadingCopy"
          @click="openCopy"
        >
          Copiar modelo
        </BaseButton>
        <BaseButton
          v-if="!isMe"
          :to="{ name: 'profile', params: { id: ownerId } }"
          icon="user"
          variant="outline"
        >
          Ver perfil
        </BaseButton>
      </template>
    </PageHero>

    <div class="flex flex-col gap-8 py-8">
      <AppTabs v-model="tab" :tabs="tabs" />

      <p v-if="!isMe && owner.data.value && !canView" class="text-muted">
        Este perfil é privado. Siga {{ name }} para ver a tier list.
      </p>
      <div v-else :id="`panel-${tab}`" role="tabpanel" :aria-labelledby="`tab-${tab}`">
        <AsyncState
          :loading="board.loading.value || (!isMe && owner.loading.value)"
          :error="board.error.value"
          :empty="!isMe && !items.length"
          :empty-text="emptyText"
          @retry="board.reload"
        >
          <div class="flex flex-col gap-6">
            <ol class="flex flex-col gap-1" aria-label="Tiers">
              <li
                v-for="(row, index) in visibleRows"
                :key="row.key"
                :data-tier="isMe ? row.key : undefined"
                class="grid grid-cols-[4.5rem_minmax(0,1fr)_auto] overflow-hidden rounded-lg border border-line transition-colors sm:grid-cols-[7rem_minmax(0,1fr)_auto]"
                :class="target?.tier === row.key ? 'bg-brand/20' : 'bg-hover/40'"
              >
                <component
                  :is="isMe ? 'button' : 'div'"
                  :type="isMe ? 'button' : undefined"
                  class="flex flex-col items-center justify-center gap-1 p-2 text-center"
                  :class="{ 'focus-ring -outline-offset-4 hover:brightness-110': isMe }"
                  :style="{ background: row.color, color: readableInk(row.color) }"
                  :title="isMe ? 'Editar este tier' : undefined"
                  :disabled="isMe ? savingScale : undefined"
                  @click="isMe && (editing = { index })"
                >
                  <span
                    class="max-w-full leading-tight font-black"
                    :class="tierLabelSize(row.name)"
                  >
                    {{ row.name }}
                  </span>
                  <span class="text-[10px] sm:text-xs">{{ row.hint }}</span>
                </component>
                <TierItems
                  :items="row.items"
                  :label="row.name"
                  :drag="isMe ? drag : undefined"
                  @options="moving = $event"
                />
                <div
                  v-if="isMe"
                  class="flex flex-col items-center justify-center border-s border-line bg-canvas"
                >
                  <IconButton
                    icon="chevronUp"
                    :label="`Subir ${row.name}`"
                    class="disabled:opacity-30"
                    :disabled="index === 0 || savingScale"
                    @click="saveScale(moveTier(currentDraft(), index, -1))"
                  />
                  <IconButton
                    icon="pencil"
                    :label="`Editar ${row.name}`"
                    :disabled="savingScale"
                    @click="editing = { index }"
                  />
                  <IconButton
                    v-if="row.custom"
                    icon="sortDown"
                    :label="`Ordenar ${row.name} por nota`"
                    :disabled="savingScale"
                    @click="sortByScore(Number(row.key))"
                  />
                  <IconButton
                    icon="chevronDown"
                    :label="`Descer ${row.name}`"
                    class="disabled:opacity-30"
                    :disabled="index === rows.length - 1 || savingScale"
                    @click="saveScale(moveTier(currentDraft(), index, 1))"
                  />
                </div>
              </li>
            </ol>

            <div v-if="isMe" class="flex flex-wrap items-center gap-2">
              <BaseButton
                variant="outline"
                size="sm"
                icon="plus"
                :disabled="savingScale || rows.length >= MAX_TIERS"
                @click="editing = { index: rows.length, add: true }"
              >
                Novo tier
              </BaseButton>
              <BaseButton
                variant="outline"
                size="sm"
                icon="bookmark"
                :disabled="!tiers.length"
                @click="showTemplates = true"
              >
                Modelos
              </BaseButton>
            </div>

            <section
              v-if="isMe || loose.length"
              :data-tier="isMe ? 'none' : undefined"
              class="flex flex-col gap-2"
            >
              <h2 class="font-semibold text-ink-strong">Sem tier</h2>
              <p v-if="isMe" class="text-sm text-muted">
                {{
                  items.length
                    ? 'O que ainda não tem nota fica aqui até você arrastar para um tier.'
                    : emptyText
                }}
              </p>
              <TierItems
                :items="loose"
                label="Sem tier"
                :drag="isMe ? drag : undefined"
                class="rounded-lg border border-dashed border-line transition-colors"
                :class="{ 'bg-brand/20': target?.tier === 'none' }"
                @options="moving = $event"
              />
            </section>
          </div>
        </AsyncState>
      </div>
    </div>
    <template v-if="isMe">
      <!-- O item que está sendo levado acompanha o mouse ou o dedo. -->
      <Teleport to="body">
        <CoverImage
          v-if="carried"
          :src="carried.image"
          :alt="carried.title"
          class="pointer-events-none fixed top-0 left-0 z-50 aspect-2/3 w-16 rounded-md border-2 border-brand-strong text-xs opacity-90 shadow-xl sm:w-20"
          :style="{
            transform: `translate(${pointer.x}px, ${pointer.y}px) translate(-50%, -60%) rotate(3deg)`,
          }"
          aria-hidden="true"
        />
      </Teleport>
      <EditTierDialog
        :target="editing"
        :tiers="tiers"
        :pinned="pinnedIn"
        :saving="savingScale"
        @save="saveScale"
        @close="editing = null"
      />
      <TemplatesDialog
        :open="showTemplates"
        :draft="currentDraft()"
        :saved="savedTemplates"
        :loading="templates.loading.value"
        :error="templates.error.value"
        :busy="savingScale"
        @use="useTemplate"
        @remove="removeTemplate"
        @saved="onTemplateSaved"
        @retry="templates.reload"
        @close="showTemplates = false"
      />
      <MoveItemDialog
        :item="moving"
        :rows="rows"
        @move="(id, tier) => place(id, { tier, before: null })"
        @unpin="unpin"
        @close="moving = null"
      />
      <ShareTierDialog
        :open="sharing"
        :category="shareCategory"
        :board="shareBoard"
        :share="currentShare"
        :filename="`favespace-tierlist-${nouns[tab]}.png`"
        :can-chat="isVerified"
        @changed="onShareChanged"
        @chat="shareInChat"
        @close="sharing = false"
      />
      <ShareDialog
        v-if="tierOwnerId"
        :open="sharingInChat"
        chat-only
        :attachment="{ type: 'tiers', kind: categories[tab], id: tierOwnerId }"
        item-name="Sua tier list"
        @close="sharingInChat = false"
      />
    </template>
    <CopyTemplateDialog
      v-else
      :tiers="copying"
      :owner="name"
      :saved="savedTemplates"
      :disabled="!templates.data.value"
      @saved="onTemplateCopied"
      @close="copying = null"
    />
  </section>
</template>
