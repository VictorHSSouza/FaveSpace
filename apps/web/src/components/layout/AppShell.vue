<script setup lang="ts">
import SideNav from './SideNav.vue';
import TopBar from './TopBar.vue';
import SiteFooter from './SiteFooter.vue';
import VerifyBanner from './VerifyBanner.vue';
</script>

<template>
  <a
    href="#conteudo"
    class="sr-only z-[60] rounded-md bg-brand px-4 py-2 text-black focus:not-sr-only focus:fixed focus:top-2 focus:left-2"
  >
    Pular para o conteúdo
  </a>
  <div class="flex min-h-dvh">
    <SideNav />
    <div class="flex min-w-0 flex-1 flex-col">
      <TopBar />
      <VerifyBanner />
      <main id="conteudo" class="flex-1">
        <slot />
      </main>
      <SiteFooter />
    </div>
  </div>
</template>
