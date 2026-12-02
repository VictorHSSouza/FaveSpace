import type { ChallengePick } from '@/api/types';
import { originTitle, safeImage } from './format';
import { exportableImage } from './http';
import { groupName } from './challenges';

/** Feed (4:5) ou stories e edits (9:16). */
export type TopFormat = 'feed' | 'story';
export const TOP_SIZES: Record<TopFormat, { width: number; height: number }> = {
  feed: { width: 1080, height: 1350 },
  story: { width: 1080, height: 1920 },
};

const PAD = 72;
const BRAND = '#bef264';
const FONT = 'system-ui, -apple-system, "Segoe UI", sans-serif';

/** Quebra o texto em linhas que cabem em `maxWidth` (no máximo `maxLines`, com "…"). */
export function wrapLines(
  text: string,
  maxWidth: number,
  measure: (value: string) => number,
  maxLines = 2,
) {
  const lines: string[] = [];
  let current = '';
  for (const word of text.split(/\s+/).filter(Boolean)) {
    const next = current ? `${current} ${word}` : word;
    if (measure(next) <= maxWidth || !current) current = next;
    else {
      lines.push(current);
      current = word;
    }
  }
  if (current) lines.push(current);
  if (lines.length <= maxLines) return lines;
  const kept = lines.slice(0, maxLines);
  let last = `${kept[maxLines - 1]}…`;
  while (measure(last) > maxWidth && last.length > 2) last = `${last.slice(0, -2)}…`;
  kept[maxLines - 1] = last;
  return kept;
}

/**
 * Onde cada posição do Top fica: o espaço entre cabeçalho e rodapé é dividido igualmente,
 * com altura máxima para que poucas escolhas não virem cartões gigantes.
 */
export function rowLayout(format: TopFormat, count: number, header: number, footer: number) {
  const { height } = TOP_SIZES[format];
  const available = height - header - footer;
  const gap = format === 'story' ? 28 : 20;
  const rowHeight = Math.min(
    format === 'story' ? 320 : 260,
    (available - gap * (count - 1)) / count,
  );
  const used = rowHeight * count + gap * (count - 1);
  const top = header + Math.max(0, (available - used) / 2);
  return Array.from({ length: count }, (_, index) => ({
    y: Math.round(top + index * (rowHeight + gap)),
    height: Math.round(rowHeight),
  }));
}

export async function loadImage(url: string | undefined, signal?: AbortSignal) {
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
    return undefined; // Imagem indisponível: desenha a inicial no lugar.
  }
}

/** Desenha a imagem cobrindo o retângulo (como `object-fit: cover`), com cantos arredondados. */
export function drawCover(
  ctx: CanvasRenderingContext2D,
  image: ImageBitmap | undefined,
  x: number,
  y: number,
  width: number,
  height: number,
  fallback: string,
) {
  ctx.save();
  ctx.beginPath();
  ctx.roundRect(x, y, width, height, 14);
  ctx.clip();
  if (image) {
    const scale = Math.max(width / image.width, height / image.height);
    const w = image.width * scale;
    const h = image.height * scale;
    ctx.drawImage(image, x + (width - w) / 2, y + (height - h) / 4, w, h);
  } else {
    ctx.fillStyle = '#1e293b';
    ctx.fillRect(x, y, width, height);
    ctx.fillStyle = BRAND;
    ctx.font = `bold ${Math.round(width * 0.45)}px ${FONT}`;
    ctx.textAlign = 'center';
    ctx.textBaseline = 'middle';
    ctx.fillText(fallback.charAt(0).toUpperCase(), x + width / 2, y + height / 2);
    ctx.textAlign = 'start';
    ctx.textBaseline = 'alphabetic';
  }
  ctx.restore();
}

export interface TopImage {
  title: string;
  picks: ChallengePick[];
  caption?: string | null;
  /** "@usuario" ou o nome, no rodapé. */
  author: string;
  format: TopFormat;
}

