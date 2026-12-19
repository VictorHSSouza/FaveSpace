<script setup lang="ts">
import { computed, ref } from 'vue';
import { pushApi } from '@/api';
import type { PushDevice, PushPreferences } from '@/api/types';
import { useAsync } from '@/composables/useAsync';
import { useConfirm } from '@/composables/useConfirm';
import { usePush } from '@/composables/usePush';
import { useSession } from '@/composables/useSession';
import { useToast } from '@/composables/useToast';
import { formatDate, timeAgo } from '@/lib/format';
import { errorMessage } from '@/lib/http';
import SettingSwitch from '@/components/settings/SettingSwitch.vue';
import AsyncState from '@/components/ui/AsyncState.vue';
import BaseButton from '@/components/ui/BaseButton.vue';

const toast = useToast();
const { confirm } = useConfirm();
const { user } = useSession();
const { settings, support, thisDevice, load, activate, remove } = usePush();
const initial = useAsync((signal) => load(signal));

const activating = ref(false);
async function start() {
  if (!user.value) return;
  activating.value = true;
  try {
    if (await activate(user.value.id)) toast.success('Notificações ativadas neste aparelho.');
    else if (support.value !== 'denied')
      toast.error('Sem a sua permissão, o navegador não mostra notificações.');
  } catch (reason) {
    toast.error(errorMessage(reason));
  } finally {
    activating.value = false;
  }
}

const testing = ref(false);
async function test(device: PushDevice) {
  testing.value = true;
  try {
    const status = await pushApi.test(device.id);
    if (status === 'sent') toast.success('Teste enviado. Deve aparecer em alguns segundos.');
    else if (status === 'gone') {
      toast.error('O cadastro deste aparelho venceu. Ative as notificações de novo.');
      await load();
    } else toast.error('Não foi possível enviar o teste agora. Tente de novo daqui a pouco.');
  } catch (reason) {
    toast.error(errorMessage(reason));
  } finally {
    testing.value = false;
  }
}

const removing = ref<number | null>(null);
async function removeDevice(device: PushDevice) {
  const current = device.id === thisDevice.value?.id;
  const ok = await confirm({
    title: current ? 'Desativar neste aparelho?' : `Remover “${device.name ?? 'Aparelho'}”?`,
    message: 'Ele deixa de receber notificações. Você pode ativar de novo quando quiser.',
    action: current ? 'Desativar' : 'Remover',
  });
  if (!ok) return;
  removing.value = device.id;
  try {
    await remove(device.id);
    toast.success(current ? 'Notificações desativadas neste aparelho.' : 'Aparelho removido.');
  } catch (reason) {
    toast.error(errorMessage(reason));
  } finally {
    removing.value = null;
  }
}

// Cada escolha é salva na hora e vale para todos os aparelhos da conta.
const allTypes: {
  key: Exclude<keyof PushPreferences, 'hide_names'>;
  label: string;
  hint: string;
}[] = [
  { key: 'messages', label: 'Mensagens', hint: 'Quando alguém escreve para você.' },
  {
    key: 'message_requests',
    label: 'Solicitações de mensagem',
    hint: 'Quando alguém que você não segue quer conversar.',
  },
  {
    key: 'comments',
    label: 'Comentários e menções',
    hint: 'Nas suas resenhas, em respostas e quando marcam você.',
  },
  {
    key: 'follows',
    label: 'Seguidores',
    hint: 'Seguidores novos, pedidos para seguir você e pedidos aceitos.',
  },
  {
    key: 'activity',
    label: 'Novidades de quem você acompanha',
    hint: 'Resenhas e animes concluídos de quem você ligou os avisos no perfil.',
  },
  { key: 'premieres', label: 'Estreias', hint: 'Novas temporadas de animes da sua biblioteca.' },
  {
    key: 'collections',
    label: 'Coleções que você segue',
    hint: 'Quando uma delas ganha um anime ou personagem.',
  },
  {
    key: 'achievements',
    label: 'Conquistas',
    hint: 'As que dependem de outras pessoas, como chegar a 10 seguidores.',
  },
  {
    key: 'challenges',
    label: 'Desafios',
    hint: 'Desafios novos, o último dia dos que você costuma votar e os resultados.',
  },
  {
    key: 'quotes',
    label: 'Citações sugeridas',
    hint: 'Quando a moderação aprova ou recusa uma citação que você mandou.',
  },
  {
    key: 'weekly_summary',
    label: 'Resumo da semana',
    hint: 'Toda segunda, o que você fez na semana anterior. No site, chega sempre.',
  },
  {
    key: 'reactions',
    label: 'Curtidas e salvos',
    hint: 'Costumam ser muitas, por isso começam desligadas.',
  },
];
// A API diz quais avisos existem: uma opção sem efeito não aparece.
const types = computed(() =>
  allTypes.filter(({ key }) => settings.value?.preferences[key] !== undefined),
);
const saving = ref<keyof PushPreferences | null>(null);
async function toggle(key: keyof PushPreferences, event: Event) {
  const input = event.target as HTMLInputElement;
  saving.value = key;
  try {
    const saved = await pushApi.updatePreferences({ [key]: input.checked });
    if (settings.value) settings.value.preferences = saved;
  } catch (reason) {
    input.checked = !input.checked;
    toast.error(errorMessage(reason));
  } finally {
    saving.value = null;
  }
}

