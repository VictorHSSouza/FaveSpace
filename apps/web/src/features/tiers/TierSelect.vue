<script setup lang="ts">
import { computed } from 'vue';
import type { TierCategory } from './types';
import { useTierScale } from './queries';
import FormField from '../../components/ui/FormField.vue';
import AppSelect from '../../components/ui/AppSelect.vue';
import AsyncState from '../../components/ui/AsyncState.vue';
const props = defineProps<{ category: TierCategory; error?: unknown }>();
const mode = defineModel<'automatic' | 'manual' | undefined>('mode', { required: true });
const tier = defineModel<number | null | undefined>('tier', { required: true });
const scale = useTierScale(computed(() => props.category));
function chooseMode(value: string | number | null | undefined) {
  mode.value = value === 'manual' ? 'manual' : 'automatic';
  if (mode.value === 'automatic') tier.value = null;
}
</script>
<template>
  <div class="grid gap-4 sm:grid-cols-2">
    <FormField v-slot="{ control }" label="Classificação" name="tier_mode" :error="error"
      ><AppSelect v-bind="control" :model-value="mode" @update:model-value="chooseMode"
        ><option value="automatic">Automática pela nota</option>
        <option value="manual">Tier manual</option></AppSelect
      ></FormField
    ><FormField
      v-if="mode === 'manual'"
      v-slot="{ control }"
      label="Tier pessoal"
      name="tier_id"
      :error="error"
      ><AppSelect v-bind="control" v-model="tier" :disabled="!scale.data.value"
        ><option :value="null">Escolha um tier</option>
        <option v-for="item in scale.data.value?.tiers" :key="item.id" :value="item.id">
          {{ item.name }}
        </option></AppSelect
      ></FormField
    ><AsyncState v-if="scale.error.value" :error="scale.error.value" @retry="scale.refetch()" />
  </div>
</template>
