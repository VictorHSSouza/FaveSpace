<script setup lang="ts">
import { ref } from 'vue';
import { localFields } from '@/lib/completion';

/**
 * "Terminei em": o dia e, se a pessoa quiser, a hora. "Hoje" preenche os dois com o momento
 * atual; escolher o dia de hoje no calendário também traz a hora, que dá para trocar ou apagar.
 */
defineProps<{ id: string; enabled: boolean; min?: string; error?: string }>();
const day = defineModel<string>('day', { required: true });
const time = defineModel<string>('time', { required: true });

const today = () => localFields(new Date()).day;
/** A hora veio de escolher hoje: trocar para outro dia a apaga. */
const suggested = ref(false);

function useNow() {
  const now = localFields(new Date());
  day.value = now.day;
  time.value = now.time;
  suggested.value = true;
}

function onDayChange() {
  if (day.value === today()) {
    if (!time.value) useNow();
  } else if (!day.value || suggested.value) {
    time.value = '';
    suggested.value = false;
  }
}
</script>

<template>
  <div class="flex flex-col gap-2">
    <div class="flex items-baseline justify-between gap-3">
      <label :for="id" class="text-sm text-muted">Terminei em</label>
      <button
        v-if="enabled"
        type="button"
        class="-my-1 rounded px-1 py-1 text-sm font-semibold text-accent focus-ring hover:underline"
        aria-label="Terminei hoje, agora"
        @click="useNow"
      >
        Hoje
      </button>
    </div>
    <div class="flex gap-3">
      <input
        :id="id"
        v-model="day"
        type="date"
        :min="min || undefined"
        :max="today()"
        :disabled="!enabled"
        :aria-describedby="`${id}-hint`"
        class="field-quiet min-w-0 flex-1 disabled:cursor-not-allowed disabled:opacity-50"
        @change="onDayChange"
      />
      <input
        :id="`${id}-time`"
        v-model="time"
        type="time"
        aria-label="Hora em que terminei (opcional)"
        :disabled="!enabled || !day"
        class="field-quiet w-24 shrink-0 disabled:cursor-not-allowed disabled:opacity-50"
        @input="suggested = false"
      />
    </div>
    <p v-if="enabled && error" class="text-xs text-red-600 dark:text-red-400">{{ error }}</p>
    <p :id="`${id}-hint`" class="text-xs text-muted">
      {{ enabled ? 'A hora é opcional e só você vê.' : 'Disponível com o status Completo.' }}
    </p>
  </div>
</template>
