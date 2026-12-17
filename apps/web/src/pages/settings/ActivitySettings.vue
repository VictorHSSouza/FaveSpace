<script setup lang="ts">
import { computed } from 'vue';
import { recapApi } from '@/api';
import { useAsync } from '@/composables/useAsync';
import { recapYears, weekStart } from '@/lib/recap';
import AsyncState from '@/components/ui/AsyncState.vue';
import BaseButton from '@/components/ui/BaseButton.vue';

const lastWeek = weekStart(-1);
// Só os anos em que a pessoa teve animes; o corrente entra a partir de 15 de dezembro.
const available = useAsync((signal) => recapApi.years(signal));
const years = computed(() => recapYears(available.data.value ?? []));
</script>

<!-- O que a pessoa fez no site: o resumo de cada semana e as retrospectivas de cada ano. -->
<template>
  <div class="flex flex-col divide-y divide-line">
    <section class="flex flex-col items-start gap-4 py-8">
      <h3 class="text-lg font-bold">Resumo da semana</h3>
      <p class="text-muted">
        O que você concluiu, assistiu e escreveu, com os seguidores e as conquistas novas. Toda
        segunda, o da semana anterior também chega nos avisos.
      </p>
      <BaseButton :to="{ name: 'weekly-recap', params: { date: lastWeek } }" icon="chart">
        Ver a semana passada
      </BaseButton>
    </section>

    <section class="flex flex-col items-start gap-4 py-8">
      <h3 class="text-lg font-bold">Retrospectivas</h3>
      <p class="text-muted">
        Seu ano em anime, para ver e compartilhar. A de cada ano abre em 15 de dezembro.
      </p>
      <AsyncState
        :loading="available.loading.value"
        :error="available.error.value"
        :empty="!years.length"
        class="w-full"
        @retry="available.reload"
      >
        <template #empty>
          Ainda não há retrospectiva. Ela aparece aqui para cada ano em que você começar ou concluir
          animes.
        </template>
        <ul class="flex flex-wrap gap-2">
          <li v-for="year in years" :key="year">
            <BaseButton
              :to="{ name: 'recap', params: { year: String(year) } }"
              variant="outline"
              icon="sparkles"
            >
              {{ year }}
            </BaseButton>
          </li>
        </ul>
      </AsyncState>
    </section>
  </div>
</template>
