<script setup lang="ts">
import { Search } from 'lucide-vue-next';
import AppButton from '../../components/ui/AppButton.vue';
import AppInput from '../../components/ui/AppInput.vue';
import AppSelect from '../../components/ui/AppSelect.vue';
import FormField from '../../components/ui/FormField.vue';

defineProps<{ options: { value: string; label: string }[]; active: boolean }>();
const search = defineModel<string>('search', { required: true });
const status = defineModel<string>('status', { required: true });
defineEmits<{ clear: []; submit: [] }>();
</script>

<template>
  <form
    class="grid grid-cols-[minmax(0,1fr)_auto] items-end gap-3 py-4 @[540px]/library:grid-cols-[minmax(0,1fr)_180px_auto]"
    role="search"
    aria-label="Pesquisar na minha lista"
    @submit.prevent="$emit('submit')"
  >
    <FormField
      v-slot="{ control }"
      label="Pesquisar"
      class="col-span-2 @[540px]/library:col-span-1"
    >
      <div class="relative">
        <Search
          class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted"
          aria-hidden="true"
        />
        <AppInput
          v-bind="control"
          v-model="search"
          type="search"
          placeholder="Buscar por título"
          class="pl-10"
        />
      </div>
    </FormField>
    <FormField
      v-slot="{ control }"
      label="Filtrar por status"
      :class="{ 'col-span-2 @[540px]/library:col-span-1': !active }"
    >
      <AppSelect v-bind="control" v-model="status">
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
      class="min-h-10"
      @click="$emit('clear')"
    >
      Limpar filtros
    </AppButton>
  </form>
</template>
