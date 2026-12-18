<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { useRouter } from 'vue-router';
import type { ChallengePick } from '@/api/types';
import { useToast } from '@/composables/useToast';
import { errorMessage } from '@/lib/http';
import {
  type TopFormat,
  downloadBlob,
  renderTopImage,
  shareBlob,
  topFilename,
} from '@/lib/challengeExport';
import AppDialog from '@/components/ui/AppDialog.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import ShareLinks from '@/components/share/ShareLinks.vue';

const props = defineProps<{
  open: boolean;
  slug: string;
  title: string;
  picks: ChallengePick[];
  caption?: string | null;
  author: string;
}>();
const emit = defineEmits<{ close: [] }>();
const toast = useToast();
const router = useRouter();
// O link é o do desafio: quem recebe monta o próprio Top.
const url = computed(
  () =>
    new URL(
      router.resolve({ name: 'challenge', params: { slug: props.slug } }).href,
      window.location.origin,
    ).href,
);

const formats: { value: TopFormat; label: string; hint: string }[] = [
  { value: 'feed', label: 'Feed', hint: '4:5 · 1080×1350' },
  { value: 'story', label: 'Stories', hint: '9:16 · 1080×1920' },
];
const format = ref<TopFormat>('feed');
const blob = ref<Blob>();
const preview = ref('');
const rendering = ref(false);
const error = ref('');
const canShare = typeof navigator !== 'undefined' && !!navigator.canShare;

// Gera a imagem ao abrir e a cada troca de formato; a prévia é a própria imagem final.
let controller: AbortController | undefined;
async function render() {
  controller?.abort();
  const current = (controller = new AbortController());
  rendering.value = true;
  error.value = '';
  try {
    const result = await renderTopImage(
      {
        title: props.title,
        picks: props.picks,
        caption: props.caption,
        author: props.author,
        format: format.value,
      },
      current.signal,
    );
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
  () => [props.open, format.value] as const,
  ([open]) => {
    if (open) void render();
  },
);
onBeforeUnmount(() => {
  controller?.abort();
  if (preview.value) URL.revokeObjectURL(preview.value);
});

function download() {
  if (!blob.value) return;
  downloadBlob(blob.value, topFilename(props.slug, format.value));
  toast.success('Imagem baixada. É só postar!');
}
async function share() {
  if (!blob.value) return;
  try {
    const shared = await shareBlob(
      blob.value,
      topFilename(props.slug, format.value),
      `Meu Top · ${props.title} — e o seu? #FaveSpace`,
    );
    if (!shared) download();
  } catch (reason) {
    toast.error(errorMessage(reason));
  }
}
</script>

<!-- Prévia da imagem do Top em formato de feed ou stories, com baixar e compartilhar. -->
<template>
  <AppDialog :open="open" title="Compartilhar meu Top" :eyebrow="title" @close="emit('close')">
    <div class="flex flex-col gap-5">
      <div role="radiogroup" aria-label="Formato" class="grid grid-cols-2 gap-2">
        <label
          v-for="option in formats"
          :key="option.value"
          class="flex cursor-pointer flex-col rounded-xl border-2 border-line px-3 py-2 text-sm hover:bg-hover has-checked:border-brand-strong has-checked:bg-brand/10"
        >
          <span class="flex items-center gap-2 font-semibold">
            <input v-model="format" type="radio" :value="option.value" class="accent-brand-600" />
            {{ option.label }}
          </span>
          <span class="text-xs text-muted">{{ option.hint }}</span>
        </label>
      </div>

      <div
        class="flex items-center justify-center overflow-hidden rounded-xl bg-black/80 p-3"
        :class="format === 'story' ? 'h-[26rem]' : 'h-[22rem]'"
      >
        <p v-if="error" class="text-sm text-red-300">{{ error }}</p>
        <img
          v-else-if="preview"
          :src="preview"
          alt="Prévia da imagem do seu Top"
          class="max-h-full max-w-full rounded-md object-contain shadow-xl transition-opacity"
          :class="rendering && 'opacity-50'"
        />
        <p v-else class="text-sm text-gray-300">Montando a imagem…</p>
      </div>

      <div class="flex flex-wrap justify-end gap-2">
        <BaseButton variant="ghost" @click="emit('close')">Fechar</BaseButton>
        <BaseButton
          icon="download"
          :variant="canShare ? 'outline' : 'primary'"
          :disabled="!blob || rendering"
          @click="download"
        >
          Baixar imagem
        </BaseButton>
        <BaseButton v-if="canShare" icon="share" :disabled="!blob || rendering" @click="share">
          Compartilhar imagem
        </BaseButton>
      </div>

      <div class="border-t border-line pt-5">
        <ShareLinks
          :url="url"
          :text="`Fiz meu Top em “${title}” no FaveSpace. E o seu?`"
          label="Link do desafio"
        />
        <p class="mt-3 text-xs text-muted">
          O link leva ao desafio, não ao seu Top, e pede login para votar.
        </p>
      </div>
    </div>
  </AppDialog>
</template>
