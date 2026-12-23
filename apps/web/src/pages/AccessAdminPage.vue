<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import {
  accountAccessApi,
  type AccessEntry,
  type AccessEvent,
  type AccountRecord,
  type AccountStatus,
} from '@/api';
import { useAsync } from '@/composables/useAsync';
import { useSession } from '@/composables/useSession';
import { useToast } from '@/composables/useToast';
import { errorMessage } from '@/lib/http';
import { plural, timeAgo } from '@/lib/format';
import type { Decision } from '@/lib/moderation';
import AsyncState from '@/components/ui/AsyncState.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import PageHero from '@/components/ui/PageHero.vue';
import UserAvatar from '@/components/ui/UserAvatar.vue';
import AdminNav from '@/components/layout/AdminNav.vue';
import DecisionDialog from '@/components/moderation/DecisionDialog.vue';

/**
 * Só admin: ficha da conta e histórico de acessos (6 meses, Marco Civil, art. 15), para investigar
 * abuso e conta invadida. A conta escolhida fica no endereço (?conta=ID).
 */
const route = useRoute();
const router = useRouter();
const toast = useToast();
const { user: me } = useSession();

const statusLabels: Record<AccountStatus, string> = {
  active: 'Ativa',
  suspended: 'Suspensa',
  deletion_requested: 'Exclusão pedida',
};
const eventLabels: Record<AccessEvent, string> = {
  registered: 'Criou a conta',
  registered_google: 'Criou a conta com o Google',
  login: 'Entrou',
  login_google: 'Entrou com o Google',
  login_failed: 'Senha errada ou conta suspensa',
  logout: 'Saiu',
  logout_all: 'Saiu de todos os aparelhos',
  password_changed: 'Trocou a senha',
  password_created: 'Criou uma senha',
  password_reset: 'Recuperou a senha',
  email_changed: 'Trocou o e-mail',
  google_linked: 'Ligou o Google',
  google_unlinked: 'Desligou o Google',
  sessions_revoked: 'Sessões encerradas pela administração',
};

const dateTime = (value?: string | null) =>
  value
    ? new Intl.DateTimeFormat('pt-BR', { dateStyle: 'short', timeStyle: 'short' }).format(
        new Date(value),
      )
    : '—';

// Busca: só dispara com 2 letras ou mais, e espera a pessoa parar de digitar.
const query = ref(String(route.query.q ?? ''));
const term = ref(query.value.trim());
let timer: ReturnType<typeof setTimeout> | undefined;
watch(query, (value) => {
  clearTimeout(timer);
  timer = setTimeout(() => (term.value = value.trim()), 350);
});
const results = useAsync(
  async (signal) => (term.value.length >= 2 ? accountAccessApi.search(term.value, signal) : null),
  { watch: [term] },
);

// Online agora: atualiza a cada 30 s enquanto a aba está aberta e visível.
const online = useAsync((signal) => accountAccessApi.online(signal));
let refresh: ReturnType<typeof setInterval> | undefined;
onMounted(() => {
  refresh = setInterval(() => {
    if (document.visibilityState === 'visible' && !online.loading.value) void online.reload();
  }, 30_000);
});
onBeforeUnmount(() => clearInterval(refresh));

const accountId = computed(() => Number(route.query.conta) || 0);
function pick(id: number) {
  void router.replace({ query: { ...(term.value ? { q: term.value } : {}), conta: id } });
}
const account = useAsync(
  async (signal): Promise<AccountRecord | null> =>
    accountId.value ? accountAccessApi.show(accountId.value, signal) : null,
  { watch: [accountId] },
);

// Histórico: 50 por vez, do mais novo para o mais antigo.
const logs = ref<AccessEntry[]>([]);
const nextCursor = ref<string | null>(null);
const loadingLogs = ref(false);
async function loadLogs(reset = false) {
  if (!accountId.value) return;
  loadingLogs.value = true;
  try {
    const page = await accountAccessApi.logs(accountId.value, reset ? null : nextCursor.value);
    logs.value = reset ? page.data : [...logs.value, ...page.data];
    nextCursor.value = page.next_cursor;
  } catch (error) {
    toast.error(errorMessage(error));
  } finally {
    loadingLogs.value = false;
  }
}
watch(
  accountId,
  () => {
    logs.value = [];
    nextCursor.value = null;
    void loadLogs(true);
  },
  { immediate: true },
);

