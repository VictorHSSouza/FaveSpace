import type { LibraryEntry, Tier, TierSetting } from '@/api/types';
import { TIER_PALETTE, readableInk, safeImage, tierHex, workTitle } from './format';
import { exportableImage } from './http';

const NO_TIER_COLOR = TIER_PALETTE.gray.hex;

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
  tiers: Pick<Tier, 'id' | 'name' | 'rank' | 'color'>[];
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
      .map((tier, position, sorted) => ({
        name: tier.name,
        color: tierHex(position, tier.color, position === sorted.length - 1),
        items: board.items.filter((i) => i.tierId === tier.id),
      })),
    { name: '—', color: NO_TIER_COLOR, items: board.items.filter((i) => i.tierId === null) },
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

/** Quantas capas são buscadas ao mesmo tempo: o servidor responde poucas por vez. */
const PARALLEL_COVERS = 6;
/** Tentativas por capa; a espera dobra a cada uma (1, 2, 4 s), ou segue o Retry-After. */
const COVER_TRIES = 4;

const pause = (ms: number, signal?: AbortSignal) =>
  new Promise<void>((resolve, reject) => {
    const timer = setTimeout(resolve, ms);
    signal?.addEventListener('abort', () => (clearTimeout(timer), reject(signal.reason)), {
      once: true,
    });
  });

/** Uma capa pelo repasse da API; tenta de novo quando a API pede para esperar ou falha. */
async function loadCover(url: string | undefined, signal?: AbortSignal) {
  if (!url) return undefined;
  for (let attempt = 1; attempt <= COVER_TRIES; attempt++) {
    signal?.throwIfAborted();
    try {
      const response = await fetch(exportableImage(url), {
        credentials: 'include',
        signal: signal
          ? AbortSignal.any([signal, AbortSignal.timeout(15000)])
          : AbortSignal.timeout(15000),
      });
      if (response.ok) return await createImageBitmap(await response.blob());
      // 4xx que não seja limite (host não permitido, endereço inválido): não adianta tentar.
      if (response.status !== 429 && response.status < 500) return undefined;
      const wait = Number(response.headers.get('Retry-After')) || 2 ** (attempt - 1);
      if (attempt < COVER_TRIES) await pause(Math.min(wait, 10) * 1000, signal);
    } catch (error) {
      if (signal?.aborted) throw error;
      if (attempt < COVER_TRIES) await pause(2 ** (attempt - 1) * 1000, signal);
    }
  }
  return undefined; // Capa indisponível: desenha o título no lugar.
}

/** Busca as capas `PARALLEL_COVERS` por vez, guardando-as pelo id do item. */
export async function loadCovers(items: TierBoardItem[], signal?: AbortSignal) {
  const covers = new Map<number, ImageBitmap>();
  const queue = [...items];
  const worker = async () => {
    for (let item = queue.shift(); item; item = queue.shift()) {
      const bitmap = await loadCover(safeImage(item.image), signal);
      if (bitmap) covers.set(item.id, bitmap);
    }
  };
  await Promise.all(Array.from({ length: PARALLEL_COVERS }, worker));
  return covers;
}

const LABEL_WIDTH = 96;

/**
 * Quebra `text` em linhas de até `width` px com a fonte já definida no contexto. `split` diz se
 * alguma palavra precisou ser cortada no meio, por ser mais larga que a coluna.
 */
function wrapLines(ctx: CanvasRenderingContext2D, text: string, width: number) {
  const lines: string[] = [];
  let line = '';
  let split = false;
  for (const word of text.split(/\s+/).filter(Boolean)) {
    const candidate = line ? `${line} ${word}` : word;
    if (ctx.measureText(candidate).width <= width) {
      line = candidate;
      continue;
    }
    if (line) lines.push(line);
    line = '';
    for (const char of word) {
      if (ctx.measureText(line + char).width > width && line) {
        lines.push(line);
        line = '';
        split = true;
      }
      line += char;
    }
  }
  if (line) lines.push(line);
  return { lines, split };
}

const LABEL_SIZES = [44, 32, 24, 18, 14];
const lineHeight = (size: number) => size * 1.15;

/**
 * Nome do tier na coluna da esquerda: o maior tamanho em que ele cabe na faixa sem cortar
 * palavras; depois, cortando palavras; se nem o menor couber, a última linha vira reticências.
 */
export function fitLabel(
  ctx: CanvasRenderingContext2D,
  text: string,
  width: number,
  height: number,
) {
  const attempts = LABEL_SIZES.map((size) => {
    ctx.font = `bold ${size}px system-ui, sans-serif`;
    return { size, ...wrapLines(ctx, text, width) };
  });
  const fits = (a: (typeof attempts)[number]) => a.lines.length * lineHeight(a.size) <= height;
  const best = attempts.find((a) => fits(a) && !a.split) ?? attempts.find(fits);
  if (best) return { size: best.size, lines: best.lines };
  const smallest = attempts[attempts.length - 1];
  ctx.font = `bold ${smallest.size}px system-ui, sans-serif`;
  const max = Math.max(1, Math.floor(height / lineHeight(smallest.size)));
  const kept = smallest.lines.slice(0, max);
  let last = kept[max - 1];
  while (last && ctx.measureText(`${last}…`).width > width) last = last.slice(0, -1);
  kept[max - 1] = `${last}…`;
  return { size: smallest.size, lines: kept };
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

  const covers = await loadCovers(board.items, options.signal);

  try {
    let y = 90;
    for (const row of rows) {
      const h = Math.max(1, Math.ceil(row.items.length / COLUMNS)) * ROW_HEIGHT;
      ctx.fillStyle = '#111827';
      ctx.fillRect(20, y, WIDTH - 40, h);
      ctx.fillStyle = row.color;
      ctx.fillRect(20, y, 110, h);
      ctx.fillStyle = readableInk(row.color);
      ctx.textAlign = 'center';
      ctx.textBaseline = 'middle';
      const label = fitLabel(ctx, row.name, LABEL_WIDTH, h - 16);
      ctx.font = `bold ${label.size}px system-ui, sans-serif`;
      label.lines.forEach((line, index) => {
        const offset = (index - (label.lines.length - 1) / 2) * label.size * 1.15;
        ctx.fillText(line, 75, y + h / 2 + offset);
      });
      ctx.textAlign = 'start';
      ctx.textBaseline = 'alphabetic';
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

/** Salva uma imagem já gerada com o nome `filename`. */
export function saveImage(blob: Blob, filename: string) {
  const url = URL.createObjectURL(blob);
  const link = document.createElement('a');
  link.href = url;
  link.download = filename;
  link.click();
  setTimeout(() => URL.revokeObjectURL(url), 1000);
}

/** Gera o PNG de `board` e inicia o download com o nome `filename`. */
export async function downloadTierBoard(board: TierBoard, filename: string, signal?: AbortSignal) {
  saveImage(await renderTierBoard(board, { signal }), filename);
}

/** Gera o PNG da tier list de animes e inicia o download (Biblioteca). */
export async function downloadTierList(
  settings: TierSetting,
  entries: LibraryEntry[],
  signal?: AbortSignal,
) {
  if (!entries.length) throw new Error('Adicione animes antes de baixar sua TierList.');
  await downloadTierBoard(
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
    'favespace-tierlist.png',
    signal,
  );
}
