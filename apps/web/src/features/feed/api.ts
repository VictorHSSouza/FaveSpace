import { page } from '../../lib/http';
import type { FeedItem } from './types';
export const getFeed = (currentPage: number, signal?: AbortSignal) =>
  page<FeedItem>('/feed', { page: currentPage }, signal);
