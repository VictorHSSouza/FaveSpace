import type { IconName } from '@/components/ui/icons';

export interface NavItem {
  label: string;
  to: string;
  icon: IconName;
  /** Só aparece para administradores. */
  admin?: boolean;
}

/** Telas disponíveis. Novas páginas entram aqui e no router. */
export const mainNavigation: NavItem[] = [
  { label: 'Home', to: '/', icon: 'home' },
  { label: 'Explorar', to: '/explorar', icon: 'search' },
  { label: 'Minha Lista', to: '/biblioteca', icon: 'list' },
  { label: 'Personagens', to: '/personagens', icon: 'user' },
  { label: 'Feed', to: '/feed', icon: 'feed' },
  { label: 'Tier List', to: '/tiers', icon: 'tiers' },
  { label: 'Desafios', to: '/desafios', icon: 'trophy' },
  { label: 'Coleções', to: '/colecoes', icon: 'compact' },
  { label: 'Citações', to: '/admin/citacoes', icon: 'quote', admin: true },
  { label: 'Sinopses', to: '/admin/descricoes', icon: 'diary', admin: true },
  { label: 'Moderar desafios', to: '/admin/desafios', icon: 'trophy', admin: true },
];

export const footerLinks: NavItem[] = [
  { label: 'Explorar animes', to: '/explorar', icon: 'search' },
  { label: 'Minha biblioteca', to: '/biblioteca', icon: 'list' },
  { label: 'Minha tier list', to: '/tiers', icon: 'tiers' },
  { label: 'Minha retrospectiva', to: '/retrospectiva', icon: 'sparkles' },
];
