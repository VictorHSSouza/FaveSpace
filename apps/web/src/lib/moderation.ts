import type {
  ContentReportItem,
  MessageReportItem,
  ProfileReportCategory,
  UserReportItem,
} from '@/api/types';

/** Uma fila só, com os três tipos de denúncia. */
export type QueueItem =
  | { kind: 'content'; key: string; created_at: string; report: ContentReportItem }
  | { kind: 'message'; key: string; created_at: string; report: MessageReportItem }
  | { kind: 'profile'; key: string; created_at: string; report: UserReportItem };

export const profileCategoryLabels: Record<ProfileReportCategory, string> = {
  photo: 'Foto de perfil',
  name: 'Nome ou nome de usuário',
  bio: 'Bio',
  spam: 'Spam ou conta falsa',
  other: 'Outro motivo',
};

export const contentTypeLabels: Record<ContentReportItem['target_type'], string> = {
  franchise_review: 'Resenha de anime',
  anime_review: 'Resenha de temporada',
  character_review: 'Resenha de personagem',
  review_comment: 'Comentário',
};

/** Mais recentes primeiro, misturando os tipos. */
export function mergeQueue(
  content: ContentReportItem[],
  messages: MessageReportItem[],
  profiles: UserReportItem[],
): QueueItem[] {
  return [
    ...content.map((report) => ({
      kind: 'content' as const,
      key: `c${report.id}`,
      created_at: report.created_at,
      report,
    })),
    ...messages.map((report) => ({
      kind: 'message' as const,
      key: `m${report.id}`,
      created_at: report.created_at,
      report,
    })),
    ...profiles.map((report) => ({
      kind: 'profile' as const,
      key: `p${report.id}`,
      created_at: report.created_at,
      report,
    })),
  ].sort((a, b) => b.created_at.localeCompare(a.created_at) || b.key.localeCompare(a.key));
}

/** O que a moderação vai fazer: confirmado numa janela que pede o motivo. */
export interface Decision {
  title: string;
  message: string;
  action: string;
  danger?: boolean;
  run: (reason: string) => Promise<unknown>;
}
