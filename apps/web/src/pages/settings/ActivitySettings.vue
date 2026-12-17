<script setup lang="ts">
import { computed } from 'vue';
import { achievementApi, recapApi } from '@/api';
import { useAsync } from '@/composables/useAsync';
import { useSession } from '@/composables/useSession';
import { firstSteps, firstStepsHidden } from '@/lib/firstSteps';
import { recapYears, weekStart } from '@/lib/recap';
import AsyncState from '@/components/ui/AsyncState.vue';
import BaseButton from '@/components/ui/BaseButton.vue';

const lastWeek = weekStart(-1);
// Só os anos em que a pessoa teve animes; o corrente entra a partir de 15 de dezembro.
const available = useAsync((signal) => recapApi.years(signal));
const years = computed(() => recapYears(available.data.value ?? []));

// Primeiros passos: o progresso e a volta do cartão à tela inicial depois de "Esconder".
const userId = useSession().user.value!.id;
const hidden = firstStepsHidden(userId);
const achievements = useAsync((signal) => achievementApi.list(userId, signal));
const steps = computed(() => firstSteps(achievements.data.value?.data ?? []));
const done = computed(() => steps.value.filter((step) => step.done).length);
const complete = computed(() => steps.value.length > 0 && done.value === steps.value.length);
</script>

<!-- O que a pessoa fez no site: o resumo de cada semana e as retrospectivas de cada ano. -->
<template>
  <div class="flex flex-col divide-y divide-line">
    <section class="flex flex-col items-start gap-4 py-8" aria-labelledby="first-steps-settings">
      <h3 id="first-steps-settings" class="text-lg font-bold">Primeiros passos</h3>
      <AsyncState
        :loading="achievements.loading.value"
        :error="achievements.error.value"
        class="flex w-full flex-col items-start gap-4"
        @retry="achievements.reload"
      >
        <p class="text-muted">
          <template v-if="complete">
            Você completou os {{ steps.length }} passos e ganhou "Pronto para a jornada".
          </template>
          <template v-else>
            {{ done }} de {{ steps.length }} passos feitos. Cada um ensina uma parte do site e vira
            uma conquista no seu perfil.
          </template>
        </p>
        <div class="flex flex-wrap gap-2">
          <BaseButton
            v-if="!complete"
            :variant="hidden ? 'primary' : 'outline'"
            :icon="hidden ? 'home' : undefined"
            @click="hidden = !hidden"
          >
            {{ hidden ? 'Mostrar na tela inicial' : 'Esconder da tela inicial' }}
          </BaseButton>
          <BaseButton
            :to="{ name: 'profile', hash: '#conquistas' }"
            variant="outline"
            icon="trophy"
          >
            Ver conquistas
          </BaseButton>
        </div>
      </AsyncState>
    </section>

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
