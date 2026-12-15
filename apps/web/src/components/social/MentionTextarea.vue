<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, ref } from 'vue';
import { reviewApi } from '@/api';
import type { PersonSummary, ReviewKind } from '@/api/types';
import { MAX_MENTIONS, countMentions, insertMention, mentionQuery } from '@/lib/mentions';
import UserAvatar from '@/components/ui/UserAvatar.vue';

/**
 * Caixa de comentário que sugere pessoas ao digitar "@". `picked` guarda quem foi escolhido,
 * para trocar "@Nome" por `<@id>` no envio.
 */
const props = defineProps<{
  id: string;
  kind: ReviewKind;
  reviewId: number;
  placeholder?: string;
}>();
const emit = defineEmits<{ submit: [] }>();
const text = defineModel<string>({ required: true });
const picked = defineModel<PersonSummary[]>('picked', { required: true });

const field = ref<HTMLTextAreaElement>();
const open = ref(false);
const people = ref<PersonSummary[]>([]);
const active = ref(0);
const searching = ref(false);
let range: { start: number; caret: number } | null = null;
let timer: ReturnType<typeof setTimeout> | undefined;
let controller: AbortController | undefined;
const listId = computed(() => `${props.id}-pessoas`);
const full = computed(() => countMentions(text.value, picked.value) >= MAX_MENTIONS);

function close() {
  open.value = false;
  people.value = [];
  range = null;
  controller?.abort();
  clearTimeout(timer);
}

// A cada tecla, vê se há um "@algo" antes do cursor e busca quem combina.
function look() {
  const element = field.value;
  if (!element) return;
  const found = mentionQuery(text.value, element.selectionStart ?? text.value.length);
  if (!found || full.value) return close();
  range = { start: found.start, caret: element.selectionStart ?? text.value.length };
  clearTimeout(timer);
  timer = setTimeout(() => void search(found.query), 200);
}

async function search(query: string) {
  controller?.abort();
  const current = (controller = new AbortController());
  searching.value = true;
  try {
    const result = await reviewApi.mentionable(props.kind, props.reviewId, query, current.signal);
    if (current !== controller) return;
    people.value = result;
    active.value = 0;
    open.value = true;
  } catch {
    if (current === controller) close();
  } finally {
    if (current === controller) searching.value = false;
  }
}

async function choose(person: PersonSummary) {
  if (!range) return;
  const next = insertMention(text.value, range.start, range.caret, person);
  text.value = next.text;
  if (!picked.value.some((item) => item.id === person.id)) picked.value = [...picked.value, person];
  close();
  await nextTick();
  field.value?.focus();
  field.value?.setSelectionRange(next.caret, next.caret);
}

function keydown(event: KeyboardEvent) {
  if (open.value && people.value.length) {
    if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
      event.preventDefault();
      const step = event.key === 'ArrowDown' ? 1 : -1;
      active.value = (active.value + step + people.value.length) % people.value.length;
      return;
    }
    if (event.key === 'Enter' || event.key === 'Tab') {
      event.preventDefault();
      void choose(people.value[active.value]!);
      return;
    }
  }
  if (event.key === 'Escape' && open.value) {
    event.preventDefault();
    close();
    return;
  }
  if (event.key === 'Enter' && (event.ctrlKey || event.metaKey)) emit('submit');
}

onBeforeUnmount(close);
defineExpose({ focus: () => field.value?.focus() });
</script>

<template>
  <div class="relative">
    <textarea
      :id="id"
      ref="field"
      v-model="text"
      rows="2"
      maxlength="2000"
      role="combobox"
      aria-autocomplete="list"
      :aria-expanded="open"
      :aria-controls="listId"
      :aria-activedescendant="open && people.length ? `${listId}-${active}` : undefined"
      class="w-full resize-y rounded-lg border-2 border-line bg-canvas p-3 text-sm focus-ring"
      :placeholder="placeholder"
      @input="look"
      @click="look"
      @keydown="keydown"
      @blur="close"
    />
    <ul
      v-if="open"
      :id="listId"
      role="listbox"
      aria-label="Pessoas para marcar"
      class="absolute inset-x-0 top-full z-20 mt-1 max-h-64 overflow-y-auto rounded-xl border border-line bg-canvas p-1 shadow-xl shadow-black/10 dark:shadow-black/40"
    >
      <li
        v-for="(person, index) in people"
        :id="`${listId}-${index}`"
        :key="person.id"
        role="option"
        :aria-selected="index === active"
        class="flex cursor-pointer items-center gap-3 rounded-lg px-3 py-2 text-sm"
        :class="index === active ? 'bg-hover' : ''"
        @mousedown.prevent="choose(person)"
        @mouseenter="active = index"
      >
        <UserAvatar :name="person.name" :src="person.avatar" size="sm" class="size-7! text-xs!" />
        <span class="font-semibold text-ink-strong">{{ person.name }}</span>
        <span v-if="person.username" class="text-muted">@{{ person.username }}</span>
      </li>
      <li v-if="!people.length" class="px-3 py-2 text-sm text-muted">
        Ninguém encontrado que possa ver esta resenha.
      </li>
    </ul>
    <p v-if="full" class="mt-1 text-xs text-muted">
      Você já marcou {{ MAX_MENTIONS }} pessoas, o máximo por comentário.
    </p>
  </div>
</template>
