import { page, send } from '../../lib/http';
import type { Report, ModerationEvent } from './types';
export const getReports = (currentPage: number, signal?: AbortSignal) =>
  page<Report>('/moderation/reports', { page: currentPage }, signal);
export const getEvents = (
  filters: Record<string, string>,
  currentPage: number,
  signal?: AbortSignal,
) => page<ModerationEvent>('/moderation/events', { ...filters, page: currentPage }, signal);
export const resolveReport = (
  id: number,
  body: { status: string; action: string; reason: string },
) => send('patch', `/moderation/reports/${id}`, body);
export const suspendAccount = (id: number, body: { suspended: boolean; reason: string }) =>
  send('patch', `/moderation/users/${id}/suspension`, body);
