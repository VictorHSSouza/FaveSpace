<script setup lang="ts">
import { computed, ref } from 'vue';
import { achievementApi } from '@/api';
import { useAsync } from '@/composables/useAsync';
import { firstSteps, firstStepsHidden, type FirstStep } from '@/lib/firstSteps';
import AppDialog from '@/components/ui/AppDialog.vue';
import AppIcon from '@/components/ui/AppIcon.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import MascotImage from '@/components/ui/MascotImage.vue';

const props = defineProps<{ userId: number }>();

const hidden = firstStepsHidden(props.userId);
const achievements = useAsync((signal) => achievementApi.list(props.userId, signal), {
  immediate: !hidden.value,
});
const steps = computed(() => firstSteps(achievements.data.value?.data ?? []));
const done = computed(() => steps.value.filter((step) => step.done).length);
const pending = computed(() => steps.value.some((step) => !step.done));
// "Fazer agora" mostra o passo a passo antes de levar ao lugar certo.
const open = ref<FirstStep>();
const percent = computed(() => Math.round((done.value / Math.max(1, steps.value.length)) * 100));
</script>

<!-- Trilha "Primeiros passos" na tela inicial: some ao completar tudo ou com "Esconder". -->
<template>
  <section
    v-if="!hidden && pending"
    aria-labelledby="first-steps-title"
    class="flex flex-col gap-5 rounded-2xl border-2 border-social-line bg-social-soft p-5 md:p-6"
  >
    <header class="flex items-start gap-3 md:gap-4">
      <MascotImage name="violet" class="size-16 md:size-20" />
      <div class="flex min-w-0 flex-1 flex-col gap-1">
        <p class="text-xs font-bold tracking-[0.2em] text-social-accent">PRIMEIROS PASSOS</p>
        <h2 id="first-steps-title" class="text-xl font-bold">Conheça o FaveSpace</h2>
        <p class="text-sm text-muted">
          Cada passo vira uma conquista no seu perfil. Faltam {{ steps.length - done }}.
        </p>
      </div>
      <button type="button" class="tap text-sm text-muted hover:text-accent" @click="hidden = true">
        Esconder
      </button>
    </header>

    <div class="flex items-center gap-3">
      <div
        class="h-2 flex-1 overflow-hidden rounded-full bg-canvas"
        role="progressbar"
        :aria-valuenow="done"
        aria-valuemin="0"
        :aria-valuemax="steps.length"
        aria-label="Primeiros passos concluídos"
      >
        <div class="h-full rounded-full bg-brand-strong" :style="{ width: `${percent}%` }" />
      </div>
      <span class="text-sm font-bold tabular-nums">{{ done }}/{{ steps.length }}</span>
    </div>

    <ol class="grid gap-2 sm:grid-cols-2 xl:grid-cols-4">
      <li
        v-for="step in steps"
        :key="step.key"
        class="flex items-center gap-3 rounded-xl border-2 bg-canvas p-3"
        :class="step.done ? 'border-transparent' : 'border-line'"
      >
        <span
          class="grid size-8 shrink-0 place-items-center rounded-full"
          :class="step.done ? 'bg-brand text-on-brand' : 'border-2 border-dashed border-line'"
        >
          <AppIcon v-if="step.done" name="check" class="size-4" />
        </span>
        <span class="flex min-w-0 flex-1 flex-col gap-0.5 text-sm">
          <span :class="step.done ? 'text-muted line-through' : 'font-semibold'">
            <span v-if="step.done" class="sr-only">Feito: </span>{{ step.title }}
          </span>
          <button
            v-if="!step.done"
            type="button"
            class="tap self-start text-xs font-bold text-accent hover:underline"
            :aria-label="`Fazer agora: ${step.title}`"
            @click="open = step"
          >
            Fazer agora
          </button>
        </span>
      </li>
    </ol>

    <AppDialog
      :open="!!open"
      :title="open?.title ?? ''"
      eyebrow="Primeiros passos"
      @close="open = undefined"
    >
      <ol v-if="open" class="flex flex-col gap-3">
        <li v-for="(line, index) in open.howTo" :key="index" class="flex gap-3">
          <span
            class="grid size-6 shrink-0 place-items-center rounded-full bg-brand text-xs font-bold text-on-brand"
            aria-hidden="true"
          >
            {{ index + 1 }}
          </span>
          <span class="pt-0.5">{{ line }}</span>
        </li>
      </ol>
      <template #footer>
        <div v-if="open" class="flex flex-wrap justify-end gap-2">
          <BaseButton variant="ghost" @click="open = undefined">Agora não</BaseButton>
          <BaseButton :to="open.to">{{ open.go }}</BaseButton>
        </div>
      </template>
    </AppDialog>
  </section>
</template>
