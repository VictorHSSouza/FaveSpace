<script setup lang="ts">
import { ref } from 'vue';
import { teamApi, type StaffRole, type TeamMember } from '@/api';
import { useAction, useAsync } from '@/composables/useAsync';
import { useConfirm } from '@/composables/useConfirm';
import { useSession } from '@/composables/useSession';
import { useToast } from '@/composables/useToast';
import { errorMessage, translateValidation } from '@/lib/http';
import { plural } from '@/lib/format';
import AsyncState from '@/components/ui/AsyncState.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import FormAlert from '@/components/ui/FormAlert.vue';
import PageHero from '@/components/ui/PageHero.vue';
import UserAvatar from '@/components/ui/UserAvatar.vue';
import AdminNav from '@/components/layout/AdminNav.vue';

/**
 * Quem cuida do site. Pela tela, o admin só dá ou tira moderador; admin e editor mudam pelo
 * comando `users:role` no servidor.
 */
const roleLabels: Record<StaffRole, string> = {
  admin: 'Admin',
  editor: 'Editor',
  moderator: 'Moderador',
};

/** O que cada papel pode fazer, para a coluna ao lado da lista. */
const roleGuide: { role: StaffRole; text: string; note?: string }[] = [
  {
    role: 'admin',
    text: 'Faz tudo: equipe, acessos, catálogo, citações, sinopses, denúncias e desafios.',
    note: 'Muda só pelo comando users:role no servidor.',
  },
  {
    role: 'moderator',
    text: 'Vê as denúncias, apaga o conteúdo denunciado, suspende contas e aprova desafios. Não suspende admin nem outro moderador.',
    note: 'Não mexe no catálogo, nas citações nem nas sinopses, e não vê e-mails nem IPs.',
  },
  {
    role: 'editor',
    text: 'Importa animes e personagens para o catálogo.',
    note: 'Muda só pelo comando users:role no servidor.',
  },
];

const toast = useToast();
const { confirm } = useConfirm();
const { user } = useSession();
const team = useAsync((signal) => teamApi.list(signal));

const username = ref('');
const add = useAction(teamApi.addModerator);
async function submit() {
  const member = await add.run(username.value.trim());
  if (!member) return;
  username.value = '';
  toast.success(`@${member.username} agora é moderador.`);
  await team.reload();
}

const removing = ref<number | null>(null);
async function remove(member: TeamMember) {
  const ok = await confirm({
    title: `Tirar a moderação de @${member.username}?`,
    message: 'A conta continua no site, mas deixa de ver as denúncias e a moderação de desafios.',
    action: 'Tirar moderação',
    danger: true,
  });
  if (!ok) return;
  removing.value = member.id;
  try {
    await teamApi.removeModerator(member.id);
    toast.success(`@${member.username} deixou de ser moderador.`);
    await team.reload();
  } catch (error) {
    toast.error(errorMessage(error));
  } finally {
    removing.value = null;
  }
}
</script>

<template>
  <section class="flex flex-col divide-y divide-line page-x py-8 md:py-10">
    <AdminNav />
    <PageHero
      class="pt-8"
      eyebrow="Administração"
      title="Equipe"
      subtitle="Quem cuida do site. Pela tela você dá ou tira a moderação de uma conta."
    />
    <div class="grid items-start gap-8 pt-6 lg:grid-cols-[minmax(0,1fr)_20rem] lg:gap-12">
      <div class="flex min-w-0 flex-col gap-8">
        <form class="flex flex-col gap-3" @submit.prevent="submit">
          <label for="team-username" class="text-sm font-semibold">Novo moderador</label>
          <div class="flex flex-col gap-2 sm:flex-row">
            <input
              id="team-username"
              v-model="username"
              required
              maxlength="30"
              autocomplete="off"
              spellcheck="false"
              placeholder="@nome_de_usuario"
              class="min-w-0 flex-1 rounded-lg border-2 border-line bg-canvas p-3 focus-ring"
            />
            <BaseButton type="submit" :loading="add.pending.value" :disabled="!username.trim()">
              Tornar moderador
            </BaseButton>
          </div>
          <FormAlert v-if="add.error.value">
            {{
              add.fields.value.username?.[0]
                ? translateValidation(add.fields.value.username[0])
                : add.error.value
            }}
          </FormAlert>
        </form>

        <div class="flex flex-col gap-2">
          <h2 class="flex items-baseline justify-between gap-4 text-sm font-semibold">
            Na equipe
            <span v-if="team.data.value" class="font-normal text-muted tabular-nums">
              {{ plural(team.data.value.length, 'pessoa', 'pessoas') }}
            </span>
          </h2>
          <AsyncState
            :loading="team.loading.value && !team.data.value"
            :error="team.error.value"
            @retry="team.reload"
          >
            <ul class="flex flex-col divide-y divide-line">
              <li
                v-for="member in team.data.value"
                :key="member.id"
                class="flex items-center gap-4 py-4"
              >
                <UserAvatar :name="member.name" :src="member.avatar" size="sm" />
                <div class="flex min-w-0 flex-1 flex-col">
                  <RouterLink
                    :to="`/perfil/${member.id}`"
                    class="truncate font-semibold focus-ring hover:underline"
                  >
                    {{ member.name }}
                  </RouterLink>
                  <span class="truncate text-sm text-muted">
                    @{{ member.username }} ·
                    {{ member.roles.map((role) => roleLabels[role]).join(', ') }}
                  </span>
                </div>
                <BaseButton
                  v-if="member.roles.includes('moderator') && member.id !== user?.id"
                  variant="outline"
                  size="sm"
                  :loading="removing === member.id"
                  @click="remove(member)"
                >
                  Tirar moderação
                </BaseButton>
              </li>
            </ul>
          </AsyncState>
        </div>
      </div>

      <aside class="flex flex-col gap-5 card p-6 lg:sticky lg:top-8" aria-labelledby="team-roles">
        <h2 id="team-roles" class="text-lg font-bold text-ink-strong">O que cada papel faz</h2>
        <dl class="flex flex-col gap-5">
          <div v-for="item in roleGuide" :key="item.role" class="flex flex-col gap-1">
            <dt class="text-sm font-semibold text-ink-strong">{{ roleLabels[item.role] }}</dt>
            <dd class="text-sm text-ink">{{ item.text }}</dd>
            <dd v-if="item.note" class="text-xs text-muted">{{ item.note }}</dd>
          </div>
        </dl>
      </aside>
    </div>
  </section>
</template>
