<script setup lang="ts">
import { useInstall } from '@/composables/useInstall';
import { useToast } from '@/composables/useToast';
import { errorMessage } from '@/lib/http';
import { computed } from 'vue';
import { loginArt } from '@/lib/loginArt';
import {
  loginStyle,
  palette,
  setLoginStyle,
  setPalette,
  setTheme,
  theme,
  type LoginStyle,
  type Palette,
  type Theme,
} from '@/lib/theme';
import BaseButton from '@/components/ui/BaseButton.vue';

const { mode, install } = useInstall();
const toast = useToast();

async function start() {
  try {
    if (await install()) toast.success('FaveSpace instalado. Procure o ícone no seu aparelho.');
  } catch (reason) {
    toast.error(errorMessage(reason));
  }
}

const themes: { value: Theme; label: string }[] = [
  { value: 'light', label: 'Claro' },
  { value: 'dark', label: 'Escuro' },
  { value: 'system', label: 'Igual ao aparelho' },
];

const palettes: { value: Palette; label: string; swatch: string }[] = [
  { value: 'lime', label: 'Verde-lima', swatch: 'bg-lime-300' },
  { value: 'purple', label: 'Roxo', swatch: 'bg-[#8a47e7]' },
];

// As miniaturas acompanham a cor da marca escolhida acima.
const loginStyles = computed(() => {
  const art = loginArt[palette.value];
  return [
    { value: 'minimal', label: 'Minimalista', hint: 'A de hoje, sem ilustração.', art: null },
    { value: 'split', label: 'Painel lateral', hint: 'A ilustração ao lado.', art: art.split },
    { value: 'immersive', label: 'Tela inteira', hint: 'O cenário ao fundo.', art: art.immersive },
    { value: 'mosaic', label: 'Mosaico', hint: 'Várias cenas lado a lado.', art: art.mosaic },
  ] satisfies { value: LoginStyle; label: string; hint: string; art: string | null }[];
});

const iosSteps = [
  'Abra este site no Safari.',
  'Toque no botão Compartilhar, o quadrado com uma seta para cima.',
  'Escolha “Adicionar à Tela de Início” e confirme em “Adicionar”.',
  'Abra pelo ícone novo e entre com a sua conta uma vez.',
];
</script>

<template>
  <div class="flex flex-col divide-y divide-line">
    <section class="flex flex-col gap-4 py-8">
      <h3 class="text-lg font-bold">Tema</h3>
      <fieldset class="grid gap-3 sm:grid-cols-3">
        <legend class="sr-only">Tema do site neste aparelho</legend>
        <label
          v-for="option in themes"
          :key="option.value"
          class="flex cursor-pointer items-center gap-3 rounded-xl border-2 border-line p-4 transition-colors hover:bg-hover has-checked:border-brand-strong has-checked:bg-brand/10 has-focus-visible:ring-2 has-focus-visible:ring-brand-strong"
        >
          <input
            type="radio"
            name="theme"
            class="accent-brand-600"
            :value="option.value"
            :checked="theme === option.value"
            @change="setTheme(option.value)"
          />
          <span class="font-semibold">{{ option.label }}</span>
        </label>
      </fieldset>
      <p class="text-sm text-muted">Vale só para este aparelho.</p>
    </section>

    <!-- Em avaliação (etapa 7): comparar a cor de hoje com a roxa da referência. -->
    <section class="flex flex-col gap-4 py-8">
      <h3 class="text-lg font-bold">Cor da marca</h3>
      <fieldset class="grid gap-3 sm:grid-cols-3">
        <legend class="sr-only">Cor da marca neste aparelho</legend>
        <label
          v-for="option in palettes"
          :key="option.value"
          class="flex cursor-pointer items-center gap-3 rounded-xl border-2 border-line p-4 transition-colors hover:bg-hover has-checked:border-brand-strong has-checked:bg-brand/10 has-focus-visible:ring-2 has-focus-visible:ring-brand-strong"
        >
          <input
            type="radio"
            name="palette"
            class="accent-brand-600"
            :value="option.value"
            :checked="palette === option.value"
            @change="setPalette(option.value)"
          />
          <span class="size-5 shrink-0 rounded-full" :class="option.swatch" aria-hidden="true" />
          <span class="font-semibold">{{ option.label }}</span>
        </label>
      </fieldset>
      <p class="text-sm text-muted">
        Em teste, para comparar as duas cores. Vale só para este aparelho.
      </p>
    </section>

    <!-- Em avaliação (etapa I): comparar a tela de entrada de hoje com as três ilustradas. -->
    <section class="flex flex-col gap-4 py-8">
      <h3 class="text-lg font-bold">Tela de entrada</h3>
      <fieldset class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <legend class="sr-only">Tela de entrada neste aparelho</legend>
        <label
          v-for="option in loginStyles"
          :key="option.value"
          class="flex cursor-pointer flex-col overflow-hidden rounded-xl border-2 border-line transition-colors hover:bg-hover has-checked:border-brand-strong has-checked:bg-brand/10 has-focus-visible:ring-2 has-focus-visible:ring-brand-strong"
        >
          <img
            v-if="option.art"
            :src="option.art"
            alt=""
            loading="lazy"
            class="aspect-video w-full object-cover"
          />
          <span v-else class="grid aspect-video w-full place-items-center surface-gradient">
            <span class="h-3/5 w-2/5 rounded-lg border-2 border-line bg-canvas/90" />
          </span>
          <span class="flex items-start gap-3 p-4">
            <input
              type="radio"
              name="login-style"
              class="mt-1 accent-brand-600"
              :value="option.value"
              :checked="loginStyle === option.value"
              @change="setLoginStyle(option.value)"
            />
            <span class="flex flex-col">
              <span class="font-semibold">{{ option.label }}</span>
              <span class="text-sm text-muted">{{ option.hint }}</span>
            </span>
          </span>
        </label>
      </fieldset>
      <p class="text-sm text-muted">
        Em teste, para comparar. Aparece quando você sai da conta e vale só para este aparelho.
      </p>
    </section>

    <section class="flex flex-col items-start gap-4 py-8" aria-live="polite">
      <h3 class="text-lg font-bold">Instalar o aplicativo</h3>
      <p class="text-muted">
        Abra o FaveSpace pelo ícone, em tela cheia. É o mesmo site, sempre na última versão, e quase
        não ocupa espaço.
      </p>
      <p v-if="mode === 'installed'" class="text-muted">
        Pronto: você já está usando o aplicativo neste aparelho.
      </p>
      <template v-else-if="mode === 'prompt'">
        <p class="text-muted">O navegador pede uma confirmação e coloca o ícone no aparelho.</p>
        <BaseButton icon="download" @click="start">Instalar aplicativo</BaseButton>
      </template>
      <template v-else-if="mode === 'ios'">
        <p class="text-muted">No iPhone e no iPad, a instalação é feita pelo Safari:</p>
        <ol class="flex list-decimal flex-col gap-2 ps-5">
          <li v-for="step in iosSteps" :key="step">{{ step }}</li>
        </ol>
      </template>
      <p v-else-if="mode === 'insecure'" class="text-muted">
        Este endereço não usa HTTPS, e os navegadores só instalam sites seguros.
      </p>
      <p v-else class="text-muted">
        Procure “Instalar” ou “Adicionar à tela inicial” no menu do navegador. Se você já instalou,
        abra pelo ícone. Nem todo navegador de computador tem essa opção; o Chrome e o Edge têm.
      </p>
    </section>
  </div>
</template>
