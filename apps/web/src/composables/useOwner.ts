import { computed, type MaybeRefOrGetter, toValue } from 'vue';
import { profileApi } from '@/api';
import { useAsync } from './useAsync';
import { useSession } from './useSession';

/**
 * Dono do conteúdo de uma tela que serve para mim e para outras pessoas (biblioteca, tier
 * list, personagens). `ownerId` fica `undefined` quando sou eu, que é o que os endpoints
 * "meus" esperam; para outra pessoa, o perfil dela é carregado para os títulos e a privacidade.
 */
export function useOwner(id: MaybeRefOrGetter<string | number | undefined>) {
  const session = useSession();
  const requested = computed(() => {
    const value = toValue(id);
    return value === undefined || value === '' ? undefined : Number(value);
  });
  const isMe = computed(
    () => requested.value === undefined || requested.value === session.user.value?.id,
  );
  const ownerId = computed(() => (isMe.value ? undefined : requested.value));
  const owner = useAsync(
    (signal) => (ownerId.value ? profileApi.show(ownerId.value, signal) : Promise.resolve(null)),
    { watch: [ownerId] },
  );
  /** Nome para os títulos ("Biblioteca de Marina"). */
  const name = computed(() => owner.data.value?.name ?? '…');
  const canView = computed(() => isMe.value || !!owner.data.value?.can_view_content);
  return { ownerId, isMe, owner, name, canView };
}
