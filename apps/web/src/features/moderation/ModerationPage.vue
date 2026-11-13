<script setup lang="ts">
import { computed, reactive, ref } from 'vue';
import { useQuery } from '@tanstack/vue-query';
import type { Report, ModerationEvent } from '../../types/api';
import { page, send } from '../../lib/http';
import { date } from '../../lib/format';
import { currentUser, canWrite } from '../auth/session';
import { resetSocialCache } from '../../lib/query';
import { useAction } from '../../lib/action';
import { notify } from '../../lib/feedback';
import AsyncState from '../../components/ui/AsyncState.vue';
import FieldErrors from '../../components/ui/FieldErrors.vue';
import PaginationBar from '../../components/ui/PaginationBar.vue';
import ConfirmDialog from '../../components/ui/ConfirmDialog.vue';
const allowed = computed(() => currentUser.value?.permissions?.includes('users.manage') === true),
  tab = ref<'reports' | 'events' | 'accounts'>('reports'),
  currentPage = ref(1);
const { busy, error, run } = useAction();
const reports = useQuery({
  queryKey: ['moderation', 'reports', currentPage],
  queryFn: ({ signal }) => page<Report>('/moderation/reports', { page: currentPage.value }, signal),
  enabled: computed(() => allowed.value && tab.value === 'reports'),
});
const filterForm = reactive({ user_id: '', report_id: '', action: '' }),
  filters = ref<Record<string, string>>({});
const events = useQuery({
  queryKey: ['moderation', 'events', filters, currentPage],
  queryFn: ({ signal }) =>
    page<ModerationEvent>(
      '/moderation/events',
      { ...filters.value, page: currentPage.value },
      signal,
    ),
  enabled: computed(() => allowed.value && tab.value === 'events'),
});
const selected = ref<Report>(),
  decision = reactive({ status: 'resolved', action: 'none', reason: '' });
const account = reactive({ id: '', suspended: 'true', reason: '' });
async function resolve() {
  await run(async () => {
    await send('patch', `/moderation/reports/${selected.value!.id}`, {
      ...decision,
      action: decision.status === 'dismissed' ? 'none' : decision.action,
      reason: decision.reason.trim(),
    });
    selected.value = undefined;
    decision.reason = '';
    await resetSocialCache();
    notify('Decisão registrada.');
  });
}
async function suspend() {
  await run(async () => {
    await send('patch', `/moderation/users/${Number(account.id)}/suspension`, {
      suspended: account.suspended === 'true',
      reason: account.reason.trim(),
    });
    account.reason = '';
    await resetSocialCache();
    notify('Estado da conta atualizado e auditado.');
  });
}
function applyFilters() {
  filters.value = Object.fromEntries(
    Object.entries(filterForm).filter(([, value]) => value.trim() !== ''),
  );
  currentPage.value = 1;
}
</script>
<template>
  <header class="page-heading"><h1>Moderação</h1></header>
  <p v-if="!allowed" class="state">Moderação indisponível para esta conta.</p>
  <template v-else
    ><div class="tabs" role="tablist" aria-label="Moderação">
      <button
        v-for="(text, key) in { reports: 'Denúncias', events: 'Auditoria', accounts: 'Contas' }"
        :id="`moderation-${key}`"
        :key="key"
        role="tab"
        aria-controls="moderation-content"
        :aria-selected="tab === key"
        @click="
          tab = key;
          currentPage = 1;
        "
      >
        {{ text }}
      </button>
    </div>
    <FieldErrors :error="error" />
    <div id="moderation-content" role="tabpanel" :aria-labelledby="`moderation-${tab}`">
      <AsyncState
        v-if="tab === 'reports'"
        :loading="reports.isPending.value"
        :error="reports.error.value"
        :empty="!reports.data.value?.data.length"
        empty-title="Nenhuma denúncia"
        @retry="reports.refetch()"
        ><article v-for="item in reports.data.value?.data" :key="item.id" class="row stack">
          <div>
            <h3>Denúncia #{{ item.id }} · {{ item.status }}</h3>
            <p class="muted small">
              {{ item.original_target_type }} #{{ item.original_target_id }}
            </p>
          </div>
          <p class="body-text">{{ item.reason }}</p>
          <button
            class="text-button small"
            :disabled="!canWrite()"
            @click="
              selected = item;
              decision.reason = '';
              decision.status = 'resolved';
              decision.action = 'none';
            "
          >
            Analisar denúncia
          </button>
        </article>
        <PaginationBar
          :meta="reports.data.value?.meta"
          @change="currentPage = $event" /></AsyncState
      ><template v-else-if="tab === 'events'"
        ><form class="content-pad stack" @submit.prevent="applyFilters">
          <div class="form-grid">
            <label>ID da conta<input v-model="filterForm.user_id" type="number" min="1" /></label
            ><label
              >ID da denúncia<input v-model="filterForm.report_id" type="number" min="1"
            /></label>
          </div>
          <label
            >Ação<select v-model="filterForm.action">
              <option value="">Todas</option>
              <option
                v-for="action in [
                  'user_suspended',
                  'user_reactivated',
                  'report_resolved',
                  'report_dismissed',
                  'content_hidden',
                ]"
                :key="action"
              >
                {{ action }}
              </option>
            </select></label
          ><button>Aplicar filtros</button>
        </form>
        <AsyncState
          :loading="events.isPending.value"
          :error="events.error.value"
          :empty="!events.data.value?.data.length"
          empty-title="Nenhum evento encontrado"
          @retry="events.refetch()"
          ><article v-for="item in events.data.value?.data" :key="item.id" class="row">
            <h3>{{ item.action }}</h3>
            <p class="body-text">{{ item.reason }}</p>
            <p class="muted small">{{ date(item.created_at) }}</p>
          </article>
          <PaginationBar
            :meta="events.data.value?.meta"
            @change="currentPage = $event" /></AsyncState
      ></template>
      <form v-else class="content-pad stack" @submit.prevent="suspend">
        <h2>Suspender ou reativar conta</h2>
        <label>ID da conta<input v-model="account.id" type="number" min="1" required /></label
        ><label
          >Estado<select v-model="account.suspended">
            <option value="true">Suspensa</option>
            <option value="false">Ativa</option>
          </select></label
        ><label
          >Motivo administrativo<textarea
            v-model="account.reason"
            required
            maxlength="1000"
            rows="4"
          />
        </label>
        <p class="muted small">
          Suspender revoga acessos e oculta contribuições. A própria conta e administradores são
          protegidos pela API.
        </p>
        <button
          class="button primary"
          :disabled="
            busy || !canWrite() || Number(account.id) === currentUser?.id || !account.reason.trim()
          "
        >
          Registrar alteração
        </button>
      </form>
    </div>
    <ConfirmDialog
      v-if="selected"
      title="Analisar denúncia"
      :busy="busy"
      @close="selected = undefined"
      ><form class="stack" @submit.prevent="resolve">
        <FieldErrors :error="error" /><label
          >Decisão<select v-model="decision.status">
            <option value="resolved">Resolver</option>
            <option value="dismissed">Descartar</option>
          </select></label
        ><label
          >Ação sobre o conteúdo<select
            v-model="decision.action"
            :disabled="decision.status === 'dismissed'"
          >
            <option value="none">Manter</option>
            <option value="hide">Ocultar</option>
          </select></label
        ><label
          >Motivo administrativo<textarea
            v-model="decision.reason"
            required
            maxlength="1000"
            rows="4"
          /></label
        ><button class="button primary" :disabled="busy || !decision.reason.trim()">
          Registrar decisão
        </button>
      </form></ConfirmDialog
    ></template
  >
</template>
