import type { RouteLocationRaw } from 'vue-router';
import type { SavedTierTemplate, Tier, TierScaleRow } from '@/api/types';
import { TIER_PALETTE, isCustomColor, type CustomTierColor, type TierColor } from './format';

/**
 * Edição da escala de tiers (`/me/tier-settings/{category}`). O rascunho é a lista na ordem da
 * escala; cada linha guarda o `id` do tier que já existe (para manter os itens fixados nele) e a
 * nota mínima como texto, do jeito que a pessoa digita. A última faixa sempre começa em 0.
 */
export interface TierDraft {
  /** Chave estável da linha na tela (tiers novos ainda não têm `id`). */
  key: string;
  id?: number;
  name: string;
  minimum: string;
  /** Cor da paleta ou própria (`#rrggbb`); `null` usa a da posição na escala. */
  color: TierColor | CustomTierColor | null;
}

/** Um anime, temporada ou personagem na tier list. */
export interface TierItem {
  id: number;
  title: string;
  image?: string | null;
  score: number | null;
  tierId: number | null;
  /** Tier escolhido à mão, em vez do calculado pela nota. */
  pinned: boolean;
  to: RouteLocationRaw;
}

export const MAX_TIERS = 30;
export const MAX_TIER_NAME = 50;

let nextKey = 0;
const key = () => `tier-${++nextKey}`;

const decimal = (value: number) => String(Math.round(value * 10) / 10).replace('.', ',');

const knownColor = (color?: string | null): TierColor | CustomTierColor | null =>
  isCustomColor(color) ? color : color && color in TIER_PALETTE ? (color as TierColor) : null;

export const draftFromTiers = (tiers: (TierScaleRow & Partial<Pick<Tier, 'id'>>)[]): TierDraft[] =>
  [...tiers]
    .sort((a, b) => a.rank - b.rank)
    .map((tier) => ({
      key: key(),
      id: tier.id,
      name: tier.name,
      minimum: decimal(Number(tier.minimum_score)),
      color: knownColor(tier.color),
    }));

/** Nota mínima digitada ("8", "8,5" ou "8.5"), ou `null` se não for um número. */
export function parseMinimum(value: string): number | null {
  const text = value.trim().replace(',', '.');
  if (!/^\d+(\.\d+)?$/.test(text)) return null;
  return Number(text);
}

/** Um problema do rascunho e a linha em que ele aparece (`null`: vale para a escala toda). */
export interface ScaleIssue {
  index: number | null;
  message: string;
}

/** Problemas do rascunho, no máximo um por linha; vazio quando pode ser enviado. */
export function scaleIssues(draft: TierDraft[]): ScaleIssue[] {
  if (!draft.length) return [{ index: null, message: 'A escala precisa de pelo menos um tier.' }];
  if (draft.length > MAX_TIERS)
    return [{ index: null, message: `A escala pode ter no máximo ${MAX_TIERS} tiers.` }];
  const names = new Set<string>();
  const issues: ScaleIssue[] = [];
  let previous = Infinity;
  draft.forEach((tier, index) => {
    const name = tier.name.trim().toLocaleLowerCase('pt-BR');
    const minimum = parseMinimum(tier.minimum);
    const last = index === draft.length - 1; // A última começa em 0 (ver `scalePayload`).
    let message = '';
    if (!name) message = 'Dê um nome a este tier.';
    else if (names.has(name)) message = 'Já existe um tier com este nome.';
    else if (name.length > MAX_TIER_NAME) message = `Use até ${MAX_TIER_NAME} caracteres no nome.`;
    else if (last) message = '';
    else if (minimum === null || minimum > 10) message = 'A nota vai de 0 a 10.';
    else if (/[.,]\d{2,}$/.test(tier.minimum.trim())) message = 'Use no máximo uma casa decimal.';
    else if (minimum <= 0) message = 'Só o último tier começa em 0.';
    else if (minimum >= previous) message = 'A nota precisa ser menor que a do tier acima.';
    if (message) issues.push({ index, message });
    names.add(name);
    if (minimum !== null) previous = minimum;
  });
  return issues;
}

/** Notas que caem no tier ("8 a 8,9"), ou vazio enquanto as notas mínimas não fazem sentido. */
export function tierRange(draft: TierDraft[], index: number): string {
  const from = index === draft.length - 1 ? 0 : parseMinimum(draft[index].minimum);
  const above = index === 0 ? null : parseMinimum(draft[index - 1].minimum);
  if (from === null || (index > 0 && above === null)) return '';
  const to = above === null ? 10 : Math.round(above * 10 - 1) / 10;
  if (from > to) return '';
  return from === to ? decimal(from) : `${decimal(from)} a ${decimal(to)}`;
}

/** Corpo do PUT: ordem da escala, nomes sem espaços extras e a última faixa em 0. */
export const scalePayload = (draft: TierDraft[]) =>
  draft.map((tier, index) => ({
    ...(tier.id ? { id: tier.id } : {}),
    name: tier.name.trim(),
    minimum_score: index === draft.length - 1 ? 0 : (parseMinimum(tier.minimum) ?? 0),
    color: tier.color,
  }));