const dates = computed(() => {
  const data = account.data.value;
  if (!data) return [];
  return [
    ['Conta criada', data.created_at],
    ['E-mail confirmado', data.email_verified_at],
    ['Termos aceitos', data.terms_accepted_at],
    ['Último login', data.last_login_at],
    ['Última atividade', data.last_seen_at],
    ['Senha definida', data.password_changed_at],
    ['Nome trocado', data.username_changed_at],
    ['Suspensa', data.status === 'suspended' ? data.suspended_at : null],
    ['Exclusão pedida', data.deletion_requested_at],
  ] as const;
});

const decision = ref<Decision | null>(null);
function revoke() {
  const data = account.data.value;
  if (!data) return;
  decision.value = {
    title: `Encerrar as sessões de ${data.name}?`,
    message:
      'A conta sai de todos os navegadores e aplicativos, e os aparelhos param de receber notificações. A pessoa entra de novo com a senha.',
    action: 'Encerrar sessões',
    danger: true,
    run: (reason) => accountAccessApi.revoke(data.id, reason),
  };
}
async function onRevoked() {
  decision.value = null;
  toast.success('Sessões encerradas.');
  await Promise.all([account.reload(), loadLogs(true)]);
}
</script>

<template>
  <section class="flex flex-col divide-y divide-line page-x py-8 md:py-10">
    <AdminNav />
    <PageHero
      class="pt-8"
      eyebrow="Administração"
      title="Acessos"
      subtitle="Busque uma conta por nome de usuário, e-mail ou IP. O histórico guarda os últimos 6 meses."
    />
    <!-- Antes do conteúdo: por último, o divide-y poria uma linha colada nele. -->
    <DecisionDialog :decision="decision" @close="decision = null" @done="onRevoked" />
    <div class="grid items-start gap-8 pt-6 pb-8 lg:grid-cols-[20rem_minmax(0,1fr)] lg:gap-12">
      <div class="flex min-w-0 flex-col gap-4">
        <label for="access-search" class="text-sm font-semibold">Buscar conta</label>
        <input
          id="access-search"
          v-model="query"
          type="search"
          autocomplete="off"
          spellcheck="false"
          placeholder="@nome, e-mail ou IP"
          class="rounded-lg border-2 border-line bg-canvas p-3 focus-ring"
        />
        <template v-if="query.trim().length < 2">
          <p class="text-sm text-muted">
            Digite pelo menos 2 caracteres. IP pode ser só o começo, como 200.10.
          </p>
          <section class="flex flex-col gap-3 pt-4" aria-labelledby="access-online">
            <h2 id="access-online" class="flex items-baseline justify-between gap-3">
              <span class="text-sm font-semibold">Online agora</span>
              <span v-if="online.data.value" class="text-xs text-muted tabular-nums">
                {{ online.data.value.counts.now }} agora · {{ online.data.value.counts.day }} nas
                últimas 24 h
              </span>
            </h2>
            <AsyncState
              :loading="online.loading.value && !online.data.value"
              :error="online.error.value"
              @retry="online.reload"
            >
              <template v-if="online.data.value">
                <p class="text-xs text-muted">
                  Quem usou o site nos últimos {{ online.data.value.minutes }} minutos.
                </p>
                <ul class="-mx-3 flex flex-col gap-1" aria-label="Contas online">
                  <li v-for="item in online.data.value.data" :key="item.id">
                    <button
                      type="button"
                      class="flex w-full items-center gap-3 rounded-xl px-3 py-2.5 text-start focus-ring hover:bg-hover"
                      :aria-current="item.id === accountId ? 'true' : undefined"
                      :class="{ 'bg-hover': item.id === accountId }"
                      @click="pick(item.id)"
                    >
                      <span class="relative shrink-0">
                        <UserAvatar :name="item.name" :src="item.avatar" size="sm" />
                        <span
                          class="absolute -end-0.5 -bottom-0.5 size-3 rounded-full border-2 border-canvas bg-green-500"
                          aria-hidden="true"
                        />
                      </span>
                      <span class="flex min-w-0 flex-1 flex-col">
                        <span class="truncate font-semibold">{{ item.name }}</span>
                        <span class="truncate text-sm text-muted">
                          @{{ item.username ?? '—' }}
                        </span>
                      </span>
                      <span class="shrink-0 text-xs text-muted">
                        {{ timeAgo(item.last_seen_at) }}
                      </span>
                    </button>
                  </li>
                </ul>
                <p
                  v-if="online.data.value.counts.now > online.data.value.data.length"
                  class="text-xs text-muted"
                >
                  Mostrando os {{ online.data.value.data.length }} mais recentes.
                </p>
              </template>
            </AsyncState>
          </section>
        </template>
        <AsyncState
          v-else
          :loading="results.loading.value && !results.data.value"
          :error="results.error.value"
          @retry="results.reload"
        >
          <p v-if="results.data.value?.length === 0" class="text-sm text-muted">
            Nenhuma conta encontrada.
          </p>
          <ul v-else class="-mx-3 flex flex-col gap-1" aria-label="Contas encontradas">
            <li v-for="item in results.data.value" :key="item.id">
              <button
                type="button"
                class="flex w-full items-center gap-3 rounded-xl px-3 py-2.5 text-start focus-ring hover:bg-hover"
                :aria-current="item.id === accountId ? 'true' : undefined"
                :class="{ 'bg-hover': item.id === accountId }"
                @click="pick(item.id)"
              >
                <UserAvatar :name="item.name" :src="item.avatar" size="sm" />
                <span class="flex min-w-0 flex-1 flex-col">
                  <span class="truncate font-semibold">{{ item.name }}</span>
                  <span class="truncate text-sm text-muted">
                    @{{ item.username ?? '—' }} · {{ item.email }}
                  </span>
                </span>
                <span
                  v-if="item.status !== 'active'"
                  class="shrink-0 text-xs font-semibold text-red-600 dark:text-red-400"
                >
                  {{ statusLabels[item.status] }}
                </span>
              </button>
            </li>
          </ul>
        </AsyncState>
      </div>

      <div class="min-w-0">
        <p v-if="!accountId" class="card p-6 text-sm text-muted">
          Escolha uma conta para ver a ficha e o histórico de acessos.
        </p>
        <AsyncState
          v-else
          :loading="account.loading.value && !account.data.value"
          :error="account.error.value"
          @retry="account.reload"
        >
          <article v-if="account.data.value" class="flex flex-col gap-6">
            <header class="flex flex-wrap items-center gap-4 card p-5 sm:p-6">
              <UserAvatar :name="account.data.value.name" :src="account.data.value.avatar" />
              <div class="flex min-w-0 flex-1 flex-col">
                <h2 class="truncate text-xl font-bold text-ink-strong">
                  {{ account.data.value.name }}
                </h2>
                <p class="truncate text-sm text-muted">
                  <RouterLink
                    :to="`/perfil/${account.data.value.id}`"
                    class="focus-ring hover:underline"
                  >
                    @{{ account.data.value.username ?? '—' }}
                  </RouterLink>
                  · {{ account.data.value.email }}
                </p>
                <p v-if="account.data.value.pending_email" class="truncate text-sm text-muted">
                  Trocando para {{ account.data.value.pending_email }}
                </p>
              </div>
              <span
                class="rounded-full px-3 py-1 text-xs font-bold"
                :class="
                  account.data.value.status === 'active'
                    ? 'bg-accent/15 text-ink-strong'
                    : 'bg-red-500/15 text-red-700 dark:text-red-300'
                "
              >
                {{ statusLabels[account.data.value.status] }}
              </span>
            </header>

            <dl class="grid grid-cols-2 gap-x-8 gap-y-5 card p-5 sm:p-6 xl:grid-cols-3">
              <div v-for="[label, value] in dates" :key="label" class="flex flex-col gap-1">
                <dt class="text-xs font-semibold text-muted">{{ label }}</dt>
                <dd class="text-sm tabular-nums">{{ dateTime(value) }}</dd>
              </div>
              <div class="flex flex-col gap-1">
                <dt class="text-xs font-semibold text-muted">Papéis</dt>
                <dd class="text-sm">{{ account.data.value.roles.join(', ') || '—' }}</dd>
              </div>
              <div class="flex flex-col gap-1">
                <dt class="text-xs font-semibold text-muted">Denúncias</dt>
                <dd class="text-sm tabular-nums">
                  {{ account.data.value.reports.received }} recebidas ·
                  {{ account.data.value.reports.made }} feitas
                </dd>
              </div>
            </dl>

            <section class="flex flex-col gap-4 card p-5 sm:p-6" aria-labelledby="access-sessions">
              <div class="flex flex-wrap items-center justify-between gap-3">
                <h3 id="access-sessions" class="text-sm font-semibold">
                  Sessões abertas
                  <span class="font-normal text-muted tabular-nums">
                    · {{ account.data.value.sessions.length }}
                  </span>
                </h3>
                <BaseButton
                  v-if="account.data.value.id !== me?.id"
                  size="sm"
                  variant="outline"
                  @click="revoke"
                >
                  Encerrar todas
                </BaseButton>
              </div>
              <p v-if="!account.data.value.sessions.length" class="text-sm text-muted">
                Nenhuma sessão aberta.
              </p>
              <ul v-else class="flex flex-col divide-y divide-line text-sm">
                <li
                  v-for="(session, index) in account.data.value.sessions"
                  :key="index"
                  class="flex flex-wrap justify-between gap-x-4 gap-y-1 py-3 first:pt-0 last:pb-0"
                >
                  <span>
                    {{ session.kind === 'token' ? 'Aplicativo' : 'Navegador' }}
                    <span class="text-muted">· {{ session.name ?? 'Desconhecido' }}</span>
                    <span v-if="session.ip" class="text-muted tabular-nums">
                      · {{ session.ip }}</span
                    >
                  </span>
                  <span class="text-muted">{{ timeAgo(session.last_used_at) }}</span>
                </li>
              </ul>
            </section>

            <section class="flex flex-col gap-4 card p-5 sm:p-6" aria-labelledby="access-push">
              <h3 id="access-push" class="text-sm font-semibold">
                Aparelhos com notificação
                <span class="font-normal text-muted tabular-nums">
                  · {{ account.data.value.push_devices.length }}
                </span>
              </h3>
              <ul
                v-if="account.data.value.push_devices.length"
                class="flex flex-col divide-y divide-line text-sm"
              >
                <li
                  v-for="(device, index) in account.data.value.push_devices"
                  :key="index"
                  class="flex flex-wrap justify-between gap-x-4 gap-y-1 py-3 first:pt-0 last:pb-0"
                >
                  <span>{{ device.name ?? 'Aparelho sem nome' }}</span>
                  <span class="text-muted"> desde {{ dateTime(device.created_at) }} </span>
                </li>
              </ul>
            </section>

            <section class="flex flex-col gap-4 card p-5 sm:p-6" aria-labelledby="access-history">
              <h3 id="access-history" class="text-sm font-semibold">Histórico de acessos</h3>
              <p v-if="!logs.length && !loadingLogs" class="text-sm text-muted">
                Nada nos últimos 6 meses.
              </p>
              <!-- No celular, cada acesso vira um item; a tabela fica para telas maiores. -->
              <ul v-if="logs.length" class="flex flex-col divide-y divide-line text-sm sm:hidden">
                <li
                  v-for="entry in logs"
                  :key="entry.id"
                  class="flex flex-col gap-1 py-3 first:pt-0"
                >
                  <span
                    class="font-medium"
                    :class="{ 'text-red-700 dark:text-red-300': entry.event === 'login_failed' }"
                  >
                    {{ eventLabels[entry.event] ?? entry.event }}
                  </span>
                  <span class="text-muted tabular-nums">
                    {{ dateTime(entry.created_at) }} · {{ entry.ip ?? '—' }}
                    <template v-if="entry.agent"> · {{ entry.agent }}</template>
                  </span>
                </li>
              </ul>
              <div v-if="logs.length" class="-mx-3 hidden overflow-x-auto sm:block">
                <table class="w-full min-w-[36rem] text-start text-sm">
                  <thead class="text-xs text-muted">
                    <tr class="border-b border-line">
                      <th scope="col" class="px-3 py-3 text-start font-semibold">Quando</th>
                      <th scope="col" class="px-3 py-3 text-start font-semibold">O quê</th>
                      <th scope="col" class="px-3 py-3 text-start font-semibold">IP</th>
                      <th scope="col" class="px-3 py-3 text-start font-semibold">Navegador</th>
                    </tr>
                  </thead>
                  <tbody class="divide-y divide-line">
                    <tr v-for="entry in logs" :key="entry.id">
                      <td class="px-3 py-3 whitespace-nowrap tabular-nums">
                        {{ dateTime(entry.created_at) }}
                      </td>
                      <td
                        class="px-3 py-3"
                        :class="{
                          'text-red-700 dark:text-red-300': entry.event === 'login_failed',
                        }"
                      >
                        {{ eventLabels[entry.event] ?? entry.event }}
                      </td>
                      <td class="px-3 py-3 tabular-nums">{{ entry.ip ?? '—' }}</td>
                      <td class="px-3 py-3 text-muted">{{ entry.agent ?? '—' }}</td>
                    </tr>
                  </tbody>
                </table>
              </div>
              <BaseButton
                v-if="nextCursor || loadingLogs"
                variant="outline"
                size="sm"
                class="self-start"
                :loading="loadingLogs"
                @click="loadLogs()"
              >
                Carregar mais
              </BaseButton>
              <p v-if="logs.length" class="text-xs text-muted">
                {{ plural(logs.length, 'registro', 'registros') }} carregados.
              </p>
            </section>
          </article>
        </AsyncState>
      </div>
    </div>
  </section>
</template>
