import type { IconName } from '@/components/ui/icons';

export interface NavItem {
  label: string;
  to: string;
  icon: IconName;
  /** Só aparece para quem tem esta permissão. */
  permission?: string;
}

/** Telas disponíveis. Novas páginas entram aqui e no router. */
export const mainNavigation: NavItem[] = [
  { label: 'Home', to: '/', icon: 'home' },
  { label: 'Explorar', to: '/explorar', icon: 'search' },
  { label: 'Minha biblioteca', to: '/biblioteca', icon: 'list' },
  { label: 'Personagens', to: '/personagens', icon: 'user' },
  { label: 'Feed', to: '/feed', icon: 'feed' },
  { label: 'Mensagens', to: '/mensagens', icon: 'chat' },
  { label: 'Tier list', to: '/tiers', icon: 'tiers' },
  { label: 'Desafios', to: '/desafios', icon: 'trophy' },
  { label: 'Coleções', to: '/colecoes', icon: 'compact' },
  {
    label: 'Citações',
    to: '/admin/citacoes',
    icon: 'quote',
    permission: 'character.quotes.manage',
  },
  { label: 'Sinopses', to: '/admin/descricoes', icon: 'diary', permission: 'descriptions.manage' },
  {
    label: 'Moderar desafios',
    to: '/admin/desafios',
    icon: 'trophy',
    permission: 'challenges.manage',
  },
];

export const footerLinks: NavItem[] = [
  { label: 'Explorar animes', to: '/explorar', icon: 'search' },
  { label: 'Minha biblioteca', to: '/biblioteca', icon: 'list' },
  { label: 'Minha tier list', to: '/tiers', icon: 'tiers' },
  { label: 'Minha retrospectiva', to: '/retrospectiva', icon: 'sparkles' },
  { label: 'Instalar aplicativo', to: '/configuracoes/aplicativo', icon: 'download' },
];
