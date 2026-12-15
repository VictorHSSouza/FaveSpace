<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { privacyApi, profileApi } from '@/api';
import type { CloseFriend, MessagePrivacy, PersonSummary, Visibility } from '@/api/types';
import { useAsync } from '@/composables/useAsync';
import { useSession } from '@/composables/useSession';
import { useToast } from '@/composables/useToast';
import { audiences } from '@/lib/format';
import { errorMessage } from '@/lib/http';
import AppDialog from '@/components/ui/AppDialog.vue';
import AsyncState from '@/components/ui/AsyncState.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import PageHero from '@/components/ui/PageHero.vue';
import SearchField from '@/components/ui/SearchField.vue';
import UserRow from '@/components/social/UserRow.vue';

const toast = useToast();
const { user } = useSession();

type Profile = 'public' | 'private';
const order: Visibility[] = ['public', 'followers', 'friends', 'close_friends', 'private'];
/** Mesma regra da API: perfil público não usa "seguidores"; privado não usa "todo mundo". */
const allowedFor = (profile: Profile) =>
  order.filter((value) => value !== (profile === 'private' ? 'public' : 'followers'));

// Formulário: começa com o que está salvo e só envia o que mudou.
const settings = useAsync((signal) => privacyApi.get(signal));
const profile = ref<Profile>('public');
const audience = ref<Visibility>('private');
const applyToExisting = ref(false);
watch(settings.data, (saved) => {
  if (!saved) return;
  profile.value = saved.visibility;
  audience.value = saved.default_visibility;
  applyToExisting.value = false;
});
const allowed = computed(() => allowedFor(profile.value));
// Ao trocar o perfil, a audiência equivalente substitui a que deixou de valer.
watch(profile, (value) => {
  if (allowed.value.includes(audience.value)) return;
  audience.value = value === 'private' ? 'followers' : 'public';
});
const dirty = computed(() => {
  const saved = settings.data.value;
  return (
    !!saved &&
    (saved.visibility !== profile.value ||
      saved.default_visibility !== audience.value ||
      applyToExisting.value)
  );
});

const saving = ref(false);
const confirming = ref(false);
async function save() {
  if (applyToExisting.value && !confirming.value) {
    confirming.value = true;
    return;
  }
  confirming.value = false;
  saving.value = true;
  const applied = applyToExisting.value;
  try {
    const saved = settings.data.value;
    settings.data.value = await privacyApi.update({
      ...(saved?.visibility !== profile.value && { visibility: profile.value }),
      default_visibility: audience.value,
      ...(applied && { apply_to_existing: true }),
    });
    toast.success(
      applied
        ? `Pronto: tudo o que você já tem agora é visível para “${audiences[audience.value].label}”.`
        : 'Privacidade atualizada.',
    );
  } catch (error) {
    toast.error(errorMessage(error));
  } finally {
    saving.value = false;
  }
}

// Mensagens: quem pode começar uma conversa. Salva na hora; não mexe nas conversas existentes.
const messageOptions: { value: MessagePrivacy; label: string; hint: string }[] = [
  {
    value: 'everyone',
    label: 'Todo mundo',
    hint: 'Quem você não segue cai em Solicitações e só manda uma mensagem até você aceitar.',
  },
  { value: 'following', label: 'Só quem eu sigo', hint: 'Outras pessoas não conseguem começar.' },
  { value: 'nobody', label: 'Ninguém', hint: 'Ninguém começa conversas novas com você.' },
];
const savingMessages = ref(false);
async function changeMessagePrivacy(value: MessagePrivacy) {
  const previous = settings.data.value?.message_privacy;
  if (!settings.data.value || previous === value) return;
  settings.data.value.message_privacy = value;
  savingMessages.value = true;
  try {
    const saved = await privacyApi.update({ message_privacy: value });
    settings.data.value.message_privacy = saved.message_privacy;
    toast.success('Preferência de mensagens salva.');
  } catch (error) {
    settings.data.value.message_privacy = previous ?? 'everyone';
    toast.error(errorMessage(error));
  } finally {
    savingMessages.value = false;
  }
}

// Leitura: salva na hora, fora do formulário de audiência. A sessão guarda a preferência
// para os avisos de spoiler do site inteiro.
const savingSpoilers = ref(false);
async function toggleSpoilers(event: Event) {
  const input = event.target as HTMLInputElement;
  savingSpoilers.value = true;
  try {
    const saved = await privacyApi.update({ show_spoilers: input.checked });
    if (settings.data.value) settings.data.value.show_spoilers = saved.show_spoilers;
    if (user.value) user.value = { ...user.value, show_spoilers: saved.show_spoilers };
    toast.success(
      saved.show_spoilers ? 'Spoilers aparecem sem aviso.' : 'Spoilers voltam a ter aviso.',
    );
  } catch (error) {
    input.checked = !input.checked;
    toast.error(errorMessage(error));
  } finally {
    savingSpoilers.value = false;
  }
}

