import type { User } from '../../types/shared';

export interface SessionUser extends User {
  email: string;
  email_verified_at: string | null;
  permissions?: string[];
}
