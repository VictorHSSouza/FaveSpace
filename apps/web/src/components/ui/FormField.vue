<script setup lang="ts">
import { useId } from 'vue';
import { fields } from '../../lib/http';
import { computed } from 'vue';
const props = defineProps<{ label: string; hint?: string; error?: unknown; name?: string }>();
const id = useId();
const errors = computed(() => (props.name ? (fields(props.error)[props.name] ?? []) : []));
const description = computed(
  () =>
    [props.hint && `${id}-hint`, errors.value.length && `${id}-error`].filter(Boolean).join(' ') ||
    undefined,
);
</script>
<template>
  <div class="flex min-w-0 flex-col gap-1.5 text-[13px] font-medium">
    <label :for="id">{{ label }}</label>
    <slot
      :control="{
        id,
        name,
        'aria-describedby': description,
        'aria-invalid': errors.length ? true : undefined,
      }"
    />
    <small v-if="hint" :id="`${id}-hint`" class="text-xs font-normal text-muted">{{ hint }}</small>
    <p
      v-if="errors.length"
      :id="`${id}-error`"
      class="text-xs font-normal text-danger"
      role="alert"
    >
      {{ errors.join(' ') }}
    </p>
  </div>
</template>
