import { libraryApi, tierApi } from '@/api';
import { useAction } from './useAsync';
import { useToast } from './useToast';

/** Ação "Baixar minha TierList" compartilhada pela Biblioteca e pela Tier List. */
export function useTierDownload() {
  const toast = useToast();
  return useAction(async () => {
    const [settings, entries, { downloadTierList }] = await Promise.all([
      tierApi.settings('franchise'),
      libraryApi.all({ sort: 'tier', order: 'asc', view: 'tier' }),
      import('@/lib/tierExport'),
    ]);
    await downloadTierList(settings, entries);
    toast.success('Sua TierList foi baixada.');
  });
}
