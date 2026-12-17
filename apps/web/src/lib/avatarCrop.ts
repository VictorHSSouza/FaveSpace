/** Lado do quadrado enviado à API. */
export const AVATAR_SIZE = 512;
/** Maior arquivo aceito do aparelho, antes do recorte. */
export const MAX_SOURCE_BYTES = 8 * 1024 * 1024;
/** Maior arquivo que a API aceita, depois do recorte. */
export const MAX_UPLOAD_BYTES = 1024 * 1024;
export const ACCEPTED_TYPES = ['image/jpeg', 'image/png', 'image/webp'];
export const MAX_ZOOM = 4;

export interface CropState {
  /** Canto superior esquerdo da imagem dentro da moldura, em px da moldura. */
  x: number;
  y: number;
  /** 1 = a imagem cobre a moldura no lado menor. */
  zoom: number;
}

/** Quanto a imagem cresce (px da moldura por px da imagem) com o zoom dado. */
export const scaleFor = (width: number, height: number, frame: number, zoom: number) =>
  (frame / Math.min(width, height)) * zoom;

/** Mantém a moldura sempre coberta: a imagem não pode deixar borda vazia. */
export function clampCrop(
  state: CropState,
  width: number,
  height: number,
  frame: number,
): CropState {
  const zoom = Math.min(MAX_ZOOM, Math.max(1, state.zoom));
  const scale = scaleFor(width, height, frame, zoom);
  const limit = (value: number, size: number) => Math.min(0, Math.max(frame - size * scale, value));
  return { zoom, x: limit(state.x, width), y: limit(state.y, height) };
}

/** Começo: imagem centrada, cobrindo a moldura. */
export const centeredCrop = (width: number, height: number, frame: number): CropState => {
  const scale = scaleFor(width, height, frame, 1);
  return { zoom: 1, x: (frame - width * scale) / 2, y: (frame - height * scale) / 2 };
};

/** Zoom em torno do centro da moldura, para o que está no meio continuar no meio. */
export function zoomAround(
  state: CropState,
  zoom: number,
  width: number,
  height: number,
  frame: number,
): CropState {
  const before = scaleFor(width, height, frame, state.zoom);
  const next = Math.min(MAX_ZOOM, Math.max(1, zoom));
  const after = scaleFor(width, height, frame, next);
  const center = frame / 2;
  return clampCrop(
    {
      zoom: next,
      x: center - ((center - state.x) / before) * after,
      y: center - ((center - state.y) / before) * after,
    },
    width,
    height,
    frame,
  );
}

/** O pedaço da imagem original que a moldura mostra, em px da imagem. */
export function sourceRect(state: CropState, width: number, height: number, frame: number) {
  const scale = scaleFor(width, height, frame, state.zoom);
  return { sx: (0 - state.x) / scale, sy: (0 - state.y) / scale, size: frame / scale };
}

/**
 * Desenha o recorte num quadrado de 512 px e gera o arquivo: WebP quando o navegador sabe gerar,
 * JPEG quando não (o Safari não gera WebP). Abaixa a qualidade até caber no limite da API.
 */
export async function renderAvatar(
  image: CanvasImageSource,
  state: CropState,
  width: number,
  height: number,
  frame: number,
): Promise<Blob> {
  const canvas = document.createElement('canvas');
  canvas.width = canvas.height = AVATAR_SIZE;
  const context = canvas.getContext('2d');
  if (!context) throw new Error('canvas');
  const { sx, sy, size } = sourceRect(state, width, height, frame);
  context.fillStyle = '#fff';
  context.fillRect(0, 0, AVATAR_SIZE, AVATAR_SIZE);
  context.imageSmoothingQuality = 'high';
  context.drawImage(image, sx, sy, size, size, 0, 0, AVATAR_SIZE, AVATAR_SIZE);
  const encode = (type: string, quality?: number) =>
    new Promise<Blob | null>((resolve) => canvas.toBlob(resolve, type, quality));
  // O fundo branco vale para o JPEG, que não tem transparência.
  for (const type of ['image/webp', 'image/jpeg']) {
    for (const quality of [0.9, 0.8, 0.65]) {
      const blob = await encode(type, quality);
      if (blob?.type !== type) break;
      if (blob.size <= MAX_UPLOAD_BYTES) return blob;
    }
  }
  throw new Error('canvas');
}
