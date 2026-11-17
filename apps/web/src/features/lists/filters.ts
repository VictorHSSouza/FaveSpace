import { statusLabel } from '../../lib/format';
import type { ListEntry, Status } from './types';

export interface LibraryFilters {
  search: string;
  status: string;
}

function searchText(value: string) {
  return value.normalize('NFD').replace(/\p{M}/gu, '').toLocaleLowerCase('pt-BR').trim();
}

export function filterLibrary(entries: ListEntry[], filters: LibraryFilters) {
  const terms = searchText(filters.search).split(/\s+/).filter(Boolean);
  return entries.filter((entry) => {
    const matchesStatus =
      !filters.status ||
      (filters.status === 'none'
        ? entry.status_id == null
        : String(entry.status_id) === filters.status);
    if (!matchesStatus) return false;
    const title = searchText(`${entry.franchise.title} ${entry.franchise.title_english ?? ''}`);
    return terms.every((term) => title.includes(term));
  });
}

export function libraryStatusOptions(entries: ListEntry[], statuses?: Status[]) {
  const available = statuses?.length
    ? statuses
    : entries.flatMap((entry) => (entry.status ? [entry.status] : []));
  const unique = new Map(available.map((status) => [status.id, status]));
  return [
    ...Array.from(unique.values(), (status) => ({
      value: String(status.id),
      label: statusLabel(status.status),
    })),
    { value: 'none', label: 'Sem status' },
  ];
}
