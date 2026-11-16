<script setup lang="ts">
import type { Visibility } from '../../types/api';
import { visibilityLabels } from '../../lib/format';
import { computed } from 'vue';
import { useOwnProfile, allowedAudiences } from '../../features/profiles/privacy';
defineProps<{ label?: string; disabled?: boolean }>();
const model = defineModel<Visibility>({ required: true });
const profile = useOwnProfile();
const options = computed(() => allowedAudiences(profile.data.value?.visibility));
const invalid = computed(() => options.value.length > 0 && !options.value.includes(model.value));
</script>
<template>
  <label
    >{{ label || 'Audiência'
    }}<select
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
      </option></select
    ><small v-if="invalid" class="danger">Escolha uma audiência permitida pelo perfil atual.</small
    ><small v-if="profile.error.value" role="status"
      >Não foi possível carregar a privacidade.
      <button type="button" class="text-button" @click="profile.refetch()">
        Tentar novamente
      </button></small
    ></label
  >
</template>
