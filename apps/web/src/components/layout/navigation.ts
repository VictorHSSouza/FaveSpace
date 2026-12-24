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
];

/** Atalhos do pé da tela no celular (ver BottomNav): cinco, para caberem com nome em 320 px. */
export const shortcutNavigation: NavItem[] = [
  { label: 'Home', to: '/', icon: 'home' },
  { label: 'Explorar', to: '/explorar', icon: 'search' },
  { label: 'Biblioteca', to: '/biblioteca', icon: 'list' },
  { label: 'Feed', to: '/feed', icon: 'feed' },
  { label: 'Mensagens', to: '/mensagens', icon: 'chat' },
];

/** O item leva à tela aberta ou a uma que fica dentro dela. */
export function isActivePath(to: string, path: string) {
  if (to === '/') return path === '/';
  return path.startsWith(to.startsWith('/admin') ? '/admin' : to);
}

/** Número ao lado do item; vazio quando não há nada. */
export const countBadge = (value: number) => (value > 99 ? '99+' : value > 0 ? String(value) : '');

/** Telas de administração: no menu aparecem como um item só (ver AdminNav). */
export const adminNavigation: NavItem[] = [
  { label: 'Denúncias', to: '/admin/denuncias', icon: 'flag', permission: 'users.manage' },
  {
    label: 'Citações',
    to: '/admin/citacoes',
    icon: 'quote',
    permission: 'character.quotes.manage',
  },
  { label: 'Sinopses', to: '/admin/descricoes', icon: 'diary', permission: 'descriptions.manage' },
  {
    label: 'Apelidos',
    to: '/admin/apelidos',
    icon: 'user',
    permission: 'character.nicknames.manage',
  },
  {
    label: 'Desafios',
    to: '/admin/desafios',
    icon: 'trophy',
    permission: 'challenges.manage',
  },
  { label: 'Equipe', to: '/admin/equipe', icon: 'shield', permission: 'roles.manage' },
  { label: 'Acessos', to: '/admin/acessos', icon: 'lock', permission: 'accounts.access' },
];

/** Só o que não está no menu lateral. */
export const footerLinks: NavItem[] = [
  { label: 'Instalar aplicativo', to: '/configuracoes/aplicativo', icon: 'download' },
  { label: 'Termos de uso', to: '/termos', icon: 'diary' },
  { label: 'Privacidade', to: '/privacidade', icon: 'lock' },
];
