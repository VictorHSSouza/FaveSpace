import { statusLabel } from '../../lib/format';
import type { LibraryChoice, ListSortField, SortOrder } from './types';

const sortLabels: Record<ListSortField, Record<SortOrder, string>> = {
  tier: { asc: 'Melhores tiers primeiro', desc: 'Tiers em ordem inversa' },
  title: { asc: 'Título original (A–Z)', desc: 'Título original (Z–A)' },
  status: { asc: 'Status crescente', desc: 'Status decrescente' },
  score: { asc: 'Menor nota', desc: 'Maior nota' },
  created_at: { asc: 'Adicionadas há mais tempo', desc: 'Adicionadas recentemente' },
  updated_at: { asc: 'Atualizadas há mais tempo', desc: 'Atualizadas recentemente' },
};

export function listSortField(value: string): ListSortField {
  return Object.hasOwn(sortLabels, value) ? (value as ListSortField) : 'updated_at';
}
export function librarySortLabel(field: ListSortField, order: SortOrder) {
  return sortLabels[field][order];
}
export function librarySortOptions(available: LibraryChoice<ListSortField>[] = []) {
  return available.flatMap(({ value }) =>
    Object.hasOwn(sortLabels, value)
      ? (['desc', 'asc'] as const).map((order) => ({
          value: `${value}:${order}`,
          label: librarySortLabel(value, order),
        }))
      : [],
  );
}
export function libraryStatusOptions(statuses: LibraryChoice<number>[] = []) {
  return [
    ...statuses.map((status) => ({
      value: String(status.value),
      label: statusLabel(status.label),
    })),
    { value: 'none', label: 'Sem status' },
  ];
}
