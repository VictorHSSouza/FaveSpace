<script setup lang="ts">
import { computed, reactive, ref, watch, type Ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { catalogApi, discoverApi, profileApi } from '@/api';
import type { Franchise, Visibility } from '@/api/types';
import { useAsync } from '@/composables/useAsync';
import { useOnboarding } from '@/composables/useOnboarding';
import { useSession } from '@/composables/useSession';
import { useToast } from '@/composables/useToast';
import { errorMessage } from '@/lib/http';
import { workTitle } from '@/lib/format';
import {
  clearDraft,
  loadDraft,
  saveDraft,
  type DraftFranchise,
  type OnboardingDraft,
} from '@/lib/onboardingDraft';
import { starterAudiences } from '@/lib/privacy';
import { suggestionReason } from '@/lib/suggestions';
import AppDialog from '@/components/ui/AppDialog.vue';
import AppIcon from '@/components/ui/AppIcon.vue';
import AsyncState from '@/components/ui/AsyncState.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import CoverImage from '@/components/ui/CoverImage.vue';
import ScoreField from '@/components/ui/ScoreField.vue';
import SearchField from '@/components/ui/SearchField.vue';
import SkeletonGrid from '@/components/ui/SkeletonGrid.vue';
import AudienceOptions from '@/components/settings/AudienceOptions.vue';
import UserAvatar from '@/components/ui/UserAvatar.vue';

/** Mínimo de animes para as recomendações terem por onde começar. */
const MINIMUM = 3;
const SUGGESTED = 5;
const MAXIMUM = 20;

const route = useRoute();
const router = useRouter();
const session = useSession();
const toast = useToast();
const onboarding = useOnboarding();
const dialog = ref<InstanceType<typeof AppDialog>>();

// Atualizar a página no meio não perde o que já foi escolhido (ver lib/onboardingDraft).
const userId = session.user.value?.id;
const draft = userId ? loadDraft(userId, MAXIMUM) : null;

// Quem já escolheu quem vê o que salva (e voltou para ajustar os gostos) não responde de novo.
const asksAudience = session.user.value?.default_visibility == null;
const audience = ref<Visibility | undefined>(draft?.audience);
const steps = ['Favoritos', 'Notas', 'Pessoas', ...(asksAudience ? ['Privacidade'] : [])];
const step = ref(
  draft && draft.chosen.length >= MINIMUM ? Math.min(draft.step, steps.length) : 1,
) as Ref<OnboardingDraft['step']>;
watch(step, () => dialog.value?.scrollToTop());

// Passo 1: escolher animes (sugestões variadas ou busca).
const search = ref('');
const picks = useAsync((signal) => discoverApi.starterPicks(signal));
const results = useAsync(
  (signal) =>
    search.value.trim()
      ? catalogApi.franchises(1, search.value.trim(), signal).then((page) => page.data)
      : Promise.resolve(null),
  { watch: [search] },
);
const shown = computed(() => results.data.value ?? picks.data.value ?? []);
const chosen = reactive(
  new Map<number, DraftFranchise>(draft?.chosen.map((franchise) => [franchise.id, franchise])),
);
function toggle(franchise: Franchise) {
  if (chosen.has(franchise.id)) chosen.delete(franchise.id);
  else if (chosen.size < MAXIMUM) chosen.set(franchise.id, franchise);
}

// Passo 2: notas opcionais ('' = sem nota).
const scores = reactive(
  new Map<number, string>(
    Object.entries(draft?.scores ?? {})
      .map(([id, score]) => [Number(id), score] as const)
      .filter(([id]) => chosen.has(id)),
  ),
);

// Passo 3: pessoas para seguir.
const people = useAsync(
  (signal) => (step.value === 3 ? profileApi.suggestions(signal) : Promise.resolve(null)),
  { watch: [step] },
);
const following = reactive(new Set<number>(draft?.following));
function toggleFollow(id: number) {
  if (following.has(id)) following.delete(id);
  else following.add(id);
}

if (userId) {
  watch(
    () => ({
      step: step.value,
      chosen: [...chosen.values()].map(({ id, title, title_english, image }) => ({
        id,
        title,
        title_english,
        image,
      })),
      scores: Object.fromEntries([...scores].filter(([id]) => chosen.has(id))),
      following: [...following],
      audience: audience.value,
    }),
    (current) => saveDraft(userId, current),
  );
}

const saving = ref(false);
/** Conta nova: fechar = pular (e não volta a abrir). Ajuste de gostos: só fecha. */
function close() {
  if (onboarding.pending.value) void finish(true);
  else {
    if (userId) clearDraft(userId);
    onboarding.done();
  }
}

async function finish(skip = false) {
  saving.value = true;
  try {
    const { data } = await discoverApi.onboard(
      skip
        ? { complete: true }
        : {
            items: [...chosen.keys()].map((id) => ({
              franchise_id: id,
              score: scores.get(id) ? Number(scores.get(id)) : null,
            })),
            follow_ids: [...following],
            ...(asksAudience && { default_visibility: audience.value }),
            complete: true,
          },
    );
    if (userId) clearDraft(userId);
    if (session.user.value)
      session.user.value = {
        ...session.user.value,
        onboarded_at: data.onboarded_at,
        default_visibility: data.default_visibility,
      };
    if (!skip && data.added)
      toast.success('Sua biblioteca começou. Veja o que separamos para você.');
    onboarding.done();
    if (!skip && route.name !== 'explore') await router.push({ name: 'explore' });
  } catch (error) {
    toast.error(errorMessage(error));
  } finally {
    saving.value = false;
  }
}
</script>

<!-- Primeiro acesso: favoritos (mínimo 3) → notas, opcional → pessoas → quem pode ver. Dá para pular e voltar depois. -->
<template>
  <AppDialog
    ref="dialog"
    :open="true"
    wide
    persistent
    eyebrow="Bem-vindo"
    title="Vamos montar o seu FaveSpace."
  >
    <template #actions>
      <BaseButton variant="ghost" :disabled="saving" @click="close">
        {{ onboarding.pending.value ? 'Pular por agora' : 'Fechar' }}
      </BaseButton>
    </template>
    <div class="flex flex-col gap-6">
      <p class="text-muted">
        Escolha alguns animes que você ama. Com eles, o Explorar passa a sugerir o que combina com
        você.
      </p>

      <div class="flex flex-wrap items-center justify-between gap-4">
        <ol class="flex items-center gap-2 text-sm" aria-label="Etapas">
          <li
            v-for="(label, index) in steps"
            :key="label"
            class="flex items-center gap-2"
            :aria-current="step === index + 1 ? 'step' : undefined"
          >
            <span
              class="grid size-7 place-items-center rounded-full font-bold"
              :class="step >= index + 1 ? 'bg-brand text-on-brand' : 'bg-hover text-muted'"
            >
              {{ index + 1 }}
            </span>
            <!-- No celular só a etapa atual aparece por escrito, para caberem as quatro numa linha. -->
            <span
              :class="
                step === index + 1 ? 'font-semibold text-ink-strong' : 'text-muted max-sm:sr-only'
              "
            >
              {{ label }}
            </span>
            <span v-if="index < steps.length - 1" class="text-muted" aria-hidden="true">›</span>
          </li>
        </ol>
      </div>

      <!-- 1. Favoritos -->
      <template v-if="step === 1">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
          <SearchField v-model="search" placeholder="Buscar um anime…" class="sm:max-w-md" />
          <p class="text-sm text-muted tabular-nums" aria-live="polite">
            {{ chosen.size }} escolhido{{ chosen.size === 1 ? '' : 's' }}
            <template v-if="chosen.size < MINIMUM">· escolha pelo menos {{ MINIMUM }}</template>
            <template v-else-if="chosen.size < SUGGESTED"
              >· {{ SUGGESTED }} já dá um ótimo começo</template
            >
          </p>
        </div>
        <AsyncState
          :loading="(results.loading.value || picks.loading.value) && !shown.length"
          :error="results.error.value ?? picks.error.value"
          :empty="!shown.length"
          empty-text="Nenhum anime encontrado."
          @retry="search ? results.reload() : picks.reload()"
        >
          <template #loading><SkeletonGrid :count="12" /></template>
          <ul class="cover-grid">
            <li v-for="franchise in shown" :key="franchise.id">
              <button
                type="button"
                class="group relative flex w-full flex-col gap-2 rounded-xl text-start focus-ring"
                :aria-pressed="chosen.has(franchise.id)"
                @click="toggle(franchise)"
              >
                <span
                  class="relative block aspect-[2/3] overflow-hidden rounded-xl ring-4 transition"
                  :class="
                    chosen.has(franchise.id)
                      ? 'ring-brand'
                      : 'ring-transparent group-hover:ring-line'
                  "
                >
                  <CoverImage :src="franchise.image" :alt="workTitle(franchise)" />
                  <span
                    v-if="chosen.has(franchise.id)"
                    class="absolute end-2 top-2 grid size-8 place-items-center rounded-full bg-brand text-on-brand"
                  >
                    <AppIcon name="check" class="size-5" />
                  </span>
                </span>
                <span class="line-clamp-2 text-sm font-semibold text-ink-strong">
                  {{ workTitle(franchise) }}
                </span>
              </button>
            </li>
          </ul>
        </AsyncState>
        <div class="sticky bottom-4 flex justify-end">
          <BaseButton :disabled="chosen.size < MINIMUM" @click="step = 2">Continuar</BaseButton>
        </div>
      </template>

      <!-- 2. Notas -->
      <template v-else-if="step === 2">
        <p class="text-muted">Dê uma nota se quiser. Notas altas pesam mais nas sugestões.</p>
        <ul class="grid gap-4 md:grid-cols-2 2xl:grid-cols-3">
          <li v-for="franchise in chosen.values()" :key="franchise.id" class="flex gap-4 card p-4">
            <span class="block w-16 shrink-0 overflow-hidden rounded-lg">
              <CoverImage :src="franchise.image" :alt="workTitle(franchise)" />
            </span>
            <div class="flex min-w-0 flex-1 flex-col gap-2">
              <p class="truncate font-semibold text-ink-strong">{{ workTitle(franchise) }}</p>
              <ScoreField
                :id="`score-${franchise.id}`"
                label="Nota"
                :model-value="scores.get(franchise.id) ?? ''"
                @update:model-value="scores.set(franchise.id, $event)"
              />
            </div>
          </li>
        </ul>
        <div class="flex justify-between gap-3">
          <BaseButton variant="outline" @click="step = 1">Voltar</BaseButton>
          <BaseButton @click="step = 3">Continuar</BaseButton>
        </div>
      </template>

      <!-- 3. Pessoas -->
      <template v-else-if="step === 3">
        <p class="text-muted">
          Siga algumas pessoas para ver o que elas assistem. Também é opcional.
        </p>
        <AsyncState
          :loading="people.loading.value"
          :error="people.error.value"
          :empty="!people.data.value?.length"
          empty-text="Ainda não temos sugestões de pessoas. Você poderá encontrá-las no Explorar."
          @retry="people.reload"
        >
          <ul class="grid gap-3 md:grid-cols-2 2xl:grid-cols-3">
            <li v-for="person in people.data.value" :key="person.id">
              <button
                type="button"
                class="flex w-full items-center gap-3 card p-4 text-start focus-ring transition-colors"
                :class="following.has(person.id) && 'border-brand'"
                :aria-pressed="following.has(person.id)"
                @click="toggleFollow(person.id)"
              >
                <UserAvatar :name="person.name" :src="person.avatar" />
                <span class="min-w-0 flex-1">
                  <span class="block truncate font-semibold text-ink-strong">{{
                    person.name
                  }}</span>
                  <span class="block truncate text-xs text-muted">{{
                    suggestionReason(person.reason)
                  }}</span>
                </span>
                <span
                  class="shrink-0 rounded-full px-3 py-1 text-xs font-semibold"
                  :class="following.has(person.id) ? 'bg-brand text-on-brand' : 'bg-hover text-ink'"
                >
                  {{ following.has(person.id) ? 'Seguindo' : 'Seguir' }}
                </span>
              </button>
            </li>
          </ul>
        </AsyncState>
        <div class="flex justify-between gap-3">
          <BaseButton variant="outline" @click="step = 2">Voltar</BaseButton>
          <BaseButton v-if="asksAudience" @click="step = 4">Continuar</BaseButton>
          <BaseButton v-else :loading="saving" @click="finish()">Concluir</BaseButton>
        </div>
      </template>

      <!-- 4. Privacidade: nada vem marcado, a escolha é da pessoa. -->
      <template v-else>
        <fieldset class="flex flex-col gap-3">
          <legend class="mb-1 text-lg font-bold text-ink-strong">
            Quem pode ver o que você salva?
          </legend>
          <p class="mb-2 text-muted">
            Vale para estes animes e para o que você adicionar depois. Dá para mudar quando quiser
            em Configurações, ou em cada item.
          </p>
          <div class="grid gap-3 md:grid-cols-3">
            <AudienceOptions
              v-model="audience"
              name="onboarding-audience"
              :allowed="starterAudiences(session.user.value?.visibility)"
            />
          </div>
        </fieldset>
        <div class="flex justify-between gap-3">
          <BaseButton variant="outline" @click="step = 3">Voltar</BaseButton>
          <BaseButton :loading="saving" :disabled="!audience" @click="finish()"
            >Concluir</BaseButton
          >
        </div>
      </template>
    </div>
  </AppDialog>
</template>
