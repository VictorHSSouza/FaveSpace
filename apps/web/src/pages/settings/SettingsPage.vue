<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { settingsSections } from '@/components/settings/sections';
import AppIcon from '@/components/ui/AppIcon.vue';

const route = useRoute();
const router = useRouter();
const section = computed(() => settingsSections.find((item) => item.name === route.name));

// No computador o menu fica ao lado, então /configuracoes já abre a primeira seção.
// No celular, /configuracoes é a lista, e cada seção tem o caminho de volta.
const media = window.matchMedia('(min-width: 64rem)');
const wide = ref(media.matches);
const onResize = (event: MediaQueryListEvent) => (wide.value = event.matches);
media.addEventListener('change', onResize);
onBeforeUnmount(() => media.removeEventListener('change', onResize));
watch(
  [() => route.name, wide],
  () => {
    if (route.name === 'settings' && wide.value)
      void router.replace({ name: settingsSections[0]!.name });
  },
  { immediate: true },
);
</script>

<template>
  <section class="page-x py-8 md:py-10">
    <h1 class="text-2xl font-bold text-ink-strong md:text-3xl" :class="section && 'max-lg:sr-only'">
      Configurações
    </h1>

    <div class="grid lg:mt-8 lg:grid-cols-[14rem_minmax(0,1fr)] lg:gap-12">
      <nav
        aria-label="Seções das configurações"
        class="self-start max-lg:mt-4 lg:sticky lg:top-24"
        :class="section && 'max-lg:hidden'"
      >
        <ul class="flex flex-col max-lg:divide-y max-lg:divide-line lg:gap-1">
          <li v-for="item in settingsSections" :key="item.name">
            <RouterLink
              :to="{ name: item.name }"
              class="flex items-center gap-4 rounded-md focus-ring transition-colors hover:bg-hover max-lg:py-4 lg:border-s-3 lg:border-transparent lg:px-3.5 lg:py-2.5 lg:aria-[current=page]:border-brand-strong lg:aria-[current=page]:bg-hover lg:aria-[current=page]:font-bold"
            >
              <AppIcon :name="item.icon" class="size-5 shrink-0 text-muted lg:hidden" />
              <span class="min-w-0 flex-1">
                <span class="block max-lg:font-semibold">{{ item.label }}</span>
                <span class="block text-sm text-muted lg:hidden">{{ item.hint }}</span>
              </span>
              <AppIcon name="chevronRight" class="size-4 shrink-0 text-muted lg:hidden" />
            </RouterLink>
          </li>
        </ul>
      </nav>

      <div v-if="section" class="max-w-3xl min-w-0">
        <RouterLink
          :to="{ name: 'settings' }"
          class="tap inline-flex items-center gap-1 text-sm font-semibold text-accent hover:underline lg:hidden"
        >
          <AppIcon name="chevronLeft" class="size-4" />
          Configurações
        </RouterLink>
        <h2 class="text-2xl font-bold text-ink-strong max-lg:mt-5 lg:text-xl">
          {{ section.label }}
        </h2>
        <RouterView />
      </div>
    </div>
  </section>
</template>
