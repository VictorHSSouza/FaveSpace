import { ref } from 'vue';
import { legalApi } from '@/api';
import type { LegalSummary } from '@/api/types';

const summary = ref<LegalSummary | null>(null);
let loading: Promise<void> | null = null;

/** Versão, data e contato dos Termos e da Privacidade; buscados uma vez por visita. */
export function useLegal() {
  if (!summary.value && !loading)
    loading = legalApi
      .summary()
      .then((data) => {
        summary.value = data;
      })
      .catch(() => {
        loading = null;
      });
  return summary;
}
