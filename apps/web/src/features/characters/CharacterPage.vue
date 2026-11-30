<script setup lang="ts">
import { computed, ref } from 'vue';
import { useRoute } from 'vue-router';
import { useCharacter, useOwnCharacterEntry } from './queries';
import { useCharacterActions } from './useCharacterActions';
import { canWrite } from '../auth/session';
import CharacterEditor from './CharacterEditor.vue';
import CharacterHistory from './CharacterHistory.vue';
import CharacterQuotes from '../quotes/CharacterQuotes.vue';
import TierBadge from '../tiers/TierBadge.vue';
import ReviewExcerpt from '../../components/work/ReviewExcerpt.vue';
import LibraryScore from '../lists/LibraryScore.vue';
import CoverImage from '../../components/ui/CoverImage.vue';
import AppButton from '../../components/ui/AppButton.vue';
import AsyncState from '../../components/ui/AsyncState.vue';
import ConfirmDialog from '../../components/ui/ConfirmDialog.vue';
import FieldErrors from '../../components/ui/FieldErrors.vue';
const id = Number(useRoute().params.id);
const character = useCharacter(id);
const own = useOwnCharacterEntry(
  id,
  computed(() => character.data.value?.name),
);
const editing = ref(false),
  deleting = ref(false),
  history = ref(false);
const { busy, error, remove } = useCharacterActions();
async function removeEntry() {
  if (await remove(own.data.value!.id)) deleting.value = false;
}
</script>
<template>
  <nav aria-label="Caminho" class="mb-10 text-sm text-muted">
    <RouterLink to="/personagens" class="hover:text-accent">← Personagens</RouterLink
    ><span class="mx-3">/</span>{{ character.data.value?.name }}
  </nav>
  <AsyncState
    :loading="character.isPending.value"
    :error="character.error.value"
    @retry="character.refetch()"
    ><template v-if="character.data.value"
      ><header class="flex flex-col items-start gap-8 sm:flex-row">
        <CoverImage
          class="aspect-[2/3] h-auto w-44 rounded-xl sm:w-60"
          :src="character.data.value.image"
          :title="character.data.value.name"
          priority
        />
        <div class="min-w-0">
          <p class="mb-3 text-sm font-semibold text-accent">PERSONAGEM</p>
          <h1 class="text-3xl font-bold wrap-anywhere sm:text-5xl">
            {{ character.data.value.name }}
          </h1>
          <p v-if="character.data.value.name_kanji" class="mt-3 text-muted">
            {{ character.data.value.name_kanji }}
          </p>
          <p class="mt-6 max-w-3xl wrap-anywhere whitespace-pre-wrap text-muted">
            {{ character.data.value.about || 'Biografia não disponível.' }}
          </p>
          <AppButton
            class="mt-6"
            variant="primary"
            :disabled="own.isPending.value || !!own.error.value || !canWrite()"
            @click="editing = true"
            >{{ own.data.value ? 'Editar personagem' : 'Adicionar à minha biblioteca' }}</AppButton
          >
        </div>
      </header>
      <AsyncState v-if="own.error.value" :error="own.error.value" @retry="own.refetch()" />
      <section
        v-if="own.data.value"
        class="my-10 rounded-xl border border-line bg-linear-to-br from-subtle to-selected p-6"
      >
        <h2 class="mb-5 text-xl font-bold">Minha experiência</h2>
        <div class="mb-6 flex flex-wrap items-center gap-6">
          <LibraryScore :value="own.data.value.score" prominent /><TierBadge
            :tier="own.data.value.tier"
          />
        </div>
        <ReviewExcerpt
          kind="character"
          :review="own.data.value.reviews?.find((item) => item.is_current)"
        />
        <div class="mt-6 flex flex-wrap gap-3">
          <AppButton @click="history = !history">{{
            history ? 'Fechar histórico' : 'Histórico de resenhas'
          }}</AppButton
          ><AppButton variant="danger" :disabled="!canWrite()" @click="deleting = true"
            >Remover personagem</AppButton
          >
        </div>
        <CharacterHistory v-if="history" :id="own.data.value.id" />
      </section>
      <div class="mt-10"><CharacterQuotes :id="id" :name="character.data.value.name" /></div>
      <ConfirmDialog
        v-if="editing"
        :title="own.data.value ? 'Editar personagem' : 'Adicionar personagem'"
        @close="editing = false"
        ><CharacterEditor
          :character-id="id"
          :name="character.data.value.name"
          :entry="own.data.value || undefined"
          @cancel="editing = false"
          @saved="editing = false" /></ConfirmDialog
      ><ConfirmDialog
        v-if="deleting"
        title="Remover personagem?"
        :busy="busy"
        @close="deleting = false"
        ><p>Isso remove sua entrada e o conteúdo pessoal vinculado.</p>
        <FieldErrors :error="error" /><AppButton
          class="mt-5"
          variant="danger"
          :disabled="busy"
          @click="removeEntry"
          >Remover personagem</AppButton
        ></ConfirmDialog
      ></template
    ></AsyncState
  >
</template>
