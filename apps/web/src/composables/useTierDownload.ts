import { libraryApi, tierApi } from '@/api';
import { useAction } from './useAsync';
import { useToast } from './useToast';

/** Ação "Baixar minha tier list" compartilhada pela Biblioteca e pela Tier list. */
export function useTierDownload() {
  const toast = useToast();
  return useAction(async () => {
    const [settings, entries, { downloadTierList }] = await Promise.all([
      tierApi.settings('franchise'),
      libraryApi.all({ sort: 'tier', order: 'asc', view: 'tier' }),
      import('@/lib/tierExport'),
    ]);
    await downloadTierList(settings, entries);
    toast.success('Sua tier list foi baixada.');
  });
}
