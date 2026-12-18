<script setup lang="ts">
import { computed, ref } from 'vue';
import { achievementApi } from '@/api';
import type { Achievement } from '@/api/types';
import { useAsync } from '@/composables/useAsync';
import { formatDate } from '@/lib/format';
import AppIcon from '@/components/ui/AppIcon.vue';
import { icons, type IconName } from '@/components/ui/icons';

const props = defineProps<{ userId: number; isMe: boolean }>();

const achievements = useAsync((signal) => achievementApi.list(props.userId, signal), {
  watch: [() => props.userId],
});
const items = computed(() => achievements.data.value?.data ?? []);
const earned = computed(() => items.value.filter((item) => item.earned_at));
// Fechado mostra as ganhas e, no próprio perfil, a próxima mais perto de sair.
const expanded = ref(false);
const next = computed(() =>
  props.isMe
    ? items.value
        .filter((item) => !item.earned_at && item.progress != null)
        .sort((a, b) => b.progress! / b.target - a.progress! / a.target)[0]
    : undefined,
);
const shown = computed(() =>
  expanded.value ? items.value : [...earned.value, ...(next.value ? [next.value] : [])],
);
// A trilha "Primeiros passos" vem separada das metas maiores.
const groups = computed(() =>
  [
    { key: 'first_steps', title: 'Primeiros passos' },
    { key: 'goals', title: 'Metas' },
  ]
    .map((group) => ({ ...group, items: shown.value.filter((item) => item.group === group.key) }))
    .filter((group) => group.items.length),
);
const icon = (item: Achievement): IconName =>
  item.icon in icons ? (item.icon as IconName) : 'trophy';
const percent = (item: Achievement) =>
  Math.round(((item.progress ?? 0) / Math.max(1, item.target)) * 100);
</script>

<!-- Selos de conquista do perfil: os ganhos coloridos; os outros com o progresso. -->
<template>
  <section
    v-if="items.length && (earned.length || isMe)"
    id="conquistas"
    class="flex scroll-mt-24 flex-col gap-4"
  >
    <header class="flex flex-wrap items-baseline justify-between gap-3">
      <h2 class="text-xl font-bold">
        Conquistas
        <span class="ms-1 text-base font-normal text-muted tabular-nums">
          {{ achievements.data.value?.meta.earned }}/{{ achievements.data.value?.meta.total }}
        </span>
      </h2>
      <button
        v-if="(isMe && items.length > shown.length) || expanded"
        type="button"
        class="tap text-sm text-muted hover:text-accent"
        @click="expanded = !expanded"
      >
        {{ expanded ? 'Mostrar só as ganhas' : 'Ver todas' }}
      </button>
    </header>
    <div v-for="group in groups" :key="group.key" class="flex flex-col gap-3">
      <h3 v-if="groups.length > 1" class="text-sm font-bold text-muted">{{ group.title }}</h3>
      <ul class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3 2xl:grid-cols-4">
        <li
          v-for="item in group.items"
          :key="item.key"
          class="flex items-center gap-3 rounded-xl border-2 p-3"
          :class="
            item.earned_at ? 'border-brand-strong/50 bg-brand/10' : 'border-dashed border-line'
          "
          :title="item.earned_at ? `Ganha em ${formatDate(item.earned_at, 'long')}` : undefined"
        >
          <span
            class="grid size-11 shrink-0 place-items-center rounded-full"
            :class="item.earned_at ? 'bg-brand text-on-brand' : 'bg-hover text-muted'"
          >
            <AppIcon :name="icon(item)" class="size-5" />
          </span>
          <div class="min-w-0 flex-1">
            <p class="text-sm leading-tight font-bold" :class="{ 'text-muted': !item.earned_at }">
              {{ item.name }}
            </p>
            <p class="line-clamp-2 text-xs text-muted">{{ item.description }}</p>
            <div
              v-if="!item.earned_at && item.progress != null"
              class="mt-1.5 flex items-center gap-2"
            >
              <div class="h-1.5 flex-1 overflow-hidden rounded-full bg-hover" aria-hidden="true">
                <div
                  class="h-full rounded-full bg-brand-strong"
                  :style="{ width: `${percent(item)}%` }"
                />
              </div>
              <span class="text-[10px] text-muted tabular-nums">
                {{ item.progress }}/{{ item.target }}
              </span>
            </div>
          </div>
        </li>
      </ul>
    </div>
  </section>
</template>
