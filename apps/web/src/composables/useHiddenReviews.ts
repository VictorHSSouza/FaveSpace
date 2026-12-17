import { computed, ref } from 'vue';
import { hiddenReviewsApi } from '@/api';
import type { ActionItem } from '@/components/ui/ActionMenu.vue';
import { errorMessage } from '@/lib/http';
import { useSession } from './useSession';
import { useToast } from './useToast';

const busy = ref<number>();

/** Animes cujas resenhas a pessoa não quer ler sem pedir. A lista vem com a sessão. */
export function useHiddenReviews() {
  const { user, isVerified } = useSession();
  const toast = useToast();
  const ids = computed(() => user.value?.hidden_review_franchise_ids);
  const isHidden = (franchiseId: number) => !!ids.value?.includes(franchiseId);

  async function set(franchiseId: number, hide: boolean, title?: string) {
    busy.value = franchiseId;
    try {
      await hiddenReviewsApi.set(franchiseId, hide);
      if (user.value) {
        const others = (ids.value ?? []).filter((id) => id !== franchiseId);
        user.value = {
          ...user.value,
          hidden_review_franchise_ids: hide ? [...others, franchiseId] : others,
        };
      }
      const what = title ? `As resenhas de ${title}` : 'As resenhas deste anime';
      toast.success(`${what} ${hide ? 'ficam escondidas para você' : 'voltaram a aparecer'}.`);
      return true;
    } catch (error) {
      toast.error(errorMessage(error));
      return false;
    } finally {
      busy.value = undefined;
    }
  }

  /** Item para o menu de três pontos; nenhum enquanto a API não conhece a opção. */
  const menuItems = (franchiseId: number | null | undefined, title?: string): ActionItem[] => {
    if (!franchiseId || !ids.value) return [];
    const hide = !isHidden(franchiseId);
    return [
      {
        label: hide ? 'Esconder resenhas' : 'Mostrar resenhas',
        icon: 'eye',
        disabled: !isVerified.value || busy.value === franchiseId,
        run: () => set(franchiseId, hide, title),
      },
    ];
  };

  return { busy, isHidden, set, menuItems };
}
