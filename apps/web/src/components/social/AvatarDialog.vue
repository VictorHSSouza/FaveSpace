<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { avatarApi } from '@/api';
import { useAction } from '@/composables/useAsync';
import { useSession } from '@/composables/useSession';
import {
  ACCEPTED_TYPES,
  MAX_SOURCE_BYTES,
  MAX_ZOOM,
  centeredCrop,
  clampCrop,
  renderAvatar,
  scaleFor,
  zoomAround,
  type CropState,
} from '@/lib/avatarCrop';
import AppDialog from '@/components/ui/AppDialog.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import FormAlert from '@/components/ui/FormAlert.vue';
import UserAvatar from '@/components/ui/UserAvatar.vue';

const props = defineProps<{ open: boolean; name: string; current?: string | null }>();
const emit = defineEmits<{ close: []; changed: [avatar: string | null] }>();

/** Lado da moldura de recorte, em px de tela. */
const FRAME = 288;

const session = useSession();
const input = ref<HTMLInputElement>();
const picked = ref<{ url: string; image: HTMLImageElement }>();
const crop = ref<CropState>({ x: 0, y: 0, zoom: 1 });
const problem = ref('');

const size = computed(() => {
  const image = picked.value?.image;
  return image ? { width: image.naturalWidth, height: image.naturalHeight } : undefined;
});
const imageStyle = computed(() => {
  if (!size.value) return {};
  const scale = scaleFor(size.value.width, size.value.height, FRAME, crop.value.zoom);
  return {
    width: `${size.value.width * scale}px`,
    transform: `translate(${crop.value.x}px, ${crop.value.y}px)`,
  };
});

function release() {
  if (picked.value) URL.revokeObjectURL(picked.value.url);
  picked.value = undefined;
}
watch(
  () => props.open,
  (open) => {
    if (open) return;
    release();
    problem.value = '';
  },
);
onBeforeUnmount(release);

/** Lê a foto escolhida, sem enviar nada ainda: primeiro a pessoa ajusta o recorte. */
async function choose(event: Event) {
  const file = (event.target as HTMLInputElement).files?.[0];
  (event.target as HTMLInputElement).value = '';
  if (!file) return;
  problem.value = '';
  if (!ACCEPTED_TYPES.includes(file.type)) {
    problem.value = 'Escolha uma foto em JPG, PNG ou WebP.';
    return;
  }
  if (file.size > MAX_SOURCE_BYTES) {
    problem.value = 'A foto passa de 8 MB. Escolha uma menor.';
    return;
  }
  const url = URL.createObjectURL(file);
  const image = new Image();
  image.src = url;
  try {
    await image.decode();
  } catch {
    URL.revokeObjectURL(url);
    problem.value = 'Não deu para abrir essa foto. Tente outra.';
    return;
  }
  release();
  picked.value = { url, image };
  crop.value = centeredCrop(image.naturalWidth, image.naturalHeight, FRAME);
}

function move(dx: number, dy: number) {
  if (!size.value) return;
  const { width, height } = size.value;
  crop.value = clampCrop(
    { ...crop.value, x: crop.value.x + dx, y: crop.value.y + dy },
    width,
    height,
    FRAME,
  );
}
function zoomTo(zoom: number) {
  if (!size.value) return;
  crop.value = zoomAround(crop.value, zoom, size.value.width, size.value.height, FRAME);
}

// Arrastar com mouse, dedo ou caneta.
let last: { x: number; y: number } | undefined;
function grab(event: PointerEvent) {
  (event.currentTarget as HTMLElement).setPointerCapture(event.pointerId);
  last = { x: event.clientX, y: event.clientY };
}
function drag(event: PointerEvent) {
  if (!last) return;
  move(event.clientX - last.x, event.clientY - last.y);
  last = { x: event.clientX, y: event.clientY };
}
const drop = () => (last = undefined);
function wheel(event: WheelEvent) {
  zoomTo(crop.value.zoom * (event.deltaY < 0 ? 1.1 : 1 / 1.1));
}
// Teclado: setas movem, + e - mudam o zoom.
function key(event: KeyboardEvent) {
  const step = event.shiftKey ? 40 : 10;
  const moves: Record<string, [number, number]> = {
    ArrowLeft: [step, 0],
    ArrowRight: [-step, 0],
    ArrowUp: [0, step],
    ArrowDown: [0, -step],
  };
  if (moves[event.key]) move(...moves[event.key]!);
  else if (event.key === '+' || event.key === '=') zoomTo(crop.value.zoom + 0.2);
  else if (event.key === '-') zoomTo(crop.value.zoom - 0.2);
  else return;
  event.preventDefault();
}

