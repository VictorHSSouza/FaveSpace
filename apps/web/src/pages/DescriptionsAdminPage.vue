<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { descriptionAdminApi } from '@/api';
import type { DescriptionImportResult, DescriptionImportStatus } from '@/api/types';
import { useAction } from '@/composables/useAsync';
import { useToast } from '@/composables/useToast';
import { importReference, importStatusLabels, parseDescriptionBatch } from '@/lib/descriptions';
import { plural } from '@/lib/format';
import BaseButton from '@/components/ui/BaseButton.vue';
import FormAlert from '@/components/ui/FormAlert.vue';
import AdminNav from '@/components/layout/AdminNav.vue';
import PageHero from '@/components/ui/PageHero.vue';

/**
 * Importação em lote das sinopses e descrições revisadas: o lote passa sempre por uma prévia
 * (nada é gravado) e só depois é confirmado. A prévia vale para o texto colado naquele momento.
 */
const toast = useToast();
const placeholder =
  '{"items": [{"type": "anime", "anilist_id": 21, "language": "pt-BR", "text": "…"}]}';
const source = ref('');
const parseError = ref('');
const result = ref<DescriptionImportResult | null>(null);

// Mudar o lote invalida a prévia: a confirmação sempre corresponde ao que foi conferido.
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
  result.value = await descriptionAdminApi.import(parsed.items, dryRun);
  if (!dryRun) {
    const written = result.value.summary.new + result.value.summary.replace;
    toast.success(`${plural(written, 'descrição gravada', 'descrições gravadas')}.`);
  }
}
const preview = useAction(() => send(true));
const confirm = useAction(() => send(false));
const busy = computed(() => preview.pending.value || confirm.pending.value);
const actionError = computed(() => parseError.value || preview.error.value || confirm.error.value);

const writable = computed(() =>
  result.value?.dry_run ? result.value.summary.new + result.value.summary.replace : 0,
);
const order: DescriptionImportStatus[] = ['new', 'replace', 'unchanged', 'not_found', 'invalid'];
const groups = computed(() =>
  order
    .map((status) => ({
      status,
      items: result.value?.items.filter((item) => item.status === status) ?? [],
    }))
    .filter((group) => group.items.length),
);
const originLabel = {
  provider: 'catálogo',
  favespace: 'FaveSpace',
  community: 'comunidade',
  machine: 'tradução automática',
};
</script>

<template>
  <section class="flex flex-col divide-y divide-line page-x py-8 md:py-10">
    <AdminNav />
    <PageHero
      class="pt-8"
      eyebrow="Administração"
      title="Sinopses e descrições"
      subtitle="Importe em lote os textos revisados em português. Nada é gravado antes da prévia."
    />

    <div class="grid items-start gap-12 py-8 xl:grid-cols-[minmax(0,2fr)_minmax(0,3fr)]">
      <form class="flex flex-col gap-5 card p-6 xl:sticky xl:top-8" @submit.prevent="preview.run()">
        <h2 class="text-xl font-bold text-ink-strong">Lote</h2>
        <p class="text-sm text-muted">
          Cada item aponta o anime ou personagem pelo <code>anilist_id</code> ou pelo
          <code>mal_id</code>, com <code>type</code>, <code>language</code> (pt-BR),
          <code>text</code> e, se houver, <code>source_credit</code> e <code>has_spoilers</code>.
        </p>
        <div class="flex flex-col gap-2">
          <label for="descriptions-batch" class="text-sm text-muted">JSON do lote</label>
          <textarea
            id="descriptions-batch"
            v-model="source"
            rows="14"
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
            {{ writable ? `Importar ${plural(writable, 'item', 'itens')}` : 'Importar' }}
          </BaseButton>
        </div>
      </form>

      <div class="flex flex-col gap-8" aria-live="polite">
        <p v-if="!result" class="text-muted">
          A prévia mostra o que entra, o que substitui um texto existente e o que não foi encontrado
          no catálogo deste ambiente.
        </p>
        <template v-else>
          <div class="flex flex-col gap-2">
            <h2 class="text-xl font-bold text-ink-strong">
              {{ result.dry_run ? 'Prévia' : 'Importação concluída' }}
            </h2>
            <p class="flex flex-wrap gap-x-4 gap-y-1 text-sm text-muted tabular-nums">
              <span v-for="status in order" :key="status">
                {{ importStatusLabels[status] }}: {{ result.summary[status] }}
              </span>
            </p>
          </div>

          <section
            v-for="group in groups"
            :key="group.status"
            class="flex flex-col gap-3"
            :aria-label="importStatusLabels[group.status]"
          >
            <h3 class="font-semibold text-ink-strong">
              {{ importStatusLabels[group.status] }} ({{ group.items.length }})
            </h3>
            <ul class="flex flex-col">
              <li
                v-for="item in group.items"
                :key="item.index"
                class="flex flex-col gap-2 border-b border-line py-4 last:border-b-0"
              >
                <p class="flex flex-wrap items-center gap-x-3 gap-y-1 text-sm">
                  <span class="font-semibold text-ink">
                    {{ item.target?.name ?? importReference(item) }}
                  </span>
                  <span class="text-xs text-muted">
                    item {{ item.index + 1 }} · {{ item.type ?? '?' }} · {{ importReference(item) }}
                  </span>
                  <span
                    v-if="item.has_spoilers"
                    class="rounded-full bg-amber-500/15 px-2 py-0.5 text-xs text-amber-700 dark:text-amber-300"
                  >
                    spoiler
                  </span>
                </p>
                <p v-if="item.error" class="text-sm text-red-600 dark:text-red-400">
                  {{ item.error }}
                </p>
                <div
                  v-else-if="item.status === 'replace' && item.current"
                  class="grid gap-3 text-sm md:grid-cols-2"
                >
                  <div class="flex flex-col gap-1">
                    <span class="text-xs text-muted">
                      Atual ({{ originLabel[item.current.origin] }})
                    </span>
                    <p class="whitespace-pre-line text-muted line-through decoration-line/60">
                      {{ item.current.text }}
                    </p>
                  </div>
                  <div class="flex flex-col gap-1">
                    <span class="text-xs text-muted">Novo</span>
                    <p class="whitespace-pre-line">{{ item.text }}</p>
                  </div>
                </div>
                <p v-else-if="item.text" class="text-sm whitespace-pre-line">{{ item.text }}</p>
                <p v-if="item.source_credit && !item.error" class="text-xs text-muted">
                  Fonte original: {{ item.source_credit }}
                </p>
              </li>
            </ul>
          </section>
        </template>
      </div>
    </div>
  </section>
</template>
