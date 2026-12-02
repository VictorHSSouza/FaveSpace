import type { LibraryEntry, Tier, TierSetting } from '@/api/types';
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

/** Um item da tier list na imagem: capa (ou título) dentro da faixa `tierId`. */
export interface TierBoardItem {
  id: number;
  title: string;
  image?: string | null;
  tierId: number | null;
}

export interface TierBoard {
  /** Texto ao lado da marca ("Minha TierList · Animes"). */
  heading: string;
  tiers: Pick<Tier, 'id' | 'name' | 'rank'>[];
  items: TierBoardItem[];
}

const WIDTH = 1400;
const COLUMNS = 12;
const ROW_HEIGHT = 160;

/** Faixas na ordem, mais "—" para o que está sem tier; com `compact`, as vazias saem. */
export function boardRows(board: TierBoard, compact = false) {
  const rows = [
    ...[...board.tiers]
      .sort((a, b) => a.rank - b.rank)
      .map((tier) => ({ name: tier.name, items: board.items.filter((i) => i.tierId === tier.id) })),
    { name: '—', items: board.items.filter((i) => i.tierId === null) },
  ];
  return compact ? rows.filter((row) => row.items.length) : rows;
}

/** Altura da imagem para essas faixas (cabeçalho + cada faixa com quantas linhas precisar). */
export const boardHeight = (rows: ReturnType<typeof boardRows>) =>
  110 +
  rows.reduce(
    (sum, row) => sum + Math.max(1, Math.ceil(row.items.length / COLUMNS)) * ROW_HEIGHT + 16,
    0,
  );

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

/** Desenha a tier list e devolve o PNG (usado para baixar e para o link público). */
export async function renderTierBoard(
  board: TierBoard,
  options: { compact?: boolean; signal?: AbortSignal } = {},
): Promise<Blob> {
  if (!board.items.length) throw new Error('Adicione itens antes de gerar sua TierList.');
  const rows = boardRows(board, options.compact);
  const height = boardHeight(rows);
  if (height > 16000) throw new Error('Sua coleção é grande demais para uma única imagem.');

  const canvas = document.createElement('canvas');
  canvas.width = WIDTH;
  canvas.height = height;
  const ctx = canvas.getContext('2d');
  if (!ctx) throw new Error('Não foi possível gerar a imagem.');

  ctx.fillStyle = '#000';
  ctx.fillRect(0, 0, WIDTH, height);
  ctx.fillStyle = '#fff';
  ctx.font = 'bold 34px system-ui, sans-serif';
  ctx.fillText('favespace', 30, 60);
  ctx.fillStyle = '#bef264';
  ctx.fillText('.', 30 + ctx.measureText('favespace').width, 60);
  ctx.fillStyle = '#9ca3af';
  ctx.font = '18px system-ui, sans-serif';
  ctx.fillText(board.heading, 220, 60);

  const covers = new Map<number, ImageBitmap>();
  await Promise.all(
    board.items.map(async (item) => {
      const bitmap = await loadCover(safeImage(item.image), options.signal);
      if (bitmap) covers.set(item.id, bitmap);
    }),
  );

  try {
    let y = 90;
    for (const row of rows) {
      const h = Math.max(1, Math.ceil(row.items.length / COLUMNS)) * ROW_HEIGHT;
      ctx.fillStyle = '#111827';
      ctx.fillRect(20, y, WIDTH - 40, h);
      ctx.fillStyle = '#0a0a0a';
      ctx.fillRect(20, y, 110, h);
      ctx.fillStyle = TIER_COLORS[row.name.toUpperCase()] ?? '#9ca3af';
      ctx.font = 'bold 44px system-ui, sans-serif';
      ctx.textAlign = 'center';
      ctx.fillText(row.name.slice(0, 4), 75, y + h / 2 + 15);
      ctx.textAlign = 'start';
      row.items.forEach((item, index) => {
        const x = 150 + (index % COLUMNS) * 102;
        const top = y + 12 + Math.floor(index / COLUMNS) * ROW_HEIGHT;
        const cover = covers.get(item.id);
        if (cover) ctx.drawImage(cover, x, top, 90, 135);
        else {
          ctx.fillStyle = '#334155';
          ctx.fillRect(x, top, 90, 135);
          ctx.fillStyle = '#f1f5f9';
          ctx.font = '12px system-ui, sans-serif';
          const title = Array.from(item.title);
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
    options.signal?.throwIfAborted();
    return await new Promise<Blob>((resolve, reject) =>
      canvas.toBlob(
        (value) => (value ? resolve(value) : reject(new Error('Falha ao gerar o PNG.'))),
        'image/png',
      ),
    );
  } finally {
    covers.forEach((cover) => cover.close());
  }
}

/** Gera o PNG da tier list de animes e inicia o download (Biblioteca). */
export async function downloadTierList(
  settings: TierSetting,
  entries: LibraryEntry[],
  signal?: AbortSignal,
) {
  if (!entries.length) throw new Error('Adicione animes antes de baixar sua TierList.');
  const blob = await renderTierBoard(
    {
      heading: 'Minha TierList',
      tiers: settings.tiers,
      items: entries.map((entry) => ({
        id: entry.id,
        title: workTitle(entry.franchise),
        image: entry.franchise.image,
        tierId: entry.tier_id ?? null,
      })),
    },
    { signal },
  );
  const url = URL.createObjectURL(blob);
  const link = document.createElement('a');
  link.href = url;
  link.download = 'favespace-tierlist.png';
  link.click();
  setTimeout(() => URL.revokeObjectURL(url), 1000);
}
