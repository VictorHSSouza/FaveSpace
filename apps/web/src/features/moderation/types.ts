export interface Report {
  id: number;
  status: string;
  reason: string;
  original_target_type?: string;
  original_target_id?: number;
}

export interface ModerationEvent {
  id: number;
  action: string;
  reason: string;
  created_at: string;
}
