import { reactive } from 'vue';
import { libraryApi } from '@/api';
import { errorMessage } from '@/lib/http';
import { useToast } from './useToast';

/** Entradas removidas que ainda aguardam o "Desfazer": as telas as escondem. */
const hidden = reactive(new Set<number>());
const removed = new Set<() => void>();

/**
 * Remoção com "Desfazer": a entrada some na hora e a API só é chamada depois do aviso,
 * então desfazer não perde notas nem resenhas.
 */
export function useLibraryRemoval() {
  const toast = useToast();

  function remove(id: number, title: string) {
    hidden.add(id);
    toast.undoable({
      message: `"${title}" foi removido da biblioteca.`,
      commit: async (leaving) => {
        // O ID continua escondido: a entrada não existe mais e assim não pisca até a lista recarregar.
        await libraryApi.remove(id, leaving);
        removed.forEach((listener) => listener());
      },
      undo: () => hidden.delete(id),
      onError: (error) => {
        hidden.delete(id);
        toast.error(`Não foi possível remover "${title}". ${errorMessage(error)}`);
      },
    });
  }

  /** Chama `listener` sempre que uma remoção chega à API (ex.: recarregar a lista). */
  function onRemoved(listener: () => void) {
    removed.add(listener);
    return () => removed.delete(listener);
  }

  return { hidden, remove, onRemoved };
}