// Este aparelho primeiro; a API já manda os outros em ordem.
const devices = computed(() =>
  [...(settings.value?.devices ?? [])].sort(
    (a, b) => Number(b.id === thisDevice.value?.id) - Number(a.id === thisDevice.value?.id),
  ),
);
const deviceHint = (device: PushDevice) =>
  device.last_used_at
    ? `Último aviso ${timeAgo(device.last_used_at)}`
    : `Ativado em ${formatDate(device.created_at)}`;
</script>

<template>
  <div class="flex flex-col divide-y divide-line">
    <AsyncState
      :loading="initial.loading.value && !settings"
      :error="settings ? '' : initial.error.value"
      @retry="initial.reload"
    >
      <template v-if="settings">
        <section class="flex flex-col items-start gap-4 py-8" aria-live="polite">
          <h3 class="text-lg font-bold">Neste aparelho</h3>
          <p v-if="!settings.enabled" class="text-muted">
            As notificações no aparelho ainda não estão disponíveis. Os avisos continuam no sino do
            site.
          </p>
          <template v-else-if="thisDevice">
            <p class="text-muted">Ativadas. Este aparelho recebe os avisos escolhidos abaixo.</p>
            <div class="flex flex-wrap gap-3">
              <BaseButton icon="bell" :loading="testing" @click="test(thisDevice)">
                Enviar um teste
              </BaseButton>
              <BaseButton
                variant="outline"
                :loading="removing === thisDevice.id"
                @click="removeDevice(thisDevice)"
              >
                Desativar
              </BaseButton>
            </div>
          </template>
          <template v-else-if="support === 'ready'">
            <p class="text-muted">
              O navegador vai pedir a sua permissão. Em um aparelho que outras pessoas usam, prefira
              não ativar.
            </p>
            <BaseButton icon="bell" :loading="activating" @click="start">
              Ativar neste aparelho
            </BaseButton>
            <p v-if="activating" class="text-sm text-muted">
              Na primeira vez, o navegador pode levar até um minuto.
            </p>
          </template>
          <template v-else-if="support === 'denied'">
            <p class="text-muted">
              As notificações do FaveSpace estão bloqueadas neste navegador. Para liberar:
            </p>
            <ol class="flex list-decimal flex-col gap-2 ps-5">
              <li>
                Abra as permissões do site: no computador, pelo ícone ao lado do endereço; no
                celular, nas configurações do aparelho, em Notificações.
              </li>
              <li>Mude “Notificações” para “Permitir”.</li>
              <li>Volte aqui e recarregue a página.</li>
            </ol>
          </template>
          <template v-else-if="support === 'install'">
            <p class="text-muted">
              No iPhone e no iPad, as notificações só funcionam com o FaveSpace instalado. Instale,
              abra pelo ícone novo e volte a esta página.
            </p>
            <BaseButton :to="{ name: 'app-settings' }" icon="download"
              >Ver como instalar</BaseButton
            >
          </template>
          <p v-else-if="support === 'insecure'" class="text-muted">
            Este endereço não usa HTTPS, e os navegadores só permitem notificações em sites seguros.
          </p>
          <p v-else class="text-muted">
            Este navegador não tem notificações. Tente uma versão atual do Chrome, Edge, Firefox ou
            Safari, fora da navegação privada.
          </p>
        </section>

        <section class="flex flex-col gap-4 py-8">
          <div>
            <h3 class="text-lg font-bold">O que avisar</h3>
            <p class="text-sm text-muted">Vale para todos os seus aparelhos.</p>
          </div>
          <div class="flex flex-col">
            <SettingSwitch
              v-for="type in types"
              :key="type.key"
              :label="type.label"
              :hint="type.hint"
              :checked="!!settings.preferences[type.key]"
              :disabled="saving === type.key"
              @change="toggle(type.key, $event)"
            />
          </div>
        </section>

        <section class="flex flex-col gap-4 py-8">
          <h3 class="text-lg font-bold">Tela bloqueada</h3>
          <SettingSwitch
            label="Esconder nomes"
            hint="O aviso não diz quem foi. O texto das mensagens nunca aparece, com ou sem esta opção."
            :checked="settings.preferences.hide_names"
            :disabled="saving === 'hide_names'"
            @change="toggle('hide_names', $event)"
          />
        </section>

        <section v-if="devices.length" class="flex flex-col gap-4 py-8">
          <div>
            <h3 class="text-lg font-bold">Seus aparelhos</h3>
            <p class="text-sm text-muted">Remova os que você não usa ou não reconhece.</p>
          </div>
          <ul class="flex flex-col divide-y divide-line">
            <li
              v-for="device in devices"
              :key="device.id"
              class="flex items-center justify-between gap-4 py-3"
            >
              <div class="min-w-0">
                <p class="font-medium wrap-break-word">
                  {{ device.name ?? 'Aparelho' }}
                  <span v-if="device.id === thisDevice?.id" class="text-sm text-accent">
                    · este aparelho
                  </span>
                </p>
                <p class="text-sm text-muted">{{ deviceHint(device) }}</p>
              </div>
              <BaseButton
                size="sm"
                variant="ghost"
                :loading="removing === device.id"
                :aria-label="`Remover ${device.name ?? 'aparelho'}`"
                @click="removeDevice(device)"
              >
                Remover
              </BaseButton>
            </li>
          </ul>
        </section>
      </template>
    </AsyncState>
  </div>
</template>
