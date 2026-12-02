import type { Recap } from '@/api/types';
import { safeImage } from './format';
import { drawCover, loadImage, wrapLines } from './challengeExport';
import { MONTH_NAMES, timeText } from './recap';

/** Formato stories (9:16), o mais comum para retrospectivas. */
export const RECAP_SIZE = { width: 1080, height: 1920 };

const PAD = 72;
const BRAND = '#bef264';
const FONT = 'system-ui, -apple-system, "Segoe UI", sans-serif';

/** "MEU 2026" com os espaços finos entre as letras, como nos outros cartões. */
const spaced = (text: string) => text.split('').join(String.fromCharCode(8202));

/** Gera o PNG de resumo da retrospectiva: números do ano, Top 5 e destaques. */
export async function renderRecapImage(
  recap: Recap,
  author: string,
  signal?: AbortSignal,
): Promise<Blob> {
  const { width, height } = RECAP_SIZE;
  const canvas = document.createElement('canvas');
  canvas.width = width;
  canvas.height = height;
  const ctx = canvas.getContext('2d');
  if (!ctx) throw new Error('Não foi possível gerar a imagem.');

  const top = recap.top_animes.slice(0, 5);
  const covers = await Promise.all(top.map((anime) => loadImage(safeImage(anime.image), signal)));
  const character = recap.top_character
    ? await loadImage(safeImage(recap.top_character.image), signal)
    : undefined;

  try {
    ctx.fillStyle = '#09090b';
    ctx.fillRect(0, 0, width, height);
    const glow = ctx.createRadialGradient(0, height, 0, 0, height, width * 1.1);
    glow.addColorStop(0, 'rgba(190, 242, 100, 0.2)');
    glow.addColorStop(1, 'rgba(190, 242, 100, 0)');
    ctx.fillStyle = glow;
    ctx.fillRect(0, 0, width, height);

    // Cabeçalho
    let y = 150;
    ctx.font = `bold 40px ${FONT}`;
    ctx.fillStyle = '#fafafa';
    ctx.fillText('favespace', PAD, y);
    ctx.fillStyle = BRAND;
    ctx.fillText('.', PAD + ctx.measureText('favespace').width, y);
    y += 100;
    ctx.font = `bold 30px ${FONT}`;
    ctx.fillText(spaced('RETROSPECTIVA'), PAD, y);
    y += 120;
    ctx.font = `900 130px ${FONT}`;
    ctx.fillStyle = '#fafafa';
    ctx.fillText(`Meu ${recap.year}`, PAD, y);
    y += 70;
    ctx.font = `bold 52px ${FONT}`;
    ctx.fillStyle = '#a1a1aa';
    ctx.fillText('em anime', PAD, y);

    // Números
    y += 80;
    const stats = [
      {
        value: String(recap.completed_count),
        label: recap.completed_count === 1 ? 'concluído' : 'concluídos',
      },
      { value: String(recap.episodes), label: 'episódios' },
      {
        value: timeText(recap.hours).replace(/ (horas?|dias)$/, ''),
        label: timeText(recap.hours).split(' ').pop()!,
      },
    ];
    const box = (width - PAD * 2 - 32) / 3;
    stats.forEach((stat, index) => {
      const x = PAD + index * (box + 16);
      ctx.fillStyle = 'rgba(255, 255, 255, 0.06)';
      ctx.beginPath();
      ctx.roundRect(x, y, box, 190, 28);
      ctx.fill();
      ctx.fillStyle = index === 0 ? BRAND : '#fafafa';
      ctx.font = `900 76px ${FONT}`;
      ctx.fillText(
        wrapLines(stat.value, box - 48, (v) => ctx.measureText(v).width, 1)[0]!,
        x + 28,
        y + 100,
      );
      ctx.fillStyle = '#a1a1aa';
      ctx.font = `30px ${FONT}`;
      ctx.fillText(stat.label, x + 28, y + 152);
    });
    y += 190;

    // Top 5: o 1º grande, os outros em fila
    if (top.length) {
      y += 90;
      ctx.fillStyle = BRAND;
      ctx.font = `bold 30px ${FONT}`;
      ctx.fillText(spaced('NOTAS MAIS ALTAS'), PAD, y);
      y += 30;
      const firstWidth = 300;
      const firstHeight = 450;
      drawCover(ctx, covers[0], PAD, y, firstWidth, firstHeight, top[0]!.title);
      const textX = PAD + firstWidth + 36;
      const textWidth = width - PAD - textX;
      ctx.fillStyle = '#fafafa';
      ctx.font = `bold 52px ${FONT}`;
      let ty = y + 70;
      for (const line of wrapLines(
        top[0]!.title_english || top[0]!.title,
        textWidth,
        (v) => ctx.measureText(v).width,
        3,
      )) {
        ctx.fillText(line, textX, ty);
        ty += 62;
      }
      ctx.fillStyle = BRAND;
      ctx.font = `900 64px ${FONT}`;
      ctx.fillText(`★ ${top[0]!.score.toFixed(1)}`, textX, ty + 20);

      const rest = top.slice(1);
      if (rest.length) {
        const thumbWidth = (textWidth - 16 * 3) / 4;
        rest.forEach((anime, index) => {
          drawCover(
            ctx,
            covers[index + 1],
            textX + index * (thumbWidth + 16),
            y + firstHeight - thumbWidth * 1.5,
            thumbWidth,
            thumbWidth * 1.5,
            anime.title,
          );
        });
      }
      y += firstHeight;
    }

    // Destaques em linhas
    const highlights: [string, string][] = [];
    if (recap.top_genres.length)
      highlights.push([
        recap.top_genres.length > 1 ? 'Gêneros do ano' : 'Gênero do ano',
        recap.top_genres.map((genre) => genre.name).join(' · '),
      ]);
    if (recap.top_character) highlights.push(['Personagem do ano', recap.top_character.name]);
    const peak = recap.months.indexOf(Math.max(...recap.months));
    if (recap.completed_count > 0)
      highlights.push([
        'Mês mais animado',
        MONTH_NAMES[peak]!.replace(/^./, (letter) => letter.toUpperCase()),
      ]);
    if (recap.reviews_count > 0) highlights.push(['Resenhas', String(recap.reviews_count)]);

    y += 60;
    const rowHeight = 96;
    if (character && recap.top_character) {
      const size = rowHeight * Math.min(highlights.length, 4) - 24;
      if (size > 120)
        drawCover(
          ctx,
          character,
          width - PAD - size * 0.7,
          y + 12,
          size * 0.7,
          size,
          recap.top_character.name,
        );
    }
    for (const [label, value] of highlights.slice(0, 4)) {
      ctx.fillStyle = '#a1a1aa';
      ctx.font = `28px ${FONT}`;
      ctx.fillText(label, PAD, y + 40);
      ctx.fillStyle = '#fafafa';
      ctx.font = `bold 40px ${FONT}`;
      ctx.fillText(
        wrapLines(value, width - PAD * 2 - 280, (v) => ctx.measureText(v).width, 1)[0]!,
        PAD,
        y + 86,
      );
      y += rowHeight;
    }

    ctx.fillStyle = '#a1a1aa';
    ctx.font = `28px ${FONT}`;
    ctx.fillText(`${author} · faça a sua em favespace`, PAD, height - 110);

    signal?.throwIfAborted();
    return await new Promise<Blob>((resolve, reject) =>
      canvas.toBlob(
        (value) => (value ? resolve(value) : reject(new Error('Falha ao gerar o PNG.'))),
        'image/png',
      ),
    );
  } finally {
    covers.forEach((image) => image?.close());
    character?.close();
  }
}
