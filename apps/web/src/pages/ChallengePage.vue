<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { challengeApi } from '@/api';
import type { ChallengeEntry } from '@/api/types';
import { useAsync } from '@/composables/useAsync';
import { useSession } from '@/composables/useSession';
import { useToast } from '@/composables/useToast';
import { formatDate, plural } from '@/lib/format';
import { errorMessage } from '@/lib/http';
import { challengeFormat, groupName, groupOrigin } from '@/lib/challenges';
import AppIcon from '@/components/ui/AppIcon.vue';
import AsyncState from '@/components/ui/AsyncState.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import CoverImage from '@/components/ui/CoverImage.vue';
import ChallengeRanking from '@/components/challenge/ChallengeRanking.vue';
import TopEditor from '@/components/challenge/TopEditor.vue';
import ShareTopDialog from '@/components/challenge/ShareTopDialog.vue';

const props = defineProps<{ slug: string }>();
const { isVerified, user } = useSession();
const sharing = ref(false);
const toast = useToast();

const challenge = useAsync((signal) => challengeApi.show(props.slug, signal), {
  watch: [() => props.slug],
});
// Depois de salvar, o meu Top novo fica aqui (useAsync é raso).
const saved = ref<ChallengeEntry | null>();
watch(challenge.data, () => (saved.value = undefined));
const entry = computed(() =>
  saved.value !== undefined ? saved.value : (challenge.data.value?.viewer_entry ?? null),
);
const editing = ref(false);
const showEditor = computed(
  () => !!challenge.data.value?.is_open && (editing.value || !entry.value) && isVerified.value,
);
const rankingVisible = computed(
  () => !!entry.value || (!!challenge.data.value && !challenge.data.value.is_open),
);

const ranking = ref<InstanceType<typeof ChallengeRanking>>();
function onSaved(value: ChallengeEntry) {
  saved.value = value;
  editing.value = false;
  void ranking.value?.reload();
  window.scrollTo({ top: 0, behavior: 'smooth' });
}

const removing = ref(false);
async function removeVote() {
  removing.value = true;
  try {
    await challengeApi.remove(props.slug);
    saved.value = null;
    toast.info('Seu voto foi apagado.');
  } catch (error) {
    toast.error(errorMessage(error));
  } finally {
    removing.value = false;
  }
}

const meta = computed(() => {
  const data = challenge.data.value;
  if (!data) return '';
  // O total vem do servidor; meu voto novo (ou apagado) entra na conta sem recarregar.
  const votes = (data.entries_count ?? 0) - (data.viewer_entry ? 1 : 0) + (entry.value ? 1 : 0);
  const parts = [challengeFormat(data), plural(votes, 'voto', 'votos')];
  if (data.ends_at)
    parts.push(
      data.is_open ? `até ${formatDate(data.ends_at)}` : `encerrado em ${formatDate(data.ends_at)}`,
    );
  else if (!data.is_open) parts.push('encerrado');
  return parts.join(' · ');
});
</script>