/** Gera o PNG "Meu Top 5 · Melhor casal" pronto para postar. */
export async function renderTopImage(top: TopImage, signal?: AbortSignal): Promise<Blob> {
  const { width, height } = TOP_SIZES[top.format];
  const canvas = document.createElement('canvas');
  canvas.width = width;
  canvas.height = height;
  const ctx = canvas.getContext('2d');
  if (!ctx) throw new Error('Não foi possível gerar a imagem.');

  const characters = top.picks.flatMap((pick) => pick.characters);
  const images = new Map<number, ImageBitmap>();
  await Promise.all(
    [...new Map(characters.map((c) => [c.id, c])).values()].map(async (character) => {
      const image = await loadImage(safeImage(character.image), signal);
      if (image) images.set(character.id, image);
    }),
  );

  try {
    // Fundo escuro com um brilho verde no canto, como no site.
    ctx.fillStyle = '#09090b';
    ctx.fillRect(0, 0, width, height);
    const glow = ctx.createRadialGradient(width, 0, 0, width, 0, width * 0.9);
    glow.addColorStop(0, 'rgba(190, 242, 100, 0.22)');
    glow.addColorStop(1, 'rgba(190, 242, 100, 0)');
    ctx.fillStyle = glow;
    ctx.fillRect(0, 0, width, height);

    // Cabeçalho: marca, "MEU TOP N" e o título do desafio.
    const story = top.format === 'story';
    let y = story ? 150 : 110;
    ctx.font = `bold 40px ${FONT}`;
    ctx.fillStyle = '#fafafa';
    ctx.fillText('favespace', PAD, y);
    ctx.fillStyle = BRAND;
    ctx.fillText('.', PAD + ctx.measureText('favespace').width, y);
    y += story ? 90 : 70;
    ctx.font = `bold 30px ${FONT}`;
    ctx.fillStyle = BRAND;
    ctx.fillText(`MEU TOP ${top.picks.length}`.split('').join(String.fromCharCode(8202)), PAD, y);
    ctx.font = `800 ${story ? 92 : 80}px ${FONT}`;
    ctx.fillStyle = '#fafafa';
    const titleLines = wrapLines(top.title, width - PAD * 2, (v) => ctx.measureText(v).width);
    for (const line of titleLines) {
      y += story ? 100 : 88;
      ctx.fillText(line, PAD, y);
    }

    // Rodapé: motivo (se houver) e autor.
    ctx.font = `italic 34px Georgia, serif`;
    const captionLines = top.caption
      ? wrapLines(`“${top.caption}”`, width - PAD * 2, (v) => ctx.measureText(v).width, 2)
      : [];
    const footer = (story ? 230 : 160) + captionLines.length * 46;
    const rows = rowLayout(top.format, top.picks.length, y + (story ? 70 : 50), footer);

    top.picks.forEach((pick, index) => {
      const row = rows[index]!;
      const first = pick.position === 1;
      ctx.fillStyle = first ? 'rgba(190, 242, 100, 0.12)' : 'rgba(255, 255, 255, 0.05)';
      ctx.beginPath();
      ctx.roundRect(PAD, row.y, width - PAD * 2, row.height, 28);
      ctx.fill();
      if (first) {
        ctx.strokeStyle = BRAND;
        ctx.lineWidth = 4;
        ctx.stroke();
      }

      // Posição
      const badge = Math.min(84, row.height * 0.45);
      const cx = PAD + 28 + badge / 2;
      const cy = row.y + row.height / 2;
      ctx.beginPath();
      ctx.arc(cx, cy, badge / 2, 0, Math.PI * 2);
      ctx.fillStyle = first ? BRAND : '#27272a';
      ctx.fill();
      ctx.fillStyle = first ? '#09090b' : '#fafafa';
      ctx.font = `900 ${Math.round(badge * 0.46)}px ${FONT}`;
      ctx.textAlign = 'center';
      ctx.textBaseline = 'middle';
      ctx.fillText(`${pick.position}º`, cx, cy + 2);
      ctx.textAlign = 'start';
      ctx.textBaseline = 'alphabetic';

      // Imagens lado a lado
      const imageHeight = row.height - 32;
      const imageWidth = Math.round(imageHeight * (2 / 3));
      let x = cx + badge / 2 + 28;
      for (const character of pick.characters) {
        drawCover(
          ctx,
          images.get(character.id),
          x,
          row.y + 16,
          imageWidth,
          imageHeight,
          character.name,
        );
        x += imageWidth + 12;
      }

      // Nome(s) e obra(s)
      const textX = x + 16;
      const textWidth = width - PAD - 28 - textX;
      ctx.fillStyle = '#fafafa';
      ctx.font = `bold ${first ? 42 : 36}px ${FONT}`;
      const nameLines = wrapLines(
        groupName(pick.characters),
        textWidth,
        (v) => ctx.measureText(v).width,
      );
      const origin = [...new Set(pick.characters.map(originTitle).filter(Boolean))].join(' · ');
      const lineHeight = first ? 50 : 44;
      let ty = cy - ((nameLines.length - 1) * lineHeight) / 2 + (origin ? -6 : 14);
      for (const line of nameLines) {
        ctx.fillText(line, textX, ty);
        ty += lineHeight;
      }
      if (origin) {
        ctx.fillStyle = '#a1a1aa';
        ctx.font = `28px ${FONT}`;
        ctx.fillText(
          wrapLines(origin, textWidth, (v) => ctx.measureText(v).width, 1)[0]!,
          textX,
          ty - 4,
        );
      }
    });

    let fy = height - footer + (story ? 84 : 68);
    if (captionLines.length) {
      ctx.fillStyle = '#e4e4e7';
      ctx.font = `italic 34px Georgia, serif`;
      for (const line of captionLines) {
        ctx.fillText(line, PAD, fy);
        fy += 46;
      }
      fy += 10;
    }
    ctx.fillStyle = '#a1a1aa';
    ctx.font = `28px ${FONT}`;
    ctx.fillText(`${top.author} · monte o seu em favespace`, PAD, height - (story ? 110 : 70));

    signal?.throwIfAborted();
    return await new Promise<Blob>((resolve, reject) =>
      canvas.toBlob(
        (value) => (value ? resolve(value) : reject(new Error('Falha ao gerar o PNG.'))),
        'image/png',
      ),
    );
  } finally {
    images.forEach((image) => image.close());
  }
}

/** Baixa o arquivo. */
export function downloadBlob(blob: Blob, filename: string) {
  const url = URL.createObjectURL(blob);
  const link = document.createElement('a');
  link.href = url;
  link.download = filename;
  link.click();
  setTimeout(() => URL.revokeObjectURL(url), 1000);
}

/** Abre o compartilhar do sistema com a imagem; `false` se o navegador não deixar. */
export async function shareBlob(blob: Blob, filename: string, text: string) {
  const file = new File([blob], filename, { type: 'image/png' });
  if (!navigator.canShare?.({ files: [file] })) return false;
  try {
    await navigator.share({ files: [file], text });
  } catch (error) {
    if ((error as DOMException).name !== 'AbortError') throw error;
  }
  return true;
}

/** "favespace-melhor-casal-stories.png" */
export const topFilename = (slug: string, format: TopFormat) =>
  `favespace-${slug}${format === 'story' ? '-stories' : ''}.png`;