function finish(avatar: string | null) {
  if (session.user.value) session.user.value = { ...session.user.value, avatar };
  emit('changed', avatar);
  emit('close');
}
const save = useAction(async () => {
  if (!picked.value || !size.value) return;
  const blob = await renderAvatar(
    picked.value.image,
    crop.value,
    size.value.width,
    size.value.height,
    FRAME,
  );
  finish(await avatarApi.upload(blob));
});
const remove = useAction(async () => {
  await avatarApi.remove();
  finish(null);
});
</script>

<!-- Trocar a foto: escolher no aparelho, ajustar o recorte quadrado e salvar; ou remover. -->
<template>
  <AppDialog :open="open" title="Foto de perfil" eyebrow="Seu perfil" @close="emit('close')">
    <div class="flex flex-col items-center gap-5">
      <template v-if="picked">
        <div
          class="relative cursor-grab touch-none overflow-hidden rounded-3xl border-2 border-gray-900 bg-hover focus-ring active:cursor-grabbing"
          :style="{ width: `${FRAME}px`, height: `${FRAME}px` }"
          tabindex="0"
          role="img"
          aria-label="Recorte da foto. Arraste ou use as setas para mover, e + ou - para o zoom."
          @pointerdown="grab"
          @pointermove="drag"
          @pointerup="drop"
          @pointercancel="drop"
          @wheel.prevent="wheel"
          @keydown="key"
        >
          <img
            :src="picked.url"
            alt=""
            draggable="false"
            class="pointer-events-none absolute top-0 left-0 max-w-none origin-top-left select-none"
            :style="imageStyle"
          />
        </div>
        <label class="flex w-full max-w-72 items-center gap-3 text-sm text-muted">
          Zoom
          <input
            type="range"
            min="1"
            :max="MAX_ZOOM"
            step="0.01"
            :value="crop.zoom"
            class="flex-1 accent-brand-500"
            @input="zoomTo(Number(($event.target as HTMLInputElement).value))"
          />
        </label>
        <p class="text-center text-sm text-muted">Arraste a foto para escolher o que aparece.</p>
      </template>
      <template v-else>
        <UserAvatar :name="name" :src="current" size="lg" />
        <p class="text-center text-sm text-muted">
          JPG, PNG ou WebP de até 8 MB. Depois de escolher, você ajusta o recorte.
        </p>
      </template>

      <FormAlert v-if="problem || save.error.value || remove.error.value" class="w-full">
        {{ problem || save.error.value || remove.error.value }}
      </FormAlert>

      <input
        ref="input"
        type="file"
        :accept="ACCEPTED_TYPES.join(',')"
        class="sr-only"
        tabindex="-1"
        aria-label="Escolher foto"
        @change="choose"
      />
    </div>

    <template #footer>
      <div class="flex flex-wrap items-center justify-between gap-2">
        <BaseButton
          v-if="current && !picked"
          variant="ghost"
          :loading="remove.pending.value"
          @click="remove.run"
        >
          Remover foto
        </BaseButton>
        <span v-else />
        <div class="flex flex-wrap gap-2">
          <BaseButton variant="outline" @click="input?.click()">
            {{ picked ? 'Escolher outra' : 'Escolher foto' }}
          </BaseButton>
          <BaseButton v-if="picked" :loading="save.pending.value" @click="save.run">
            Salvar foto
          </BaseButton>
        </div>
      </div>
    </template>
  </AppDialog>
</template>
