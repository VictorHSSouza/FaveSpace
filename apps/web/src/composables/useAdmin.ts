import { useSession } from './useSession';

/** O que a pessoa pode administrar, segundo a sessão. A API confere de novo a cada pedido. */
export function useAdmin() {
  const { user } = useSession();
  return {
    can: (permission: string) => !!user.value?.permissions?.includes(permission),
  };
}
