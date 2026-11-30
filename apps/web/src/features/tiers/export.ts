import type { TierSetting, TierItem } from './types';
import { safeUrl } from '../../lib/format';
export async function exportTierList(
  scale: TierSetting,
  items: TierItem[],
  category: string,
  signal?: AbortSignal,
) {
  signal?.throwIfAborted();
  const width = 1400,
    cell = 100,
    columns = 12;
  const groups = [
    ...scale.tiers.map((tier) => ({
      name: tier.name,
      items: items.filter((item) => item.tier_id === tier.id),
    })),
    { name: 'Sem tier', items: items.filter((item) => !item.tier_id) },
  ];
  const height =
    100 +
    groups.reduce((sum, g) => sum + Math.max(1, Math.ceil(g.items.length / columns)) * 160 + 24, 0);
  if (height > 16000)
    throw new Error(
      'Esta coleção excede o tamanho de imagem suportado. Reduza a coleção antes de exportar.',
    );
  const canvas = document.createElement('canvas');
  canvas.width = width;
  canvas.height = height;
  const ctx = canvas.getContext('2d');
  if (!ctx) throw new Error('Não foi possível criar a imagem.');
  ctx.fillStyle = '#0a0a0a';
  ctx.fillRect(0, 0, width, height);
  ctx.fillStyle = '#bef264';
  ctx.font = 'bold 32px Arial';
  ctx.fillText('FaveSpace · Minha TierList', 30, 55);
  const downloaded = new Map<number, ImageBitmap>();
  try {
    let cursor = 0;
    await Promise.all(
      Array.from({ length: Math.min(6, items.length) }, async () => {
        while (cursor < items.length) {
          signal?.throwIfAborted();
          const item = items[cursor++]!;
          const url = safeUrl(item.image);
          if (!url) continue;
          try {
            const response = await fetch(url, {
              mode: 'cors',
              credentials: 'omit',
              signal: signal
                ? AbortSignal.any([signal, AbortSignal.timeout(8000)])
                : AbortSignal.timeout(8000),
            });
            if (response.ok)
              downloaded.set(item.id, await createImageBitmap(await response.blob()));
          } catch {
            /* A title fallback keeps exports complete without provider CORS. */
          }
        }
      }),
    );
    let y = 90;
    for (const group of groups) {
      const h = Math.max(1, Math.ceil(group.items.length / columns)) * 160;
      ctx.fillStyle = '#171717';
      ctx.fillRect(20, y, width - 40, h + 12);
      ctx.fillStyle = '#bef264';
      ctx.font = 'bold 20px Arial';
      ctx.fillText(group.name.slice(0, 12), 30, y + 35);
      group.items.forEach((item, index) => {
        const x = 160 + (index % columns) * cell,
          top = y + 12 + Math.floor(index / columns) * 160;
        const image = downloaded.get(item.id);
        if (image) ctx.drawImage(image, x, top, 80, 112);
        else {
          ctx.fillStyle = '#334155';
          ctx.fillRect(x, top, 80, 112);
        }
        ctx.fillStyle = '#f1f5f9';
        ctx.font = '12px Arial';
        const title = Array.from(item.title);
        ctx.fillText(title.slice(0, 13).join(''), x, top + 130);
        ctx.fillText(title.slice(13, 26).join(''), x, top + 146);
      });
      y += h + 24;
    }
    signal?.throwIfAborted();
    const blob = await new Promise<Blob>((resolve, reject) =>
      canvas.toBlob(
        (value) => (value ? resolve(value) : reject(new Error('Não foi possível gerar o PNG.'))),
        'image/png',
      ),
    );
    const url = URL.createObjectURL(blob);
    try {
      const link = document.createElement('a');
      link.href = url;
      link.download = `favespace-tierlist-${category}.png`;
      signal?.throwIfAborted();
      link.click();
    } finally {
      setTimeout(() => URL.revokeObjectURL(url), 1000);
    }
  } finally {
    for (const image of downloaded.values()) image.close();
  }
}
