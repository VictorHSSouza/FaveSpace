<script setup lang="ts">
import { computed } from 'vue';
import type { MessageAttachment } from '@/api/types';
import { useSession } from '@/composables/useSession';
import { textNotice } from '@/lib/spoiler';
import { attachmentLabel, attachmentRoute } from '@/lib/messages';
import CoverImage from '@/components/ui/CoverImage.vue';
import UserAvatar from '@/components/ui/UserAvatar.vue';

const props = defineProps<{ attachment: MessageAttachment }>();
const { user } = useSession();
const to = computed(() => attachmentRoute(props.attachment));
const tierNouns = { franchise: 'animes', anime: 'temporadas', character: 'personagens' } as const;
const item = computed(() => {
  const value = props.attachment;
  if (!value.available || value.type === 'tiers' || value.type === 'favorites') return null;
  if (value.type === 'franchise')
    return { eyebrow: 'Anime', title: value.title, image: value.image };
  if (value.type === 'character')
    return { eyebrow: 'Personagem', title: value.name, image: value.image };
  const notice = textNotice(
    {
      spoiler: value.contains_spoilers,
      ownerId: value.author?.id,
      franchiseId: value.franchise_id,
    },
    user.value,
  );
  return {
    eyebrow: `Resenha de ${value.author?.name ?? 'alguém'}`,
    title: value.title ?? 'Resenha',
    image: value.image,
    excerpt: notice ? `${notice}.` : value.contains_spoilers ? 'Contém spoiler.' : value.excerpt,
  };
});
</script>

<!-- Item enviado na conversa. Sem acesso (ficou privado, perfil fechado...) vira um aviso. -->
<template>
  <p
    v-if="!attachment.available"
    class="rounded-lg border-2 border-dashed border-line px-3 py-2 text-sm text-muted"
  >
    Conteúdo indisponível: {{ attachmentLabel(attachment.type) }} que você não pode ver.
  </p>
  <RouterLink
    v-else-if="to"
    :to="to"
    class="flex w-72 max-w-full items-center gap-3 rounded-lg border-2 border-line bg-canvas p-2 text-ink focus-ring transition-colors hover:border-ink"
  >
    <template v-if="attachment.type === 'tiers' || attachment.type === 'favorites'">
      <UserAvatar :name="attachment.owner.name" :src="attachment.owner.avatar" size="sm" />
      <span class="min-w-0 text-sm">
        <span class="block font-semibold">
          {{
            attachment.type === 'favorites'
              ? 'Favoritos'
              : `Tier list de ${tierNouns[attachment.kind]}`
          }}
        </span>
        <span class="block truncate text-muted">de {{ attachment.owner.name }}</span>
      </span>
    </template>
    <template v-else-if="item">
      <CoverImage :src="item.image" :alt="item.title" class="h-16 w-12 shrink-0 rounded" />
      <span class="min-w-0 text-sm">
        <span class="block text-xs font-semibold tracking-wide text-muted uppercase">
          {{ item.eyebrow }}
        </span>
        <span class="line-clamp-2 font-semibold">{{ item.title }}</span>
        <span v-if="item.excerpt" class="mt-0.5 line-clamp-2 text-muted">{{ item.excerpt }}</span>
      </span>
    </template>
  </RouterLink>
</template>
