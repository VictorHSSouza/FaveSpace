<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { characterApi, nicknameAdminApi } from '@/api';
import type { Character, CharacterNickname } from '@/api/types';
import { useAction, useAsync } from '@/composables/useAsync';
import { useToast } from '@/composables/useToast';
import { errorMessage } from '@/lib/http';
import { plural } from '@/lib/format';
import AppDialog from '@/components/ui/AppDialog.vue';
import AsyncState from '@/components/ui/AsyncState.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import EditorFooter from '@/components/ui/EditorFooter.vue';
import FormField from '@/components/ui/FormField.vue';
import AdminNav from '@/components/layout/AdminNav.vue';
import PageHero from '@/components/ui/PageHero.vue';
import CharacterPicker from '@/components/character/CharacterPicker.vue';

const route = useRoute();
const router = useRouter();
const toast = useToast();

// O personagem fica no endereço (?personagem=ID): o link "Editar apelidos" da página dele chega
// aqui com ele já escolhido.
type Picked = Pick<Character, 'id' | 'name' | 'name_kanji' | 'image'> | null;
const character = ref<Picked>(null);
const characterId = computed(() => Number(route.query.personagem) || 0);
watch(
  characterId,
  async (id) => {
    if (!id) return void (character.value = null);
    if (character.value?.id === id) return;
    try {
      character.value = await characterApi.show(id);
    } catch (error) {
      toast.error(errorMessage(error));
    }
  },
  { immediate: true },
);
watch(character, (picked) => {
  if ((picked?.id ?? 0) === characterId.value) return;
  void router.replace({ query: picked ? { personagem: picked.id } : {} });
});

const nicknames = useAsync(
  async (signal) => (characterId.value ? nicknameAdminApi.list(characterId.value, signal) : []),
  { watch: [characterId] },
);
const visibleCount = computed(
  () => (nicknames.data.value ?? []).filter((nickname) => !nickname.hidden).length,
);

// Tirar e mostrar de novo trocam o item na lista sem recarregar.
const busy = reactive(new Set<number>());
function replace(id: number, next: CharacterNickname | null) {
  const list = nicknames.data.value ?? [];
  nicknames.data.value = next
    ? list.map((item) => (item.id === id ? next : item))
    : list.filter((item) => item.id !== id);
}
async function toggle(nickname: CharacterNickname) {
  busy.add(nickname.id);
  try {
    const next = nickname.hidden
      ? await nicknameAdminApi.restore(nickname.id)
      : await nicknameAdminApi.remove(nickname.id);
    replace(nickname.id, next);
    toast.info(
      nickname.hidden
        ? `"${nickname.label}" voltou a aparecer.`
        : next
          ? `"${nickname.label}" escondido.`
          : `"${nickname.label}" removido.`,
    );
  } catch (error) {
    toast.error(errorMessage(error));
  } finally {
    busy.delete(nickname.id);
  }
}

// Novo apelido numa janela, como "Nova citação".
const adding = ref(false);
const text = ref('');
const add = useAction(async (id: number) => nicknameAdminApi.add(id, text.value.trim()));
function openAdd() {
  text.value = '';
  add.error.value = '';
  add.fields.value = {};
  adding.value = true;
}
async function submit() {
  if (!character.value) return;
  if (!text.value.trim()) {
    add.fields.value = { nickname: ['Escreva o apelido.'] };
    return;
  }
  const saved = await add.run(character.value.id);
  if (!saved) return;
  const list = nicknames.data.value ?? [];
  nicknames.data.value = list.some((item) => item.id === saved.id)
    ? list.map((item) => (item.id === saved.id ? saved : item))
    : [...list, saved];
  toast.success(`"${saved.label}" adicionado.`);
  adding.value = false;
}
</script>

<template>
  <section class="flex flex-col divide-y divide-line page-x py-8 md:py-10">
    <AdminNav />
    <PageHero
      class="pt-8"
      eyebrow="Administração"
      title="Apelidos"
      subtitle="Os apelidos aparecem na página do personagem e ajudam a achá-lo na busca."
    >
      <template v-if="character" #actions>
        <BaseButton icon="plus" @click="openAdd">Novo apelido</BaseButton>
      </template>
    </PageHero>

    <AppDialog :open="adding" title="Novo apelido" @close="adding = false">
      <form class="flex flex-col gap-7" novalidate @submit.prevent="submit">
        <FormField
          label="Apelido"
          for="nickname-text"
          :errors="add.fields.value.nickname"
          :hint="character ? `Para ${character.name}.` : undefined"
        >
          <input
            id="nickname-text"
            v-model="text"
            type="text"
            maxlength="100"
            autocomplete="off"
            placeholder="Ex.: Deku"
            class="field-quiet"
          />
        </FormField>
        <EditorFooter
          :saving="add.pending.value"
          :error="add.fields.value.nickname ? '' : add.error.value"
          @cancel="adding = false"
        />
      </form>
    </AppDialog>

    <div class="flex flex-col gap-8 py-8">
      <CharacterPicker
        id="nickname-character"
        v-model="character"
        label="Personagem"
        class="max-w-md"
      />

      <AsyncState
        v-if="character"
        :loading="nicknames.loading.value && !nicknames.data.value?.length"
        :error="nicknames.error.value"
        :empty="!nicknames.data.value?.length"
        :empty-text="`${character.name} ainda não tem apelidos.`"
        @retry="nicknames.reload"
      >
        <div class="flex flex-col gap-3">
          <p class="text-sm text-muted tabular-nums" aria-live="polite">
            {{ plural(visibleCount, 'apelido à vista', 'apelidos à vista') }}
          </p>
          <ul class="flex max-w-2xl flex-col">
            <li
              v-for="nickname in nicknames.data.value"
              :key="nickname.id"
              class="flex items-center gap-3 border-b border-line py-3.5 text-sm last:border-b-0"
            >
              <span
                class="min-w-0 flex-1 truncate"
                :class="nickname.hidden ? 'text-muted line-through' : 'font-semibold'"
              >
                {{ nickname.nickname }}
              </span>
              <span
                class="shrink-0 rounded-full px-2 py-0.5 text-xs"
                :class="
                  nickname.origin === 'staff' ? 'bg-brand-300/45 text-ink' : 'bg-hover text-muted'
                "
              >
                {{ nickname.origin === 'staff' ? 'equipe' : 'importação' }}
                <template v-if="nickname.hidden"> · escondido</template>
              </span>
              <button
                type="button"
                class="w-28 shrink-0 text-end font-semibold underline-offset-4 hover:underline disabled:opacity-50"
                :class="nickname.hidden ? 'text-accent' : 'text-red-700 dark:text-red-400'"
                :disabled="busy.has(nickname.id)"
                :aria-label="`${nickname.hidden ? 'Mostrar de novo' : 'Tirar'} ${nickname.nickname}`"
                @click="toggle(nickname)"
              >
                {{ nickname.hidden ? 'Mostrar de novo' : 'Tirar' }}
              </button>
            </li>
          </ul>
          <p class="text-xs text-muted">
            Um apelido da importação tirado aqui fica escondido e não volta quando o catálogo for
            importado de novo.
          </p>
        </div>
      </AsyncState>
      <p v-else class="text-sm text-muted">Escolha um personagem para ver os apelidos dele.</p>
    </div>
  </section>
</template>