<template>
  <section class="flex flex-col gap-10 page-x py-8 md:py-10">
    <AsyncState
      page
      :loading="challenge.loading.value && !challenge.data.value"
      :error="challenge.error.value"
      @retry="challenge.reload"
    >
      <template v-if="challenge.data.value">
        <header class="flex flex-col gap-3 border-b border-line pb-10">
          <RouterLink
            :to="{ name: 'challenges' }"
            class="tap self-start text-sm text-muted hover:text-accent"
          >
            ← Desafios
          </RouterLink>
          <p class="mt-2 text-xs font-bold tracking-widest text-accent uppercase">{{ meta }}</p>
          <h1 class="text-2xl font-bold text-ink-strong md:text-4xl">
            {{ challenge.data.value.title }}
          </h1>
          <p v-if="challenge.data.value.description" class="max-w-2xl text-lg text-muted">
            {{ challenge.data.value.description }}
          </p>
          <p v-if="challenge.data.value.suggested_by" class="text-sm text-muted">
            Sugerido por
            <RouterLink
              :to="{ name: 'profile', params: { id: challenge.data.value.suggested_by.id } }"
              class="font-semibold text-ink hover:text-accent"
            >
              {{ challenge.data.value.suggested_by.name }}
            </RouterLink>
          </p>
          <p
            v-if="challenge.data.value.status === 'suggested'"
            class="self-start rounded-full bg-hover px-3 py-1 text-sm text-muted"
          >
            Sua sugestão está esperando a moderação.
          </p>
        </header>

        <!-- Coluna de largura fixa no celular: nomes longos (trios) não empurram a página para os lados. -->
        <div
          class="grid grid-cols-[minmax(0,1fr)] gap-12 xl:grid-cols-[minmax(0,3fr)_minmax(0,2fr)]"
        >
          <!-- Votar ou ver o meu Top -->
          <div class="flex flex-col gap-6">
            <template v-if="showEditor">
              <div>
                <h2 class="text-lg font-bold md:text-xl">
                  {{ entry ? 'Editar meu Top' : 'Monte seu Top' }}
                </h2>
                <p class="text-sm text-muted">
                  O 1º lugar vale 5 pontos, o 2º vale 4 e assim por diante. O ranking aparece quando
                  você enviar.
                </p>
              </div>
              <TopEditor
                :key="entry?.updated_at ?? 'new'"
                :challenge="{ ...challenge.data.value, viewer_entry: entry }"
                @saved="onSaved"
                @cancel="editing = false"
              />
            </template>
            <template v-else-if="entry">
              <div class="flex flex-wrap items-end justify-between gap-3">
                <h2 class="text-lg font-bold md:text-xl">Meu Top</h2>
                <div class="flex flex-wrap gap-2">
                  <BaseButton icon="share" variant="outline" size="sm" @click="sharing = true">
                    Compartilhar
                  </BaseButton>
                  <BaseButton
                    v-if="challenge.data.value.is_open"
                    icon="pencil"
                    variant="outline"
                    size="sm"
                    @click="editing = true"
                  >
                    Editar
                  </BaseButton>
                  <BaseButton
                    v-if="challenge.data.value.is_open"
                    icon="trash"
                    variant="danger"
                    size="sm"
                    :loading="removing"
                    @click="removeVote"
                  >
                    Apagar voto
                  </BaseButton>
                </div>
              </div>
              <ol class="flex flex-col gap-3">
                <li
                  v-for="pick in entry.picks"
                  :key="pick.group_key"
                  class="flex items-center gap-4 rounded-xl border-2 p-3"
                  :class="pick.position === 1 ? 'border-brand-strong/60 bg-brand/5' : 'border-line'"
                >
                  <span
                    class="grid size-10 shrink-0 place-items-center rounded-full text-lg font-black"
                    :class="pick.position === 1 ? 'bg-brand text-on-brand' : 'bg-hover'"
                  >
                    {{ pick.position }}º
                  </span>
                  <div class="flex shrink-0 -space-x-3">
                    <CoverImage
                      v-for="character in pick.characters"
                      :key="character.id"
                      :src="character.image"
                      :alt="character.name"
                      class="aspect-2/3 w-12 rounded-md text-[10px] ring-2 ring-canvas"
                    />
                  </div>
                  <div class="min-w-0 flex-1">
                    <p class="line-clamp-2 font-semibold">{{ groupName(pick.characters) }}</p>
                    <p class="truncate text-xs text-muted">{{ groupOrigin(pick.characters) }}</p>
                  </div>
                </li>
              </ol>
              <p
                v-if="entry.caption"
                class="border-s-2 border-brand-strong ps-4 font-serif text-lg"
              >
                {{ entry.caption }}
              </p>
            </template>
            <p v-else-if="!challenge.data.value.is_open" class="text-muted">
              Este desafio foi encerrado. Veja o resultado final ao lado.
            </p>
            <p v-else class="text-muted">Confirme seu e-mail para votar.</p>
          </div>

          <!-- Ranking (depois de votar, ou no desafio encerrado) -->
          <div>
            <ChallengeRanking v-if="rankingVisible" ref="ranking" :slug="slug" />
            <div
              v-else
              class="flex flex-col items-center gap-3 rounded-xl border-2 border-dashed border-line p-8 text-center"
            >
              <span class="grid size-12 place-items-center rounded-full bg-brand/20 text-accent">
                <AppIcon name="lock" class="size-5" />
              </span>
              <p class="font-semibold">O ranking aparece depois do seu voto.</p>
              <p class="text-sm text-muted">
                Assim ninguém vai na onda dos outros. Monte seu Top e descubra quem está ganhando.
              </p>
            </div>
          </div>
        </div>
      </template>
      <ShareTopDialog
        v-if="challenge.data.value && entry"
        :open="sharing"
        :slug="slug"
        :title="challenge.data.value.title"
        :picks="entry.picks"
        :caption="entry.caption"
        :author="user?.username ? `@${user.username}` : (user?.name ?? '')"
        @close="sharing = false"
      />
    </AsyncState>
  </section>
</template>
