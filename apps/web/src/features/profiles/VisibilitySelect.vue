<script setup lang="ts">
import AppButton from '../../components/ui/AppButton.vue';
import AppSelect from '../../components/ui/AppSelect.vue';

import type { Visibility } from '../../types/shared';
import { visibilityLabels } from '../../lib/format';
import { computed } from 'vue';
import { useOwnProfile, allowedAudiences } from './privacy';
defineProps<{ label?: string; disabled?: boolean }>();
const model = defineModel<Visibility>({ required: true });
const profile = useOwnProfile();
const options = computed(() => allowedAudiences(profile.data.value?.visibility));
const invalid = computed(() => options.value.length > 0 && !options.value.includes(model.value));
</script>
<template>
  <label class="flex min-w-0 flex-col gap-1.5 text-sm font-medium"
    >{{ label || 'Audiência'
    }}<AppSelect
      v-model="model"
      :disabled="disabled || !options.length"
      :aria-invalid="invalid || undefined"
      :aria-label="label || 'Audiência'"
    >
      <option v-if="!options.includes(model)" :value="model" disabled>
        {{ visibilityLabels[model] }} — revise a audiência
      </option>
      <option v-for="value in options" :key="value" :value="value">
        {{ visibilityLabels[value] }}
      </option></AppSelect
    ><small v-if="invalid" class="text-danger"
      >Escolha uma audiência permitida pelo perfil atual.</small
    ><small v-if="profile.error.value" role="status"
      >Não foi possível carregar a privacidade.
      <AppButton type="button" @click="profile.refetch()" variant="ghost">
        Tentar novamente
      </AppButton></small
    ></label
  >
</template>
