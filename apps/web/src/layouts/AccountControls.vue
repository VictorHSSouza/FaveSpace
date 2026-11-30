<script setup lang="ts">
import { LogOut } from 'lucide-vue-next';
import { currentUser } from '../features/auth/session';
import AvatarImage from '../components/ui/AvatarImage.vue';
import IconButton from '../components/ui/IconButton.vue';
defineProps<{ compact?: boolean; busy?: boolean }>();
defineEmits<{ logout: [] }>();
</script>
<template>
  <div class="flex min-w-0 items-center gap-2" :class="compact ? 'flex-col' : 'justify-between'">
    <RouterLink
      v-if="currentUser"
      :to="`/perfil/${currentUser.id}`"
      :aria-label="`Perfil de ${currentUser.name}`"
      :title="compact ? currentUser.name : undefined"
      class="flex min-w-0 items-center gap-3"
    >
      <AvatarImage
        class="size-11 border border-line"
        :name="currentUser.name"
        :src="currentUser.avatar"
      />
      <span v-if="!compact" class="min-w-0 text-xs"
        ><strong class="block truncate">{{ currentUser.name }}</strong
        ><span class="block truncate text-muted">{{
          currentUser.username ? '@' + currentUser.username : 'Seu perfil'
        }}</span></span
      >
    </RouterLink>
    <IconButton label="Sair da conta" :disabled="busy" @click="$emit('logout')"
      ><LogOut class="size-5"
    /></IconButton>
  </div>
</template>
