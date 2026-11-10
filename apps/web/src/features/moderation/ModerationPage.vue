<script setup lang="ts">
import { ref, computed } from 'vue';
import { useQuery } from '@tanstack/vue-query';
import { page, send, message } from '../../lib/http';
import { queryClient } from '../../lib/query';
import { notify } from '../../lib/feedback';
import { date } from '../../lib/format';
import type { Report, ModerationEvent } from '../../types/api';
import AsyncState from '../../components/ui/AsyncState.vue';
import PaginationBar from '../../components/ui/PaginationBar.vue';
import ConfirmDialog from '../../components/ui/ConfirmDialog.vue';
const tab = ref('reports'),
  number = ref(1),
  busy = ref(false),
  selected = ref<Report>(),
  reason = ref(''),
  decision = ref('resolved'),
  hide = ref(false);
const userId = ref(''),
  suspended = ref(true),
  suspensionReason = ref(''),
  confirmSuspension = ref(false);
const reports = useQuery({
  queryKey: ['moderation', 'reports', number],
  queryFn: ({ signal }) => page<Report>('/moderation/reports', { page: number.value }, signal),
  enabled: computed(() => tab.value === 'reports'),
});
const events = useQuery({
  queryKey: ['moderation', 'events', number],
  queryFn: ({ signal }) =>
    page<ModerationEvent>('/moderation/events', { page: number.value }, signal),
  enabled: computed(() => tab.value === 'events'),
});
async function run(path: string, data: unknown) {
  busy.value = true;
  try {
    await send('patch', path, data);
    await queryClient.invalidateQueries({ queryKey: ['moderation'] });
    notify('Decisão registrada na auditoria.');
    return true;
  } catch (error) {
    notify(message(error), true);
    return false;
  } finally {
    busy.value = false;
  }
}
async function decide() {
  if (!reason.value.trim()) {
    notify('Informe o motivo da decisão.', true);
    return;
  }
  if (
    await run(`/moderation/reports/${selected.value?.id}`, {
      status: decision.value,
      action: hide.value && decision.value === 'resolved' ? 'hide' : 'none',
      reason: reason.value,
    })
  )
    selected.value = undefined;
}
async function suspend() {
  if (
    await run(`/moderation/users/${userId.value}/suspension`, {
      suspended: suspended.value,
      reason: suspensionReason.value,
    })
  ) {
    confirmSuspension.value = false;
    suspensionReason.value = '';
  }
}
</script>
<template>
  <div class="page-heading">
    <div>
      <span class="eyebrow">CUIDADO COM A COMUNIDADE</span>
      <h1>Moderação.</h1>
      <p class="subtitle">Analise relatos e registre decisões com contexto e responsabilidade.</p>
    </div>
  </div>
  <div class="tabs page-tabs">
    <button
      :class="{ selected: tab === 'reports' }"
      @click="
        tab = 'reports';
        number = 1;
      "
    >
      Denúncias</button
    ><button
      :class="{ selected: tab === 'events' }"
      @click="
        tab = 'events';
        number = 1;
      "
    >
      Auditoria</button
    ><button :class="{ selected: tab === 'accounts' }" @click="tab = 'accounts'">Contas</button>
  </div>
  <AsyncState
    v-if="tab === 'reports'"
    :loading="reports.isPending.value"
    :error="reports.error.value"
    :empty="!reports.data.value?.data.length"
    title="Nenhuma denúncia por aqui"
    @retry="reports.refetch()"
    ><article v-for="report in reports.data.value?.data" :key="report.id" class="panel review-card">
      <span class="eyebrow">DENÚNCIA #{{ report.id }} · {{ report.status }}</span>
      <p class="prose">{{ report.reason }}</p>
      <p v-if="report.target" class="muted prose">
        {{ report.target.review || report.target.body }}
      </p>
      <span class="muted small">{{ report.target_type }} #{{ report.target_id }}</span
      ><button
        class="button secondary"
        @click="
          selected = report;
          reason = '';
          decision = 'resolved';
          hide = false;
        "
      >
        Analisar denúncia
      </button>
    </article>
    <PaginationBar
      v-if="reports.data.value"
      :current="number"
      :last="reports.data.value.meta.last_page"
      @change="number = $event" /></AsyncState
  ><AsyncState
    v-else-if="tab === 'events'"
    :loading="events.isPending.value"
    :error="events.error.value"
    :empty="!events.data.value?.data.length"
    title="Nenhum evento registrado"
    @retry="events.refetch()"
    ><article v-for="event in events.data.value?.data" :key="event.id" class="panel review-card">
      <span class="eyebrow">{{ event.action }} · {{ date(event.created_at) }}</span>
      <p class="prose">{{ event.reason }}</p>
    </article>
    <PaginationBar
      v-if="events.data.value"
      :current="number"
      :last="events.data.value.meta.last_page"
      @change="number = $event"
  /></AsyncState>
  <form v-else class="panel padded form-stack narrow" @submit.prevent="confirmSuspension = true">
    <h2>Gerenciar suspensão</h2>
    <label>ID da conta<input v-model="userId" type="number" min="1" step="1" required /></label
    ><label
      >Ação<select v-model="suspended">
        <option :value="true">Suspender conta</option>
        <option :value="false">Reativar conta</option>
      </select></label
    ><label>Motivo<textarea v-model="suspensionReason" required maxlength="1000" rows="4" /></label
    ><button class="button" :disabled="busy || !suspensionReason.trim()">Revisar ação</button>
  </form>
  <ConfirmDialog
    :open="!!selected"
    title="Decisão de moderação"
    :busy="busy"
    @close="selected = undefined"
    @confirm="decide"
    ><label
      >Decisão<select v-model="decision">
        <option value="resolved">Resolver denúncia</option>
        <option value="dismissed">Descartar denúncia</option>
      </select></label
    ><label v-if="decision === 'resolved' && selected?.target" class="check"
      ><input v-model="hide" type="checkbox" />Ocultar conteúdo</label
    ><label
      >Motivo administrativo<textarea
        v-model="reason"
        required
        maxlength="1000"
        rows="4"
      /></label></ConfirmDialog
  ><ConfirmDialog
    :open="confirmSuspension"
    :title="suspended ? 'Suspender esta conta?' : 'Reativar esta conta?'"
    :busy="busy"
    @close="confirmSuspension = false"
    @confirm="suspend"
    ><p>Conta #{{ userId }}. A decisão e seu motivo serão registrados na auditoria.</p>
    <p v-if="suspended">As sessões da conta serão encerradas.</p></ConfirmDialog
  >
</template>
