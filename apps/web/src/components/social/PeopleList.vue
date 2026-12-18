<script setup lang="ts">
import { reactive } from 'vue';
import type { PersonTaste, Profile } from '@/api/types';
import { useSession } from '@/composables/useSession';
import FavoriteCovers from './FavoriteCovers.vue';
import FollowButton from './FollowButton.vue';
import TastePill from './TastePill.vue';
import UserRow from './UserRow.vue';

/** Na busca, cada pessoa vem com o gosto em relação ao meu; em seguidores e seguindo, não. */
defineProps<{ people: (Profile & Partial<PersonTaste>)[] }>();
defineSlots<{ actions?: (props: { person: Profile }) => unknown }>();
const session = useSession();

// As listas vêm de `useAsync` (shallowRef): o novo estado de seguir fica aqui, por pessoa.
type FollowState = Pick<Profile, 'viewer_follows' | 'viewer_follow_requested'>;
const changed = reactive(new Map<number, FollowState>());
const withState = (person: Profile): Profile => ({ ...person, ...changed.get(person.id) });
</script>

<!-- Lista de pessoas com o botão de seguir (busca, seguidores, seguindo). -->
<template>
  <ul class="flex flex-col">
    <UserRow
      v-for="person in people"
      :key="person.id"
      :person="person"
      :avatar-size="person.compatibility ? 'card' : undefined"
    >
      <template v-if="person.compatibility" #details>
        <TastePill :compatibility="person.compatibility" />
      </template>
      <template v-if="person.favorites" #aside>
        <FavoriteCovers :favorites="person.favorites" />
      </template>
      <FollowButton
        v-if="person.id !== session.user.value?.id"
        :profile="withState(person)"
        size="sm"
        @changed="changed.set(person.id, $event)"
      />
      <slot name="actions" :person="person" />
    </UserRow>
  </ul>
</template>
