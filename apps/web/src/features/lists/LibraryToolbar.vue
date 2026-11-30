<script setup lang="ts">
import { Search } from 'lucide-vue-next';
import AppButton from '../../components/ui/AppButton.vue';
import AppInput from '../../components/ui/AppInput.vue';
import AppSelect from '../../components/ui/AppSelect.vue';
import FormField from '../../components/ui/FormField.vue';

defineProps<{ options: { value: string; label: string }[]; active: boolean; error?: unknown }>();
const search = defineModel<string>('search', { required: true });
const status = defineModel<string>('status', { required: true });
defineEmits<{ clear: []; submit: [] }>();
</script>

<template>
  <form
    class="grid grid-cols-[minmax(0,1fr)_auto] items-end gap-2 py-3 @[540px]/library:grid-cols-[minmax(0,1fr)_180px_auto]"
    role="search"
    aria-label="Pesquisar na minha lista"
    @submit.prevent="$emit('submit')"
  >
    <FormField
      v-slot="{ control }"
      label="Pesquisar"
      name="q"
      :error="error"
      class="col-span-2 @[540px]/library:col-span-1 [&>label]:text-[11px]"
    >
      <div class="relative">
        <Search
          class="pointer-events-none absolute top-1/2 left-2.5 size-3.5 -translate-y-1/2 text-muted"
          aria-hidden="true"
        />
        <AppInput
          v-bind="control"
          v-model="search"
          type="search"
          maxlength="255"
          placeholder="Buscar por título"
          class="h-8 py-1 pl-8 text-xs pointer-coarse:min-h-touch pointer-coarse:text-touch"
        />
      </div>
    </FormField>
    <FormField
      v-slot="{ control }"
      label="Filtrar por status"
      name="status_id"
      :error="error"
      class="[&>label]:text-[11px]"
      :class="{ 'col-span-2 @[540px]/library:col-span-1': !active }"
    >
      <AppSelect
        v-bind="control"
        v-model="status"
        class="h-8 py-1 text-xs pointer-coarse:min-h-touch pointer-coarse:text-touch"
      >
        <option value="">Todos os status</option>
        <option v-for="option in options" :key="option.value" :value="option.value">
          {{ option.label }}
        </option>
      </AppSelect>
    </FormField>
    <AppButton
      v-if="active"
      type="button"
      variant="ghost"
      size="sm"
      class="h-8 min-h-0 px-2.5 py-1 text-[11px] pointer-coarse:min-h-touch"
      @click="$emit('clear')"
    >
      Limpar filtros
    </AppButton>
  </form>
</template>
