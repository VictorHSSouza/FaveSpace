import type { LibraryEntry, TierSetting } from '@/api/types';
import { safeImage, workTitle } from './format';
import { exportableImage } from './http';

const TIER_COLORS: Record<string, string> = {
  S: '#f87171',
  A: '#fb923c',
  B: '#facc15',
  C: '#4ade80',
  D: '#60a5fa',
  E: '#c084fc',
  F: '#9ca3af',
};

async function loadCover(url: string | undefined, signal?: AbortSignal) {
  if (!url) return undefined;
  try {
    const response = await fetch(exportableImage(url), {
      credentials: 'include',
      signal: signal
        ? AbortSignal.any([signal, AbortSignal.timeout(8000)])
        : AbortSignal.timeout(8000),
    });
    return response.ok ? await createImageBitmap(await response.blob()) : undefined;
  } catch {
    return undefined; // Capa indisponível: desenha o título no lugar.
  }
}

/** Gera um PNG da tier list e inicia o download. */
export async function downloadTierList(
  settings: TierSetting,
  entries: LibraryEntry[],
  signal?: AbortSignal,
) {
  if (!entries.length) throw new Error('Adicione animes antes de baixar sua TierList.');
  const width = 1400;
  const columns = 12;
  const rowHeight = 160;
  const groups = [
    ...[...settings.tiers]
      .sort((a, b) => a.rank - b.rank)
      .map((tier) => ({ name: tier.name, items: entries.filter((e) => e.tier_id === tier.id) })),
    { name: '—', items: entries.filter((e) => !e.tier_id) },
  ];
  const height =
    110 +
    groups.reduce(
      (sum, g) => sum + Math.max(1, Math.ceil(g.items.length / columns)) * rowHeight + 16,
      0,
    );
  if (height > 16000) throw new Error('Sua coleção é grande demais para uma única imagem.');

  const canvas = document.createElement('canvas');
  canvas.width = width;
  canvas.height = height;
  const ctx = canvas.getContext('2d');
  if (!ctx) throw new Error('Não foi possível gerar a imagem.');

  ctx.fillStyle = '#000';
  ctx.fillRect(0, 0, width, height);
  ctx.fillStyle = '#fff';
  ctx.font = 'bold 34px system-ui, sans-serif';
  ctx.fillText('favespace', 30, 60);
  ctx.fillStyle = '#bef264';
  ctx.fillText('.', 30 + ctx.measureText('favespace').width, 60);
  ctx.fillStyle = '#9ca3af';
  ctx.font = '18px system-ui, sans-serif';
  ctx.fillText('Minha TierList', 220, 60);

  const covers = new Map<number, ImageBitmap>();
  await Promise.all(
    entries.map(async (entry) => {
      const bitmap = await loadCover(safeImage(entry.franchise.image), signal);
      if (bitmap) covers.set(entry.id, bitmap);
    }),
  );

  try {
    let y = 90;
    for (const group of groups) {
      const h = Math.max(1, Math.ceil(group.items.length / columns)) * rowHeight;
      ctx.fillStyle = '#111827';
      ctx.fillRect(20, y, width - 40, h);
      ctx.fillStyle = '#0a0a0a';
      ctx.fillRect(20, y, 110, h);
      ctx.fillStyle = TIER_COLORS[group.name.toUpperCase()] ?? '#9ca3af';
      ctx.font = 'bold 44px system-ui, sans-serif';
      ctx.textAlign = 'center';
      ctx.fillText(group.name.slice(0, 4), 75, y + h / 2 + 15);
      ctx.textAlign = 'start';
      group.items.forEach((entry, index) => {
        const x = 150 + (index % columns) * 102;
        const top = y + 12 + Math.floor(index / columns) * rowHeight;
        const cover = covers.get(entry.id);
        if (cover) ctx.drawImage(cover, x, top, 90, 135);
        else {
          ctx.fillStyle = '#334155';
          ctx.fillRect(x, top, 90, 135);
          ctx.fillStyle = '#f1f5f9';
          ctx.font = '12px system-ui, sans-serif';
          const title = Array.from(workTitle(entry.franchise));
          for (let line = 0; line < 4; line++)
            ctx.fillText(
              title.slice(line * 12, line * 12 + 12).join(''),
              x + 6,
              top + 22 + line * 16,
            );
        }
      });
      y += h + 16;
    }
    signal?.throwIfAborted();
    const blob = await new Promise<Blob>((resolve, reject) =>
      canvas.toBlob(
        (value) => (value ? resolve(value) : reject(new Error('Falha ao gerar o PNG.'))),
        'image/png',
      ),
    );
    const url = URL.createObjectURL(blob);
    const link = document.createElement('a');
    link.href = url;
    link.download = 'favespace-tierlist.png';
    link.click();
    setTimeout(() => URL.revokeObjectURL(url), 1000);
  } finally {
    covers.forEach((cover) => cover.close());
  }
}
