<script setup lang="ts">
import { ref } from 'vue';
import type { Comment } from './types';
import { currentUser, canWrite } from '../auth/session';
import { date } from '../../lib/format';
import AvatarImage from '../../components/ui/AvatarImage.vue';
import AppButton from '../../components/ui/AppButton.vue';
defineProps<{ comment: Comment; busy: boolean }>();
defineEmits<{
  reply: [id: number];
  favorite: [comment: Comment];
  edit: [comment: Comment];
  remove: [comment: Comment];
  report: [comment: Comment];
}>();
const shown = ref(false);
</script>
<template>
  <article
    :id="`comment-${comment.id}`"
    class="border-b border-line py-5"
    :class="comment.parent_id ? 'ml-4 border-l pl-4 sm:ml-6 sm:pl-6' : ''"
  >
    <div class="flex min-w-0 flex-wrap items-center gap-3">
      <AvatarImage
        :name="comment.user?.name || 'Pessoa'"
        :src="comment.user?.avatar"
        small
      /><RouterLink v-if="comment.user" :to="`/perfil/${comment.user.id}`"
        ><strong class="text-xs">{{ comment.user.name }}</strong></RouterLink
      ><span class="text-xs text-muted">{{ date(comment.created_at) }}</span>
    </div>
    <p v-if="comment.parent_id" class="text-xs text-muted">
      Resposta ao comentário #{{ comment.parent_id }}
    </p>
    <AppButton
      v-if="comment.contains_spoilers && !shown"
      class="text-xs"
      @click="shown = true"
      variant="ghost"
    >
      Mostrar comentário com spoiler
    </AppButton>
    <p v-else class="mt-3 wrap-anywhere whitespace-pre-wrap">{{ comment.body }}</p>
    <div class="mt-3 flex flex-wrap items-center gap-3">
      <AppButton
        v-if="!comment.parent_id"
        class="text-xs"
        :disabled="!canWrite()"
        @click="$emit('reply', comment.id)"
        variant="ghost"
      >
        Responder</AppButton
      ><AppButton
        class="text-xs"
        :aria-pressed="Boolean(comment.viewer_favorited)"
        :disabled="busy || !canWrite()"
        @click="$emit('favorite', comment)"
        variant="ghost"
      >
        {{ comment.viewer_favorited ? 'Texto salvo' : 'Salvar texto' }}</AppButton
      ><template v-if="comment.user?.id === currentUser?.id"
        ><AppButton
          class="text-xs"
          :disabled="!canWrite()"
          @click="$emit('edit', comment)"
          variant="ghost"
        >
          Editar</AppButton
        ><AppButton
          class="text-xs"
          :disabled="!canWrite()"
          @click="$emit('remove', comment)"
          variant="ghost"
        >
          Excluir
        </AppButton></template
      ><AppButton
        class="text-xs"
        :disabled="!canWrite()"
        @click="$emit('report', comment)"
        variant="ghost"
      >
        Denunciar
      </AppButton>
    </div>
  </article>
</template>
