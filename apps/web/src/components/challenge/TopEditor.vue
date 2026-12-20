<script setup lang="ts">
import { computed, ref } from 'vue';
import { challengeApi } from '@/api';
import type { Challenge, ChallengeEntry } from '@/api/types';
import { useAction } from '@/composables/useAsync';
import { useToast } from '@/composables/useToast';
import { type DraftGroup, draftPayload, draftProblem, emptyGroup } from '@/lib/challenges';
import BaseButton from '@/components/ui/BaseButton.vue';
import FormAlert from '@/components/ui/FormAlert.vue';
import IconButton from '@/components/ui/IconButton.vue';
import CharacterPicker from '@/components/character/CharacterPicker.vue';

const props = defineProps<{ challenge: Challenge }>();
const emit = defineEmits<{ saved: [entry: ChallengeEntry]; cancel: [] }>();
const toast = useToast();

// Rascunho: começa com o Top salvo (se houver) ou uma posição vazia.
const size = props.challenge.group_size;
const groups = ref<DraftGroup[]>(
  props.challenge.viewer_entry?.picks.map((pick) => [...pick.characters]) ?? [emptyGroup(size)],
);
const caption = ref(props.challenge.viewer_entry?.caption ?? '');
const editing = !!props.challenge.viewer_entry;

function add() {
  if (groups.value.length < props.challenge.max_picks) groups.value.push(emptyGroup(size));
}
function move(index: number, direction: -1 | 1) {
  const next = [...groups.value];
  const target = index + direction;
  [next[index], next[target]] = [next[target]!, next[index]!];
  groups.value = next;
}
function remove(index: number) {
  groups.value =
    groups.value.length > 1 ? groups.value.filter((_, item) => item !== index) : [emptyGroup(size)];
}

const problem = computed(() => draftProblem(groups.value));
const touched = ref(false);
const save = useAction(() =>
  challengeApi.save(props.challenge.slug, {
    picks: draftPayload(groups.value),
    caption: caption.value.trim() || null,
  }),
);
async function submit() {
  touched.value = true;
  if (problem.value) return;
  const entry = await save.run();
  if (!entry) return;
  toast.success(editing ? 'Seu Top foi atualizado.' : 'Top enviado! Veja como ficou o ranking.');
  emit('saved', entry);
}

// Dupla lado a lado; trio ou mais um embaixo do outro (lado a lado, a busca ficava estreita demais).
const columns = size === 2 ? 'sm:grid-cols-2' : '';

const ordinal = (index: number) => `${index + 1}º`;
const slotLabel = (member: number) => (size === 1 ? 'Personagem' : `${member + 1}º personagem`);
</script>

<!-- Monta o Top: cada posição tem `group_size` personagens; dá para reordenar e tirar. -->
<template>
  <form class="flex flex-col gap-6" @submit.prevent="submit">
    <ol class="flex flex-col gap-3">
      <li
        v-for="(group, index) in groups"
        :key="index"
        class="flex items-start gap-3 rounded-xl border-2 p-3 sm:gap-4 sm:p-4"
        :class="index === 0 ? 'border-brand-strong/60 bg-brand/5' : 'border-line'"
      >
        <span
          class="mt-0.5 grid size-10 shrink-0 place-items-center rounded-full text-base font-black"
          :class="index === 0 ? 'bg-brand text-on-brand' : 'bg-hover text-ink'"
        >
          {{ ordinal(index) }}
        </span>
        <div class="grid min-w-0 flex-1 gap-3" :class="columns">
          <CharacterPicker
            v-for="(_, member) in group"
            :id="`pick-${index}-${member}`"
            :key="member"
            :model-value="group[member] ?? null"
            :label="slotLabel(member)"
            :hide-label="size === 1"
            variant="boxed"
            @update:model-value="group[member] = $event"
          />
        </div>
        <div class="-me-1 flex shrink-0 flex-col items-center sm:flex-row">
          <IconButton
            icon="chevronUp"
            :label="`Subir a ${ordinal(index)} posição`"
            class="[&_svg]:size-4"
            :disabled="index === 0"
            @click="move(index, -1)"
          />
          <IconButton
            icon="chevronDown"
            :label="`Descer a ${ordinal(index)} posição`"
            class="[&_svg]:size-4"
            :disabled="index === groups.length - 1"
            @click="move(index, 1)"
          />
          <IconButton
            icon="trash"
            :label="`Tirar a ${ordinal(index)} posição`"
            class="text-muted [&_svg]:size-4"
            @click="remove(index)"
          />
        </div>
      </li>
    </ol>

    <BaseButton
      v-if="groups.length < challenge.max_picks"
      variant="outline"
      icon="plus"
      class="self-start"
      @click="add"
    >
      Adicionar {{ ordinal(groups.length) }} lugar
    </BaseButton>

    <label class="flex flex-col gap-2 text-sm">
      <span class="font-semibold">Por quê? <span class="text-muted">(opcional)</span></span>
      <textarea
        v-model="caption"
        rows="2"
        maxlength="280"
        class="rounded-lg border-2 border-line bg-canvas p-3 focus-ring"
        placeholder="Conte o motivo da sua escolha número 1."
      />
    </label>

    <FormAlert v-if="touched && problem">{{ problem }}</FormAlert>
    <FormAlert v-else-if="save.error.value">{{ save.error.value }}</FormAlert>

    <div class="flex flex-wrap items-center gap-3">
      <BaseButton type="submit" icon="trophy" :loading="save.pending.value">
        {{ editing ? 'Salvar meu Top' : 'Enviar meu Top' }}
      </BaseButton>
      <BaseButton v-if="editing" variant="ghost" @click="emit('cancel')">Cancelar</BaseButton>
      <p class="text-sm text-muted">
        Você pode enviar menos de {{ challenge.max_picks }} e mudar depois.
      </p>
    </div>
  </form>
</template>
