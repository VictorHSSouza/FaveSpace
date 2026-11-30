<script setup lang="ts">
import { useModerationActions } from './useModerationActions';
import FormField from '../../components/ui/FormField.vue';
import PageHeading from '../../components/ui/PageHeading.vue';
import AppTabs from '../../components/ui/AppTabs.vue';
import { useReportsQuery, useModerationEventsQuery } from './queries';

import AppButton from '../../components/ui/AppButton.vue';
import AppInput from '../../components/ui/AppInput.vue';
import AppSelect from '../../components/ui/AppSelect.vue';
import AppTextarea from '../../components/ui/AppTextarea.vue';

import { computed, reactive, ref } from 'vue';

import { date } from '../../lib/format';
import { currentUser, canWrite } from '../auth/session';

import AsyncState from '../../components/ui/AsyncState.vue';
import FieldErrors from '../../components/ui/FieldErrors.vue';
import PaginationBar from '../../components/ui/PaginationBar.vue';
import ConfirmDialog from '../../components/ui/ConfirmDialog.vue';
const allowed = computed(() => currentUser.value?.permissions?.includes('users.manage') === true),
  tab = ref<'reports' | 'events' | 'accounts'>('reports'),
  currentPage = ref(1);
const reports = useReportsQuery(currentPage, allowed, tab);
const filterForm = reactive({ user_id: '', report_id: '', action: '' }),
  filters = ref<Record<string, string>>({});
const events = useModerationEventsQuery(filters, currentPage, allowed, tab);
const { busy, error, selected, decision, account, resolve, suspend } = useModerationActions();
function applyFilters() {
  filters.value = Object.fromEntries(
    Object.entries(filterForm).filter(([, value]) => value.trim() !== ''),
  );
  currentPage.value = 1;
}
</script>
<template>
  <PageHeading><h1>Moderação</h1></PageHeading>
  <p v-if="!allowed" class="state">Moderação indisponível para esta conta.</p>
  <template v-else
    ><AppTabs label="Moderação">
      <button
        :tabindex="tab === key ? 0 : -1"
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
    </AppTabs>
    <FieldErrors :error="error" />
    <div id="moderation-content" role="tabpanel" :aria-labelledby="`moderation-${tab}`">
      <AsyncState
        v-if="tab === 'reports'"
        :loading="reports.isPending.value"
        :error="reports.error.value"
        :empty="!reports.data.value?.data.length"
        empty-title="Nenhuma denúncia"
        @retry="reports.refetch()"
        ><article
          v-for="item in reports.data.value?.data"
          :key="item.id"
          class="flex flex-col gap-5 border-b border-line py-5 hover:bg-subtle"
        >
          <div>
            <h3 class="text-base font-semibold wrap-anywhere">
              Denúncia #{{ item.id }} · {{ item.status }}
            </h3>
            <p class="text-xs text-muted">
              {{ item.original_target_type }} #{{ item.original_target_id }}
            </p>
          </div>
          <p class="wrap-anywhere whitespace-pre-wrap">{{ item.reason }}</p>
          <AppButton
            class="text-xs"
            :disabled="!canWrite()"
            @click="
              selected = item;
              decision.reason = '';
              decision.status = 'resolved';
              decision.action = 'none';
            "
            variant="ghost"
          >
            Analisar denúncia
          </AppButton>
        </article>
        <PaginationBar
          :meta="reports.data.value?.meta"
          @change="currentPage = $event" /></AsyncState
      ><template v-else-if="tab === 'events'"
        ><form class="flex flex-col gap-5 py-6" @submit.prevent="applyFilters">
          <div class="grid gap-4 sm:grid-cols-2">
            <FormField v-slot="{ control }" label="ID da conta">
              <AppInput
                v-bind="control"
                v-model="filterForm.user_id"
                type="number"
                min="1"
              /> </FormField
            ><FormField v-slot="{ control }" label="ID da denúncia">
              <AppInput v-bind="control" v-model="filterForm.report_id" type="number" min="1" />
            </FormField>
          </div>
          <FormField v-slot="{ control }" label="Ação">
            <AppSelect v-bind="control" v-model="filterForm.action">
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
            </AppSelect> </FormField
          ><AppButton>Aplicar filtros</AppButton>
        </form>
        <AsyncState
          :loading="events.isPending.value"
          :error="events.error.value"
          :empty="!events.data.value?.data.length"
          empty-title="Nenhum evento encontrado"
          @retry="events.refetch()"
          ><article
            v-for="item in events.data.value?.data"
            :key="item.id"
            class="border-b border-line py-5 hover:bg-subtle"
          >
            <h3 class="text-base font-semibold wrap-anywhere">{{ item.action }}</h3>
            <p class="wrap-anywhere whitespace-pre-wrap">{{ item.reason }}</p>
            <p class="text-xs text-muted">{{ date(item.created_at) }}</p>
          </article>
          <PaginationBar
            :meta="events.data.value?.meta"
            @change="currentPage = $event" /></AsyncState
      ></template>
      <form v-else class="flex flex-col gap-5 py-6" @submit.prevent="suspend">
        <h2 class="text-xl font-semibold wrap-anywhere">Suspender ou reativar conta</h2>
        <FormField v-slot="{ control }" label="ID da conta">
          <AppInput
            v-bind="control"
            v-model="account.id"
            type="number"
            min="1"
            required
          /> </FormField
        ><FormField v-slot="{ control }" label="Estado">
          <AppSelect v-bind="control" v-model="account.suspended">
            <option value="true">Suspensa</option>
            <option value="false">Ativa</option>
          </AppSelect> </FormField
        ><FormField v-slot="{ control }" label="Motivo administrativo">
          <AppTextarea
            v-bind="control"
            v-model="account.reason"
            required
            maxlength="1000"
            rows="4"
          />
        </FormField>
        <p class="text-xs text-muted">
          Suspender revoga acessos e oculta contribuições. A própria conta e administradores são
          protegidos pela API.
        </p>
        <AppButton
          :disabled="
            busy || !canWrite() || Number(account.id) === currentUser?.id || !account.reason.trim()
          "
          variant="primary"
        >
          Registrar alteração
        </AppButton>
      </form>
    </div>
    <ConfirmDialog
      v-if="selected"
      title="Analisar denúncia"
      :busy="busy"
      @close="selected = undefined"
      ><form class="flex flex-col gap-5" @submit.prevent="resolve">
        <FieldErrors :error="error" /><FormField v-slot="{ control }" label="Decisão">
          <AppSelect v-bind="control" v-model="decision.status">
            <option value="resolved">Resolver</option>
            <option value="dismissed">Descartar</option>
          </AppSelect> </FormField
        ><FormField v-slot="{ control }" label="Ação sobre o conteúdo">
          <AppSelect
            v-bind="control"
            v-model="decision.action"
            :disabled="decision.status === 'dismissed'"
          >
            <option value="none">Manter</option>
            <option value="hide">Ocultar</option>
          </AppSelect> </FormField
        ><FormField v-slot="{ control }" label="Motivo administrativo">
          <AppTextarea
            v-bind="control"
            v-model="decision.reason"
            required
            maxlength="1000"
            rows="4"
          /> </FormField
        ><AppButton :disabled="busy || !decision.reason.trim()" variant="primary">
          Registrar decisão
        </AppButton>
      </form></ConfirmDialog
    ></template
  >
</template>
