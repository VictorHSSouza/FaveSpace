import type { IconName } from '@/components/ui/icons';

export interface NavItem {
  label: string;
  to: string;
  icon: IconName;
}

/** Telas disponíveis. Novas páginas entram aqui e no router. */
export const mainNavigation: NavItem[] = [
  { label: 'Home', to: '/', icon: 'home' },
  { label: 'Explorar', to: '/explorar', icon: 'search' },
  { label: 'Minha Lista', to: '/biblioteca', icon: 'list' },
  { label: 'Tier List', to: '/tiers', icon: 'tiers' },
];

export const footerLinks: NavItem[] = [
  { label: 'Explorar animes', to: '/explorar', icon: 'search' },
  { label: 'Minha biblioteca', to: '/biblioteca', icon: 'list' },
  { label: 'Minha tier list', to: '/tiers', icon: 'tiers' },
];
