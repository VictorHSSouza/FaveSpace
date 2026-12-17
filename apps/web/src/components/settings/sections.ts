import type { IconName } from '@/components/ui/icons';

export interface SettingsSection {
  /** Nome da rota (ver router). */
  name: string;
  label: string;
  hint: string;
  icon: IconName;
}

/** Seções da página de configurações, na ordem do menu. */
export const settingsSections: SettingsSection[] = [
  {
    name: 'account-settings',
    label: 'Conta',
    hint: 'Perfil, e-mail, senha e aparelhos',
    icon: 'user',
  },
  {
    name: 'privacy',
    label: 'Privacidade',
    hint: 'Quem vê você, mensagens e bloqueios',
    icon: 'eye',
  },
  {
    name: 'spoiler-settings',
    label: 'Spoilers',
    hint: 'Avisos de spoiler e resenhas escondidas',
    icon: 'feed',
  },
  {
    name: 'activity-settings',
    label: 'Atividade',
    hint: 'Resumo da semana e retrospectivas',
    icon: 'chart',
  },
  { name: 'push-settings', label: 'Notificações', hint: 'O que avisar no aparelho', icon: 'bell' },
  {
    name: 'app-settings',
    label: 'Aparência e aplicativo',
    hint: 'Tema claro ou escuro e instalação',
    icon: 'sun',
  },
];
