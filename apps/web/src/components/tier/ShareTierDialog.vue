<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { tierShareApi } from '@/api';
import type { TierShare } from '@/api/types';
import { useToast } from '@/composables/useToast';
import { formatDate, plural } from '@/lib/format';
import { errorMessage } from '@/lib/http';
import { type TierBoard, renderTierBoard, saveImage } from '@/lib/tierExport';
import AppDialog from '@/components/ui/AppDialog.vue';
import BaseButton from '@/components/ui/BaseButton.vue';

const props = defineProps<{
  open: boolean;
  /** Sem categoria (temporadas): não há link público, só a imagem para baixar. */
  category: TierShare['category'] | null;
  board: TierBoard;
  /** Nome do arquivo ao baixar a imagem. */
  filename: string;
  /** Link já publicado para essa categoria (se houver). */
  share?: TierShare | null;
}>();
const emit = defineEmits<{ close: []; changed: [share: TierShare | null] }>();
const toast = useToast();

// A imagem é gerada aqui (só com as faixas que têm itens) e mostrada como prévia.
const blob = ref<Blob>();
const preview = ref('');
const rendering = ref(false);
const error = ref('');
let controller: AbortController | undefined;
async function render() {
  controller?.abort();
  const current = (controller = new AbortController());
  rendering.value = true;
  error.value = '';
  try {
    const result = await renderTierBoard(props.board, { compact: true, signal: current.signal });
    if (current !== controller) return;
    blob.value = result;
    if (preview.value) URL.revokeObjectURL(preview.value);
    preview.value = URL.createObjectURL(result);
  } catch (reason) {
    if (!current.signal.aborted) error.value = errorMessage(reason);
  } finally {
    if (current === controller) rendering.value = false;
  }
}
watch(
  () => props.open,
  (open) => {
    if (open) void render();
  },
);
onBeforeUnmount(() => {
  controller?.abort();
  if (preview.value) URL.revokeObjectURL(preview.value);
});

function download() {
  if (!blob.value) return;
  saveImage(blob.value, props.filename);
  toast.success('Sua TierList foi baixada.');
}

const publishing = ref(false);
async function publish() {
  if (!blob.value || !props.category) return;
  publishing.value = true;
  try {
    const share = await tierShareApi.publish(props.category, blob.value);
    emit('changed', share);
    toast.success(
      props.share ? 'Imagem do link atualizada.' : 'Link criado! Já dá para compartilhar.',
    );
  } catch (reason) {
    toast.error(errorMessage(reason));
  } finally {
    publishing.value = false;
  }
}

const removing = ref(false);
async function remove() {
  if (!props.category) return;
  removing.value = true;
  try {
    await tierShareApi.remove(props.category);
    emit('changed', null);
    toast.info('Link desativado. Quem tiver o endereço não vê mais a tier list.');
  } catch (reason) {
    toast.error(errorMessage(reason));
  } finally {
    removing.value = false;
  }
}

async function copy() {
  if (!props.share) return;
  try {
    await navigator.clipboard.writeText(props.share.share_url);
    toast.success('Link copiado.');
  } catch {
    toast.error('Não deu para copiar. Selecione o link e copie à mão.');
  }
}
const canShare = typeof navigator !== 'undefined' && !!navigator.share;
async function shareLink() {
  if (!props.share) return;
  try {
    await navigator.share({
      title: 'Minha tier list no FaveSpace',
      text: 'Do S ao F, sem medo. E a sua?',
      url: props.share.share_url,
    });
  } catch (reason) {
    if ((reason as DOMException).name !== 'AbortError') toast.error(errorMessage(reason));
  }
}

const label = computed(() =>
  props.category === 'character' ? 'personagens' : props.category ? 'animes' : 'temporadas',
);
</script>

<!-- Baixar a imagem da tier list e, com categoria, publicá-la num link público, copiar e desativar. -->
<template>
  <AppDialog
    :open="open"
    :title="`Compartilhar tier list de ${label}`"
    :eyebrow="category ? 'Imagem e link público' : 'Imagem'"
    @close="emit('close')"
  >
    <div class="flex flex-col gap-5">
      <p v-if="!category" class="text-sm text-muted">
        Baixe a imagem para enviar ou postar onde quiser. Temporadas não têm link público.
      </p>
      <p v-else class="text-sm text-muted">
        Qualquer pessoa com o link vê esta imagem, mesmo sem conta, e no WhatsApp ou no X ela
        aparece como prévia. Seus itens privados também entram na imagem; confira antes.
      </p>

      <div class="flex h-64 items-center justify-center overflow-hidden rounded-xl bg-black/80 p-3">
        <p v-if="error" class="text-sm text-red-300">{{ error }}</p>
        <img
          v-else-if="preview"
          :src="preview"
          alt="Prévia da tier list"
          class="max-h-full max-w-full rounded object-contain transition-opacity"
          :class="rendering && 'opacity-50'"
        />
        <p v-else class="text-sm text-gray-300">Montando a imagem…</p>
      </div>

      <div v-if="share" class="flex flex-col gap-2 rounded-xl border-2 border-brand-strong/50 p-3">
        <label for="tier-share-url" class="text-xs font-semibold text-accent">Seu link</label>
        <div class="flex gap-2">
          <input
            id="tier-share-url"
            :value="share.share_url"
            readonly
            class="min-w-0 flex-1 rounded-lg border border-line bg-hover px-3 py-2 text-sm"
            @focus="($event.target as HTMLInputElement).select()"
          />
          <BaseButton size="sm" variant="outline" @click="copy">Copiar</BaseButton>
          <BaseButton v-if="canShare" size="sm" @click="shareLink">Compartilhar</BaseButton>
        </div>
        <p class="text-xs text-muted">
          {{ plural(share.views ?? 0, 'visita', 'visitas') }} · imagem de
          {{ formatDate(share.updated_at) }}.
          <a :href="share.app_url" target="_blank" rel="noopener" class="underline">Abrir</a>
        </p>
      </div>

      <div class="flex flex-wrap justify-end gap-2">
        <BaseButton
          v-if="share"
          variant="danger"
          :loading="removing"
          :disabled="publishing"
          @click="remove"
        >
          Desativar link
        </BaseButton>
        <BaseButton variant="ghost" @click="emit('close')">Fechar</BaseButton>
        <BaseButton
          icon="download"
          :variant="category ? 'outline' : undefined"
          :disabled="!blob || rendering"
          @click="download"
        >
          Baixar imagem
        </BaseButton>
        <BaseButton
          v-if="category"
          icon="sparkles"
          :loading="publishing"
          :disabled="!blob || rendering || removing"
          @click="publish"
        >
          {{ share ? 'Atualizar imagem' : 'Criar link' }}
        </BaseButton>
      </div>
    </div>
  </AppDialog>
</template>
