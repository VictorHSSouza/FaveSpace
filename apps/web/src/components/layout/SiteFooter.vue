<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { catalogApi } from '@/api';
import AppIcon from '@/components/ui/AppIcon.vue';
import BrandLogo from './BrandLogo.vue';
import { footerLinks } from './navigation';
import { useInstall } from '@/composables/useInstall';

// Quem já abriu pelo aplicativo não precisa do convite para instalar.
const { installed } = useInstall();
const links = computed(() =>
  footerLinks.filter((link) => !installed.value || link.icon !== 'download'),
);
const year = new Date().getFullYear();

// Crédito que a fonte do catálogo exige. Os termos do TMDB pedem este aviso, em destaque.
const source = ref<string | null>(null);
onMounted(async () => {
  try {
    source.value = (await catalogApi.source()).source;
  } catch {
    source.value = null;
  }
});
</script>

<template>
  <footer
    class="border-t border-line bg-neutral-50 page-x pt-12 pb-[calc(1.5rem+env(safe-area-inset-bottom))] dark:bg-neutral-950"
  >
    <div class="grid grid-cols-1 gap-10 pb-10 sm:grid-cols-2 lg:grid-cols-[2fr_1fr]">
      <div class="flex flex-col gap-4">
        <BrandLogo class="w-fit text-3xl" />
        <p class="text-sm font-medium">O que você ama fala por você.</p>
        <p class="max-w-sm text-sm text-muted">
          Seu espaço para descobrir, avaliar e compartilhar seus animes e personagens favoritos.
        </p>
      </div>
      <div class="flex flex-col gap-4">
        <h3 class="text-sm font-semibold text-ink-strong">Plataforma</h3>
        <nav class="flex flex-col gap-3 text-sm text-muted">
          <RouterLink
            v-for="link in links"
            :key="link.to"
            :to="link.to"
            class="tap w-fit transition-colors duration-200 hover:text-accent"
          >
            {{ link.label }}
          </RouterLink>
        </nav>
      </div>
    </div>
    <div
      class="flex flex-wrap items-center justify-between gap-4 border-t border-line pt-6 text-xs text-muted"
    >
      <p>&copy; {{ year }} FaveSpace. Todos os direitos reservados.</p>
      <p v-if="source === 'tmdb'" data-testid="catalog-credit">
        Este site usa a API do
        <a
          href="https://www.themoviedb.org/"
          target="_blank"
          rel="noopener"
          class="underline hover:text-accent"
          >TMDB</a
        >, mas não é endossado, certificado nem aprovado pelo TMDB.
      </p>
      <p v-else-if="source === 'mal'" data-testid="catalog-credit">
        Dados de anime:
        <a
          href="https://myanimelist.net/"
          target="_blank"
          rel="noopener"
          class="underline hover:text-accent"
          >MyAnimeList</a
        >.
      </p>
      <p class="flex items-center gap-2">
        <AppIcon name="heart" class="size-4 text-accent" />
        Feito para fãs, por fãs.
      </p>
    </div>
  </footer>
</template>
