<script setup lang="ts">
import { computed } from 'vue';
import { isDark, loginStyle, toggleTheme } from '@/lib/theme';
import { loginArt } from '@/lib/loginArt';
import AppIcon from '@/components/ui/AppIcon.vue';
import IconButton from '@/components/ui/IconButton.vue';
import BrandLogo from './BrandLogo.vue';

defineProps<{ title: string; subtitle: string }>();

/** Painel lateral e mosaico: a ilustração ao lado do formulário (em cima, no celular). */
const side = computed(() => loginStyle.value === 'split' || loginStyle.value === 'mosaic');
const art = computed(() => (loginStyle.value === 'minimal' ? null : loginArt[loginStyle.value]));
</script>

<!--
  Moldura das telas sem login (entrar, criar conta, recuperar senha). A minimalista é um cartão no
  meio da tela, com órbitas e estrelas da marca ao fundo. Em avaliação (etapa I), mais três com
  ilustração: painel lateral, tela inteira e mosaico, escolhidas em Configurações → Aplicativo.
-->
<template>
  <div
    class="relative isolate flex min-h-dvh flex-col overflow-hidden surface-gradient"
    :class="{ 'lg:flex-row': side, 'dark text-ink': loginStyle === 'mosaic' }"
    :data-login-style="loginStyle"
  >
    <!-- Ilustração: atrás de tudo na tela inteira; ao lado (ou em cima) nas outras. -->
    <template v-if="art">
      <div
        v-if="side"
        class="relative h-52 shrink-0 overflow-hidden sm:h-72 lg:order-2 lg:h-auto lg:flex-1"
        :class="{ 'lg:m-4 lg:rounded-3xl': loginStyle === 'mosaic' }"
        aria-hidden="true"
      >
        <img
          :src="art"
          alt=""
          class="absolute inset-0 size-full object-cover"
          :class="loginStyle === 'split' ? 'object-[50%_30%]' : 'object-top'"
        />
      </div>
      <div v-else class="absolute inset-0 -z-10" aria-hidden="true">
        <img :src="art" alt="" class="size-full object-cover object-[25%_center]" />
        <div
          class="absolute inset-0 bg-linear-to-t from-black/70 via-black/30 to-black/10 lg:bg-linear-to-l lg:from-black/60 lg:via-black/20 lg:to-transparent"
        />
      </div>
    </template>
    <div v-else class="pointer-events-none absolute inset-0 -z-10" aria-hidden="true">
      <svg
        class="absolute top-1/2 left-1/2 h-[46rem] w-[120rem] max-w-none -translate-x-1/2 -translate-y-1/2 text-brand-strong/30 dark:text-brand/20"
        viewBox="0 0 1200 460"
        fill="none"
      >
        <ellipse
          cx="600"
          cy="230"
          rx="560"
          ry="150"
          transform="rotate(-12 600 230)"
          stroke="currentColor"
          stroke-width="2"
        />
        <ellipse
          cx="600"
          cy="230"
          rx="430"
          ry="205"
          transform="rotate(9 600 230)"
          stroke="currentColor"
          stroke-width="1"
          opacity="0.6"
          class="text-social"
        />
      </svg>
      <span class="sparkle sparkle-social top-[18%] left-[12%] size-10" />
      <span class="sparkle right-[14%] bottom-[16%] size-8" />
      <span class="sparkle top-[12%] right-[24%] hidden size-4 sm:block" />
      <div class="absolute -right-32 -bottom-32 size-96 rounded-full bg-brand/25 blur-3xl" />
    </div>

    <div
      class="flex flex-1 flex-col"
      :class="{
        'lg:w-[44%] lg:max-w-2xl lg:flex-none': side,
        'surface-gradient': loginStyle === 'mosaic',
      }"
    >
      <header
        class="flex justify-end p-4 pt-[calc(1rem+env(safe-area-inset-top))]"
        :class="{
          'dark text-ink': loginStyle === 'immersive',
          // Painel lateral e mosaico: o botão fica sobre a ilustração.
          'dark absolute end-0 top-0 z-10 text-ink lg:end-2 lg:top-2': side,
        }"
      >
        <IconButton
          icon="sun"
          :label="isDark ? 'Usar tema claro' : 'Usar tema escuro'"
          :class="{ 'bg-black/40 backdrop-blur-sm': side }"
          @click="toggleTheme"
        >
          <AppIcon :name="isDark ? 'moon' : 'sun'" />
        </IconButton>
      </header>

      <main
        class="flex flex-1 items-center justify-center px-4 pb-12 sm:px-8"
        :class="{
          'lg:justify-end lg:pe-[8vw]': loginStyle === 'immersive',
          'pt-8 lg:pt-12': side,
        }"
      >
        <div
          class="flex w-full max-w-md animate-fade-in flex-col gap-7"
          :class="
            side
              ? 'py-2 sm:py-4'
              : [
                  'rounded-3xl p-6 shadow-2xl shadow-black/10 sm:p-10',
                  loginStyle === 'immersive'
                    ? 'dark border border-white/15 bg-canvas/70 text-ink backdrop-blur-md'
                    : 'border-2 border-line bg-canvas/90 backdrop-blur-sm',
                ]
          "
        >
          <div
            class="flex flex-col gap-5"
            :class="side ? 'items-start text-start' : 'items-center text-center'"
          >
            <BrandLogo class="text-2xl" />
            <div class="flex flex-col gap-2">
              <h1 class="text-2xl font-bold text-ink-strong md:text-3xl">{{ title }}</h1>
              <p class="text-sm text-muted">{{ subtitle }}</p>
            </div>
          </div>
          <slot />
        </div>
      </main>
    </div>
  </div>
</template>

<style scoped>
/* Estrela de quatro pontas, a mesma do "✦" dos títulos. */
.sparkle {
  position: absolute;
  background: var(--color-brand-strong);
  opacity: 0.7;
  clip-path: polygon(50% 0, 61% 39%, 100% 50%, 61% 61%, 50% 100%, 39% 61%, 0 50%, 39% 39%);
}
/* A estrela maior é violeta, como uma das órbitas. */
.sparkle-social {
  background: var(--color-social);
}
</style>
