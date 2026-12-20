<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { quoteAdminApi } from '@/api';
import type { QuoteImportResult, QuoteImportStatus } from '@/api/types';
import { useAction } from '@/composables/useAsync';
import { useToast } from '@/composables/useToast';
import { parseDescriptionBatch } from '@/lib/descriptions';
import { plural } from '@/lib/format';
import AppDialog from '@/components/ui/AppDialog.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import FormAlert from '@/components/ui/FormAlert.vue';

/**
 * Importação em lote de citações: o lote passa sempre por uma prévia (nada é gravado) e só
 * depois é confirmado. Mudar o texto colado apaga a prévia.
 */
defineProps<{ open: boolean }>();
const emit = defineEmits<{ close: []; imported: [] }>();
const toast = useToast();

const placeholder =
  '{"items": [{"character_mal_id": 7001, "text": "…", "language": "pt-BR", "is_spoiler": false, "seed_key": "…"}]}';
const source = ref('');
const parseError = ref('');
const result = ref<QuoteImportResult | null>(null);
watch(source, () => {
  if (result.value?.dry_run) result.value = null;
  parseError.value = '';
});

async function loadFile(event: Event) {
  const file = (event.target as HTMLInputElement).files?.[0];
  if (file) source.value = await file.text();
  (event.target as HTMLInputElement).value = '';
}

async function send(dryRun: boolean) {
  const parsed = parseDescriptionBatch(source.value);
  if ('error' in parsed) {
    parseError.value = parsed.error;
    return;
  }
  result.value = await quoteAdminApi.import(parsed.items, dryRun);
  if (!dryRun) {
    toast.success(
      `${plural(result.value.summary.new, 'citação importada', 'citações importadas')}.`,
    );
    emit('imported');
  }
}
const preview = useAction(() => send(true));
const confirm = useAction(() => send(false));
const busy = computed(() => preview.pending.value || confirm.pending.value);
const actionError = computed(() => parseError.value || preview.error.value || confirm.error.value);
const writable = computed(() => (result.value?.dry_run ? result.value.summary.new : 0));

const labels: Record<QuoteImportStatus, string> = {
  new: 'Entram',
  duplicate: 'Repetidas',
  not_found: 'Personagem não encontrado',
  invalid: 'Com erro',
};
const tones: Record<QuoteImportStatus, string> = {
  new: 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300',
  duplicate: 'bg-amber-500/15 text-amber-700 dark:text-amber-300',
  not_found: 'bg-hover text-muted',
  invalid: 'bg-red-500/15 text-red-700 dark:text-red-300',
};
const order: QuoteImportStatus[] = ['new', 'duplicate', 'not_found', 'invalid'];
const reference = (item: QuoteImportResult['items'][number]) =>
  item.character_anilist_id
    ? `AniList ${item.character_anilist_id}`
    : item.character_mal_id
      ? `MAL ${item.character_mal_id}`
      : 'sem id';

function close() {
  source.value = '';
  result.value = null;
  emit('close');
}
</script>

<template>
  <AppDialog :open="open" title="Importar citações em lote" wide @close="close">
    <div class="grid gap-8 lg:grid-cols-[minmax(0,2fr)_minmax(0,3fr)]">
      <form class="flex flex-col gap-4" @submit.prevent="preview.run()">
        <p class="text-sm text-muted">
          Até 200 por vez. Cada item aponta o personagem pelo <code>character_mal_id</code> (ou
          <code>character_anilist_id</code>), com <code>text</code> e, se quiser,
          <code>language</code>, <code>is_spoiler</code> e <code>seed_key</code>. Repetidas não
          entram de novo.
        </p>
        <div class="flex flex-col gap-2">
          <label for="quotes-batch" class="text-sm text-muted">JSON do lote</label>
          <textarea
            id="quotes-batch"
            v-model="source"
            rows="12"
            spellcheck="false"
            class="field-quiet resize-y font-mono text-xs"
            :placeholder="placeholder"
          />
        </div>
        <label
          class="flex cursor-pointer items-center gap-2 self-start text-sm text-muted hover:text-ink"
        >
          <input type="file" accept=".json,application/json" class="sr-only" @change="loadFile" />
          <span class="underline-offset-4 hover:underline">Enviar arquivo .json</span>
        </label>
        <FormAlert v-if="actionError">{{ actionError }}</FormAlert>
        <div class="flex flex-wrap gap-3">
          <BaseButton
            type="submit"
            variant="outline"
            :loading="preview.pending.value"
            :disabled="confirm.pending.value"
          >
            Ver prévia
          </BaseButton>
          <BaseButton
            :disabled="!writable || busy"
            :loading="confirm.pending.value"
            @click="confirm.run()"
          >
            {{ writable ? `Importar ${plural(writable, 'citação', 'citações')}` : 'Importar' }}
          </BaseButton>
        </div>
      </form>

      <div class="flex flex-col gap-4" aria-live="polite">
        <p v-if="!result" class="text-sm text-muted">
          A prévia mostra o que entra, o que já existe e o que não foi encontrado neste catálogo.
        </p>
        <template v-else>
          <h3 class="text-lg font-bold text-ink-strong">
            {{ result.dry_run ? 'Prévia' : 'Importação concluída' }}
          </h3>
          <p class="flex flex-wrap gap-2 text-xs tabular-nums">
            <span
              v-for="status in order"
              :key="status"
              class="rounded-full px-2.5 py-1 font-medium"
              :class="tones[status]"
            >
              {{ labels[status] }}: {{ result.summary[status] }}
            </span>
          </p>
          <ul class="flex flex-col">
            <li
              v-for="item in result.items"
              :key="item.index"
              class="flex flex-col gap-1 border-b border-line py-3 last:border-b-0"
            >
              <p class="flex flex-wrap items-center gap-x-3 gap-y-1 text-sm">
                <span
                  class="rounded-full px-2 py-0.5 text-xs font-medium"
                  :class="tones[item.status]"
                >
                  {{ labels[item.status] }}
                </span>
                <span class="font-semibold text-ink">
                  {{ item.character?.name ?? reference(item) }}
                </span>
                <span class="text-xs text-muted">
                  item {{ item.index + 1 }} · {{ reference(item) }} · {{ item.language }}
                </span>
                <span
                  v-if="item.is_spoiler"
                  class="rounded-full bg-amber-500/15 px-2 py-0.5 text-xs text-amber-700 dark:text-amber-300"
                >
                  spoiler
                </span>
              </p>
              <p v-if="item.error" class="text-sm text-red-600 dark:text-red-400">
                {{ item.error }}
              </p>
              <p v-else-if="item.text" class="line-clamp-3 text-sm whitespace-pre-line">
                {{ item.text }}
              </p>
            </li>
          </ul>
        </template>
      </div>
    </div>
  </AppDialog>
</template>
