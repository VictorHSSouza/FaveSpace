<script setup lang="ts">
import type { PersonSummary } from '@/api/types';
import UserAvatar from '@/components/ui/UserAvatar.vue';

defineProps<{
  person: PersonSummary & { follows_viewer?: boolean; visibility?: string };
  /** Linha extra embaixo do @usuário (ex.: "há 2 dias"). */
  meta?: string;
  avatarSize?: 'sm' | 'md' | 'card' | 'lg';
}>();
</script>

<!-- Pessoa numa lista (busca, seguidores, pedidos): avatar e nome levam ao perfil; ações no slot. -->
<template>
  <li class="flex items-center gap-4 border-b border-line py-4 last:border-b-0">
    <RouterLink
      :to="{ name: 'profile', params: { id: person.id } }"
      class="group flex min-w-0 flex-1 items-center gap-4 rounded-xl focus-ring"
    >
      <UserAvatar :name="person.name" :src="person.avatar" :size="avatarSize" />
      <span class="flex min-w-0 flex-col">
        <span class="truncate font-semibold text-ink-strong group-hover:text-accent">
          {{ person.name }}
        </span>
        <span class="flex flex-wrap items-center gap-x-2 gap-y-1 text-sm text-muted">
          <span v-if="person.username" class="truncate">@{{ person.username }}</span>
          <span v-if="person.visibility === 'private'" class="text-xs">· privado</span>
          <span v-if="person.follows_viewer" class="rounded-full bg-hover px-2 py-0.5 text-xs">
            segue você
          </span>
        </span>
        <span v-if="meta" class="text-xs text-muted">{{ meta }}</span>
        <!-- Detalhes sem link próprio (ex.: compatibilidade). -->
        <slot name="details" />
      </span>
    </RouterLink>
    <!-- Conteúdo com links próprios, fora do link do perfil (ex.: capas favoritas). -->
    <slot name="aside" />
    <div class="flex shrink-0 items-center gap-2">
      <slot />
    </div>
  </li>
</template>
