<script setup lang="ts">
import { theme, setTheme, type Theme } from '../../lib/theme';
import AppSelect from '../../components/ui/AppSelect.vue';
import FormField from '../../components/ui/FormField.vue';
</script>
<template>
  <section class="max-w-xl py-6">
    <FormField v-slot="{ control }" label="Tema"
      ><AppSelect
        v-bind="control"
        :model-value="theme"
        @update:model-value="(value) => setTheme(value as Theme)"
        ><option value="auto">Automático, conforme o sistema</option>
        <option value="light">Claro</option>
        <option value="dark">Escuro</option></AppSelect
      ></FormField
    >
  </section>
</template>
