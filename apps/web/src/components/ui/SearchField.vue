<script setup lang="ts">
import { ref, watch } from 'vue';
import AppIcon from './AppIcon.vue';

const props = withDefaults(
  /** `quiet`: só uma linha embaixo, sem botão (Enter ou a pausa na digitação buscam). */
  defineProps<{ modelValue: string; placeholder?: string; delay?: number; quiet?: boolean }>(),
  {
    placeholder: 'Pesquisar…',
    delay: 350,
  },
);
const emit = defineEmits<{ 'update:modelValue': [value: string] }>();

/** Valor local com debounce para não disparar uma requisição por tecla. */
const text = ref(props.modelValue);
let timer: ReturnType<typeof setTimeout> | undefined;
watch(text, (value) => {
  clearTimeout(timer);
  timer = setTimeout(() => emit('update:modelValue', value.trim()), props.delay);
});
watch(
  () => props.modelValue,
  (value) => {
    if (value !== text.value.trim()) text.value = value;
  },
);
</script>

<template>
  <form
    role="search"
    class="relative w-full"
    @submit.prevent="emit('update:modelValue', text.trim())"
  >
    <label class="sr-only" for="search-field">{{ placeholder }}</label>
    <AppIcon
      name="search"
      class="pointer-events-none absolute inset-y-0 my-auto size-4 text-muted"
      :class="quiet ? 'start-0' : 'start-3'"
    />
    <input
      id="search-field"
      v-model="text"
      type="search"
      :placeholder="placeholder"
      :class="
        quiet
          ? 'w-full border-b border-line bg-transparent py-2.5 ps-8 text-sm text-ink transition-colors outline-none placeholder:text-muted hover:border-muted focus:border-brand-strong'
          : 'field py-3.5 ps-10 pe-28'
      "
    />
    <button
      v-if="!quiet"
      type="submit"
      class="absolute inset-y-2 end-2 rounded-md bg-brand px-4 text-sm font-medium text-on-brand focus-ring transition-colors hover:bg-brand-hover"
    >
      Pesquisar
    </button>
  </form>
</template>