// Amigos próximos: escolhidos entre quem já segue você.
const friends = useAsync((signal) => privacyApi.closeFriends(1, signal));
const members = ref<CloseFriend[]>([]);
watch(friends.data, (page) => (members.value = page?.data ?? []));
const adding = ref(false);
const filter = ref('');
const followers = useAsync(
  async (signal) => {
    if (!adding.value || !user.value) return [];
    const pages = await Promise.all(
      [1, 2, 3].map((n) => profileApi.followers(user.value!.id, n, signal)),
    );
    return pages.flatMap((page) => page.data);
  },
  { watch: [adding], immediate: false },
);
const candidates = computed(() => {
  const taken = new Set(members.value.map((item) => item.member.id));
  const text = filter.value.trim().toLowerCase();
  const seen = new Set<number>();
  return (followers.data.value ?? []).filter((person) => {
    if (taken.has(person.id) || seen.has(person.id)) return false;
    seen.add(person.id);
    return !text || `${person.name} ${person.username ?? ''}`.toLowerCase().includes(text);
  });
});
const busy = ref(new Set<number>());
async function addFriend(person: PersonSummary) {
  busy.value = new Set(busy.value).add(person.id);
  try {
    await privacyApi.addCloseFriend(person.id);
    await friends.reload();
    toast.success(`${person.name} entrou nos seus amigos próximos.`);
  } catch (error) {
    toast.error(errorMessage(error));
  } finally {
    const next = new Set(busy.value);
    next.delete(person.id);
    busy.value = next;
  }
}
async function removeFriend(item: CloseFriend) {
  const before = members.value;
  members.value = before.filter((member) => member.id !== item.id);
  try {
    await privacyApi.removeCloseFriend(item.id);
  } catch (error) {
    members.value = before;
    toast.error(errorMessage(error));
  }
}

const choice =
  'flex cursor-pointer items-start gap-3 rounded-xl border-2 border-line p-4 transition-colors hover:bg-hover has-checked:border-brand-strong has-checked:bg-brand/10 has-focus-visible:ring-2 has-focus-visible:ring-brand-strong';
</script>

