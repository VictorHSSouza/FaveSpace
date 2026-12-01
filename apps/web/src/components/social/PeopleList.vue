<script setup lang="ts">
import { reactive } from 'vue';
import type { Profile } from '@/api/types';
import { useSession } from '@/composables/useSession';
import FollowButton from './FollowButton.vue';
import UserRow from './UserRow.vue';

defineProps<{ people: Profile[] }>();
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
    <UserRow v-for="person in people" :key="person.id" :person="person">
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
