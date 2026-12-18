<script setup lang="ts">
import { computed } from 'vue';
import { useLegal } from '@/composables/useLegal';
import { useSession } from '@/composables/useSession';
import { formatDate } from '@/lib/format';
import { isDark, toggleTheme } from '@/lib/theme';
import AppIcon from '@/components/ui/AppIcon.vue';
import IconButton from '@/components/ui/IconButton.vue';
import BrandLogo from '@/components/layout/BrandLogo.vue';

defineProps<{ title: string }>();
const legal = useLegal();
const { isAuthenticated } = useSession();
const updated = computed(() => (legal.value ? formatDate(legal.value.updated_at, 'long') : ''));
</script>

<!-- Termos e Privacidade: abertos sem login, num texto corrido fácil de ler. -->
<template>
  <div class="min-h-dvh surface-gradient">
    <header
      class="mx-auto flex max-w-3xl items-center justify-between px-5 pt-[calc(1.25rem+env(safe-area-inset-top))] pb-4"
    >
      <RouterLink :to="isAuthenticated ? '/' : '/entrar'" class="rounded-lg focus-ring">
        <BrandLogo class="text-xl" />
      </RouterLink>
      <IconButton
        icon="sun"
        :label="isDark ? 'Usar tema claro' : 'Usar tema escuro'"
        @click="toggleTheme"
      >
        <AppIcon :name="isDark ? 'moon' : 'sun'" />
      </IconButton>
    </header>
    <main class="mx-auto max-w-3xl px-5 pb-16">
      <article
        class="legal flex flex-col gap-6 rounded-3xl border-2 border-line bg-canvas p-6 sm:p-10"
      >
        <div class="flex flex-col gap-2">
          <h1 class="text-3xl font-bold text-ink-strong">{{ title }}</h1>
          <p v-if="legal" class="text-sm text-muted">
            Atualizado em {{ updated }} · {{ legal.responsible }}
          </p>
        </div>
        <slot :legal="legal" />
      </article>
      <nav class="mt-6 flex flex-wrap gap-6 text-sm text-muted" aria-label="Documentos">
        <RouterLink :to="{ name: 'legal-terms' }" class="tap hover:text-accent"
          >Termos de uso</RouterLink
        >
        <RouterLink :to="{ name: 'legal-privacy' }" class="tap hover:text-accent">
          Política de privacidade
        </RouterLink>
      </nav>
    </main>
  </div>
</template>

<style scoped>
.legal :deep(h2) {
  margin-top: 0.5rem;
  font-size: 1.25rem;
  font-weight: 700;
  color: var(--color-ink-strong);
}
.legal :deep(p),
.legal :deep(li) {
  line-height: 1.7;
}
.legal :deep(ul) {
  display: flex;
  flex-direction: column;
  gap: 0.35rem;
  padding-left: 1.25rem;
  list-style: disc;
}
.legal :deep(a) {
  color: var(--color-accent);
  text-decoration: underline;
  text-underline-offset: 3px;
}
</style>
