<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { catalogApi } from '@/api';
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

<!-- Discreto de propósito: só o que o menu lateral não tem e o crédito obrigatório do catálogo. -->
<template>
  <footer
    class="flex flex-wrap items-center gap-x-6 gap-y-2 border-t border-line page-x pt-4 pb-[calc(1rem+env(safe-area-inset-bottom))] text-xs text-muted"
  >
    <p>&copy; {{ year }} FaveSpace</p>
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
    <nav class="flex flex-wrap gap-x-6 gap-y-2 sm:ms-auto" aria-label="Rodapé">
      <RouterLink
        v-for="link in links"
        :key="link.to"
        :to="link.to"
        class="tap transition-colors hover:text-accent"
      >
        {{ link.label }}
      </RouterLink>
    </nav>
  </footer>
</template>