<template>
  <section class="flex flex-col divide-y divide-line page-x py-12 md:py-16">
    <PageHero
      eyebrow="Privacidade"
      title="Quem vê o quê."
      subtitle="Escolha se seu perfil é aberto e quem vê os animes, personagens e resenhas que você adiciona."
    >
      <template #actions>
        <BaseButton :to="{ name: 'profile' }" icon="user" variant="outline">Ver perfil</BaseButton>
      </template>
    </PageHero>

    <AsyncState
      :loading="settings.loading.value && !settings.data.value"
      :error="settings.error.value"
      @retry="settings.reload"
    >
      <form class="flex max-w-3xl flex-col gap-10 py-8" @submit.prevent="save">
        <fieldset class="flex flex-col gap-3">
          <legend class="mb-3 text-xl font-bold">Perfil</legend>
          <div class="grid gap-3 sm:grid-cols-2">
            <label :class="choice">
              <input v-model="profile" type="radio" value="public" class="mt-1 accent-lime-600" />
              <span>
                <span class="block font-semibold">Público</span>
                <span class="text-sm text-muted">
                  Qualquer pessoa pode seguir você na hora, sem pedir.
                </span>
              </span>
            </label>
            <label :class="choice">
              <input v-model="profile" type="radio" value="private" class="mt-1 accent-lime-600" />
              <span>
                <span class="block font-semibold">Privado</span>
                <span class="text-sm text-muted">
                  Você aprova cada pedido para seguir. Quem não segue vê só seu nome e foto.
                </span>
              </span>
            </label>
          </div>
        </fieldset>

        <fieldset class="flex flex-col gap-3">
          <legend class="mb-1 text-xl font-bold">Quem vê o que você adiciona</legend>
          <p class="mb-2 text-sm text-muted">
            Vale para os próximos animes, personagens e resenhas que você salvar.
          </p>
          <div class="grid gap-3 sm:grid-cols-2">
            <label v-for="value in allowed" :key="value" :class="choice">
              <input
                v-model="audience"
                type="radio"
                :value="value"
                name="audience"
                class="mt-1 accent-lime-600"
              />
              <span>
                <span class="block font-semibold">{{ audiences[value].label }}</span>
                <span class="text-sm text-muted">{{ audiences[value].hint }}</span>
              </span>
            </label>
          </div>
          <label class="mt-2 flex items-start gap-3 text-sm">
            <input v-model="applyToExisting" type="checkbox" class="mt-0.5 accent-lime-600" />
            <span>
              Aplicar também ao que eu já tenho
              <span class="block text-muted">
                Troca a visibilidade de toda a sua biblioteca, personagens e resenhas de uma vez.
              </span>
            </span>
          </label>
        </fieldset>

        <div class="flex items-center gap-4">
          <BaseButton type="submit" :loading="saving" :disabled="!dirty">Salvar</BaseButton>
          <p v-if="!dirty" class="text-sm text-muted">Tudo salvo.</p>
        </div>
      </form>
    </AsyncState>

    <section v-if="settings.data.value" class="flex max-w-3xl flex-col gap-3 py-8">
      <h2 class="text-xl font-bold">Leitura</h2>
      <label class="flex items-start gap-3 text-sm">
        <input
          type="checkbox"
          class="mt-0.5 accent-lime-600"
          :checked="settings.data.value.show_spoilers"
          :disabled="savingSpoilers"
          @change="toggleSpoilers"
        />
        <span>
          Mostrar spoilers sem aviso
          <span class="block text-muted">
            Resenhas, comentários e citações marcados como spoiler aparecem direto, sem o botão
            “mostrar”.
          </span>
        </span>
      </label>
    </section>

    <section v-if="settings.data.value" class="flex max-w-3xl flex-col gap-3 py-8">
      <h2 class="text-xl font-bold">Mensagens</h2>
      <fieldset class="flex flex-col gap-3" :disabled="savingMessages">
        <legend class="mb-1 text-sm text-muted">Quem pode começar uma conversa com você</legend>
        <label
          v-for="option in messageOptions"
          :key="option.value"
          class="flex items-start gap-3 text-sm"
        >
          <input
            type="radio"
            name="message-privacy"
            class="mt-0.5 accent-lime-600"
            :value="option.value"
            :checked="settings.data.value.message_privacy === option.value"
            @change="changeMessagePrivacy(option.value)"
          />
          <span>
            {{ option.label }}
            <span class="block text-muted">{{ option.hint }}</span>
          </span>
        </label>
        <p class="text-sm text-muted">
          Vale para conversas novas. Para parar uma conversa que já existe, bloqueie a pessoa.
        </p>
      </fieldset>
    </section>

    <section class="flex max-w-3xl flex-col gap-4 py-10">
      <header class="flex flex-wrap items-end justify-between gap-4">
        <div>
          <h2 class="text-xl font-bold">Amigos próximos</h2>
          <p class="text-sm text-muted">
            Quem vê o que você marcar como “Amigos próximos”. Só dá para incluir quem já segue você,
            e a pessoa não é avisada.
          </p>
        </div>
        <BaseButton
          :variant="adding ? 'ghost' : 'outline'"
          :icon="adding ? undefined : 'plus'"
          @click="adding = !adding"
        >
          {{ adding ? 'Fechar' : 'Adicionar' }}
        </BaseButton>
      </header>

      <div v-if="adding" class="flex flex-col gap-2 rounded-xl border-2 border-line p-4">
        <SearchField v-model="filter" quiet placeholder="Filtrar seus seguidores…" />
        <AsyncState
          :loading="followers.loading.value"
          :error="followers.error.value"
          :empty="!candidates.length"
          :empty-text="
            filter ? 'Ninguém com esse nome.' : 'Todos os seus seguidores já estão na lista.'
          "
          @retry="followers.reload"
        >
          <ul class="flex max-h-80 flex-col overflow-y-auto">
            <UserRow v-for="person in candidates" :key="person.id" :person="person">
              <BaseButton size="sm" :loading="busy.has(person.id)" @click="addFriend(person)">
                Adicionar
              </BaseButton>
            </UserRow>
          </ul>
        </AsyncState>
      </div>

      <AsyncState
        :loading="friends.loading.value && !friends.data.value"
        :error="friends.error.value"
        :empty="!members.length"
        empty-text="Sua lista está vazia."
        @retry="friends.reload"
      >
        <ul class="flex flex-col">
          <UserRow v-for="item in members" :key="item.id" :person="item.member">
            <BaseButton size="sm" variant="ghost" @click="removeFriend(item)">Remover</BaseButton>
          </UserRow>
        </ul>
      </AsyncState>
    </section>

    <AppDialog
      :open="confirming"
      title="Aplicar a tudo que você já tem?"
      eyebrow="Privacidade"
      @close="confirming = false"
    >
      <p class="text-sm">
        Toda a sua biblioteca, seus personagens e suas resenhas passam a ser visíveis para
        <strong>“{{ audiences[audience].label }}”</strong>. Itens que você deixou com outra
        visibilidade também mudam.
      </p>
      <div class="flex justify-end gap-2">
        <BaseButton variant="ghost" @click="confirming = false">Cancelar</BaseButton>
        <BaseButton :loading="saving" @click="save">Aplicar a tudo</BaseButton>
      </div>
    </AppDialog>
  </section>
</template>
