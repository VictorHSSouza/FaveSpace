import type { ReviewKind } from '../reviews/types';

export interface SocialNotification {
  id: string;
  read_at: string | null;
  created_at: string;
  data: {
    action?: string;
    type?: string;
    actor_id?: number;
    follow_request_id?: number;
    follow_id?: number;
    membership_id?: number;
    review_kind?: ReviewKind;
    review_id?: number;
    franchise_list_id?: number;
    catalog_list_id?: number;
  };
}
