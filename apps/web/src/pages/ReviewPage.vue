<script setup lang="ts">
import { computed } from 'vue';
import { useRouter } from 'vue-router';
import { reviewApi } from '@/api';
import { useAsync } from '@/composables/useAsync';
import { reviewKindFromSlug } from '@/lib/feed';
import { formatDate } from '@/lib/format';
import AsyncState from '@/components/ui/AsyncState.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import ReviewBlock from '@/components/ui/ReviewBlock.vue';
import UserAvatar from '@/components/ui/UserAvatar.vue';
import FeedCardView from '@/components/social/FeedCard.vue';
import ReviewActions from '@/components/social/ReviewActions.vue';
import SendButton from '@/components/messages/SendButton.vue';

const props = defineProps<{ tipo: string; id: string }>();
const router = useRouter();

const kind = computed(() => reviewKindFromSlug(props.tipo));
const review = useAsync(
  (signal) =>
    kind.value ? reviewApi.show(kind.value, Number(props.id), signal) : Promise.resolve(null),
  { watch: [() => props.tipo, () => props.id] },
);
const data = computed(() => review.data.value);
const unavailable = computed(
  () => !review.loading.value && !review.error.value && data.value === null,
);
const social = computed(() => ({
  likes: data.value?.likes_count ?? 0,
  comments: data.value?.comments_count ?? 0,
  liked: !!data.value?.viewer_liked,
  saved: !!data.value?.viewer_favorited,
}));

// Voltar mantém o ponto do feed; quem chegou por um link vai para o feed.
function back() {
  if (window.history.state?.back) router.back();
  else void router.push({ name: 'feed' });
}
</script>

<template>
  <section class="flex flex-col gap-8 page-x py-12 md:py-16">
    <div class="flex items-center justify-between gap-3">
      <BaseButton variant="outline" size="sm" @click="back">← Voltar</BaseButton>
      <SendButton
        v-if="data && kind"
        size="sm"
        :attachment="{ type: 'review', kind, id: data.id }"
        :item-name="`Resenha de ${data.user.name}`"
      />
    </div>

    <AsyncState
      :loading="review.loading.value && data === undefined"
      :error="review.error.value"
      @retry="review.reload"
    >
      <div
        v-if="unavailable"
        class="flex max-w-3xl flex-col items-start gap-3 rounded-xl border border-dashed border-line p-8"
      >
        <h1 class="text-xl font-bold text-ink-strong">Resenha indisponível</h1>
        <p class="text-sm text-muted">
          Ela pode ter sido apagada, ou quem escreveu não a deixou visível para você.
        </p>
        <BaseButton size="sm" :to="{ name: 'feed' }">Ir para o feed</BaseButton>
      </div>

      <template v-else-if="data">
        <h1 class="sr-only">Resenha de {{ data.user.name }}</h1>
        <FeedCardView v-if="data.entry" :item="data.entry" full />

        <!-- Versão antiga: só o texto e a conversa, sem o item atual. -->
        <article v-else class="flex gap-4">
          <RouterLink
            :to="{ name: 'profile', params: { id: data.user.id } }"
            class="h-fit rounded-3xl focus-ring"
          >
            <UserAvatar :name="data.user.name" size="sm" />
          </RouterLink>
          <div class="flex min-w-0 flex-1 flex-col gap-4">
            <p class="text-sm text-muted">
              <RouterLink
                :to="{ name: 'profile', params: { id: data.user.id } }"
                class="font-bold text-ink-strong hover:underline"
              >
                {{ data.user.name }}
              </RouterLink>
              · versão {{ data.version_number }}, de {{ formatDate(data.created_at, 'long') }}. Esta
              não é a versão atual.
            </p>
            <ReviewBlock :text="data.review" :owner-id="data.user.id" quiet class="max-w-3xl" />
            <ReviewActions
              v-if="kind"
              class="max-w-3xl"
              :kind="kind"
              :review-id="data.id"
              :social="social"
              :owner-id="data.user.id"
              open
            />
          </div>
        </article>
      </template>
    </AsyncState>
  </section>
</template>
