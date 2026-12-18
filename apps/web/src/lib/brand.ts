/**
 * Marca do FaveSpace, desenhada em vetor: igual em todo aparelho, sem fonte de terceiros.
 * O símbolo é um F feito das fileiras de uma tier list. Base das letras em y = 13.
 */

/** Fileiras do símbolo; a última, menor, leva a cor da marca. */
export const brandBars = [
  { x: 0, y: -137, width: 132, height: 42 },
  { x: 0, y: -83, width: 91, height: 42 },
  { x: 0, y: -29, width: 42, height: 42 },
];
export const BAR_RADIUS = 12;

/** Letras de "favespace": traços de 26 de espessura e o "v", que é preenchido. */
export const LETTER_STROKE = 26;
export const WORD_X = 178;
export const letterStrokes =
  'M85,-146H73A34,34 0 0 0 39,-112V13M13,-100H81M195,-100H135A24,24 0 0 0 111,-76V-24A24,24 0 0 0 135,0H195M195,-113V13M347,-50H431V-76A24,24 0 0 0 407,-100H371A24,24 0 0 0 347,-76V-24A24,24 0 0 0 371,0H429M536,-100H497A25,25 0 0 0 497,-50H513A25,25 0 0 1 513,0H472M580,-100H640A24,24 0 0 1 664,-76V-24A24,24 0 0 1 640,0H580M580,-113V48M790,-100H730A24,24 0 0 0 706,-76V-24A24,24 0 0 0 730,0H790M790,-113V13M916,-100H858A24,24 0 0 0 834,-76V-24A24,24 0 0 0 858,0H916M957,-50H1041V-76A24,24 0 0 0 1017,-100H981A24,24 0 0 0 957,-76V-24A24,24 0 0 0 981,0H1039';
export const letterFill = 'M219,-113H247.6L274,-32.7L300.4,-113H329L287.6,13H260.4Z';

export const BRAND_WIDTH = 1233;

/** Cor da última fileira do símbolo na paleta ativa (`--fs-mark` em app.css). */
function markColor() {
  const value = getComputedStyle(document.documentElement).getPropertyValue('--fs-mark').trim();
  return value || '#bbf451';
}

/** Desenha a marca num canvas escuro, com a base das letras em `y`. Devolve a largura usada. */
export function drawBrand(ctx: CanvasRenderingContext2D, x: number, y: number, size: number) {
  const scale = size / 172; // da base ao topo do "f"
  ctx.save();
  ctx.translate(x, y - 13 * scale);
  ctx.scale(scale, scale);
  brandBars.forEach((bar, index) => {
    ctx.fillStyle = index === 2 ? markColor() : '#fafafa';
    ctx.beginPath();
    ctx.roundRect(bar.x, bar.y, bar.width, bar.height, BAR_RADIUS);
    ctx.fill();
  });
  ctx.translate(WORD_X, 0);
  ctx.fillStyle = ctx.strokeStyle = '#fafafa';
  ctx.lineWidth = LETTER_STROKE;
  ctx.stroke(new Path2D(letterStrokes));
  ctx.fill(new Path2D(letterFill));
  ctx.restore();
  return BRAND_WIDTH * scale;
}
