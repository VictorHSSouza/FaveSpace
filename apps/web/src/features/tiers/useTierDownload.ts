import { onScopeDispose } from 'vue';
import { useAction } from '../../lib/action';
import { getScale, getTierItems } from './api';

export function useTierDownload() {
  const exporting = useAction();
  const exportController = new AbortController();
  onScopeDispose(() => exportController.abort());
  function download() {
    void exporting.run(async () => {
      const signal = exportController.signal;
      const [scale, items, { exportTierList }] = await Promise.all([
        getScale('franchise', signal),
        getTierItems('franchise', signal),
        import('./export'),
      ]);
      if (!items.length) throw new Error('Adicione uma obra antes de exportar sua TierList.');
      await exportTierList(scale, items, 'franchise', signal);
    });
  }
  return { busy: exporting.busy, error: exporting.error, download };
}
