import { achievementApi } from '@/api';
import { useToast } from './useToast';

let last = 0;
let running: Promise<void> | undefined;

/**
 * Procura conquistas novas e avisa com um toast. Chamado ao trocar de página e junto com
 * o contador de notificações; no máximo uma vez a cada 10 s.
 */
export function checkAchievements() {
  if (running || Date.now() - last < 10_000) return running;
  last = Date.now();
  running = (async () => {
    try {
      const earned = await achievementApi.check();
      if (!earned.length) return;
      const toast = useToast();
      // O router importa este arquivo; carregá-lo sob demanda evita a dependência circular.
      const action = {
        label: 'Ver',
        run: () =>
          void import('@/router').then(({ router }) =>
            router.push({ name: 'profile', hash: '#conquistas' }),
          ),
      };
      if (earned.length > 2)
        toast.success(`🏆 Você desbloqueou ${earned.length} conquistas!`, action);
      else
        for (const item of earned) toast.success(`🏆 Conquista desbloqueada: ${item.name}`, action);
    } catch {
      // Sem rede ou sem sessão: tenta de novo na próxima troca de página.
    } finally {
      running = undefined;
    }
  })();
  return running;
}