/**
 * Põe um tier novo na posição `index`, com a nota no meio do caminho entre as vizinhas. No fim
 * da escala, ele passa a começar em 0 e o antigo último ganha uma nota. Sem espaço entre as
 * vizinhas, a nota fica vazia para a pessoa preencher.
 */
export function insertTier(draft: TierDraft[], index: number): TierDraft[] {
  if (draft.length >= MAX_TIERS) return draft;
  const next = draft.map((tier) => ({ ...tier }));
  next.splice(index, 0, { key: key(), name: nextName(draft), minimum: '0', color: null });
  // Quem precisa de nota: o novo ou, quando ele entra no fim, o que era o último.
  const change = Math.min(index, next.length - 2);
  if (change < 0) return next;
  const top = change === 0 ? 10 : (parseMinimum(next[change - 1].minimum) ?? 10);
  const bottom = parseMinimum(next[change + 1].minimum) ?? 0;
  const middle = Math.floor(((top + bottom) / 2) * 10) / 10;
  next[change].minimum = middle > bottom && middle < top ? decimal(middle) : '';
  return next;
}

function nextName(draft: TierDraft[]) {
  const taken = new Set(draft.map((tier) => tier.name.trim().toLocaleLowerCase('pt-BR')));
  for (let n = draft.length + 1; ; n++) if (!taken.has(`tier ${n}`)) return `Tier ${n}`;
}

/**
 * Troca o tier de lugar com o vizinho. As notas mínimas ficam onde estão (são da posição na
 * escala); o que sobe ou desce é o tier — o nome, a cor e os itens fixados nele.
 */
export function moveTier(draft: TierDraft[], index: number, direction: -1 | 1): TierDraft[] {
  const other = index + direction;
  if (other < 0 || other >= draft.length) return draft;
  const next = draft.map((tier) => ({ ...tier }));
  const swap = (a: TierDraft, b: TierDraft) => ({ ...b, minimum: a.minimum });
  next[index] = swap(draft[index], draft[other]);
  next[other] = swap(draft[other], draft[index]);
  return next;
}

export const removeTier = (draft: TierDraft[], index: number) =>
  draft.length > 1 ? draft.filter((_, i) => i !== index) : draft;

export interface TierTemplate {
  label: string;
  tiers: { name: string; minimum: number; color?: TierColor | CustomTierColor | null }[];
}

/** Um modelo salvo pela pessoa, no formato dos modelos prontos. */
export const savedTemplate = (saved: SavedTierTemplate): TierTemplate => ({
  label: saved.name,
  tiers: saved.tiers.map((tier) => ({
    name: tier.name,
    minimum: tier.minimum_score,
    color: knownColor(tier.color),
  })),
});

/** Nomes iguais sem diferenciar maiúsculas nem espaços em volta. */
export const sameName = (a: string, b: string) =>
  a.trim().toLocaleLowerCase('pt-BR') === b.trim().toLocaleLowerCase('pt-BR');

export const tierTemplates: TierTemplate[] = [
  {
    label: 'Padrão (S a F)',
    tiers: [
      { name: 'S', minimum: 9 },
      { name: 'A', minimum: 8 },
      { name: 'B', minimum: 7 },
      { name: 'C', minimum: 6 },
      { name: 'D', minimum: 5 },
      { name: 'E', minimum: 4 },
      { name: 'F', minimum: 0 },
    ],
  },
  {
    label: '5 tiers',
    tiers: [
      { name: 'S', minimum: 9 },
      { name: 'A', minimum: 7.5 },
      { name: 'B', minimum: 6 },
      { name: 'C', minimum: 4 },
      { name: 'D', minimum: 0 },
    ],
  },
  {
    label: '3 tiers',
    tiers: [
      { name: 'Amei', minimum: 8 },
      { name: 'Gostei', minimum: 6 },
      { name: 'Não gostei', minimum: 0 },
    ],
  },
];

/**
 * Aplica um modelo reaproveitando os tiers atuais pela posição (o 1º continua sendo o 1º), para
 * que os itens fixados à mão sigam no tier equivalente. Os que sobram são removidos. As cores são
 * as do modelo ou, sem elas, as da posição.
 */
export const applyTemplate = (draft: TierDraft[], template: TierTemplate): TierDraft[] =>
  template.tiers.map((tier, index) => ({
    key: key(),
    id: draft[index]?.id,
    name: tier.name,
    minimum: decimal(tier.minimum),
    color: tier.color ?? null,
  }));

/** Tamanho do nome do tier na tier list: nomes curtos grandes, nomes longos menores. */
export function tierLabelSize(name: string) {
  if (name.length <= 3) return 'text-2xl sm:text-3xl';
  if (name.length <= 8) return 'text-sm sm:text-lg';
  return 'text-xs sm:text-sm break-words hyphens-auto';
}
