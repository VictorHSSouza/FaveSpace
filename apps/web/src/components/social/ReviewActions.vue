<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { useRouter, type RouteLocationRaw } from 'vue-router';
import { reviewApi } from '@/api';
import type { ReviewKind, ReviewSocial } from '@/api/types';
import { useHiddenReviews } from '@/composables/useHiddenReviews';
import { useSession } from '@/composables/useSession';
import { useToast } from '@/composables/useToast';
import { favoritesRoute } from '@/lib/favorites';
import { errorMessage } from '@/lib/http';
import { hidesReview } from '@/lib/spoiler';
import ActionMenu from '@/components/ui/ActionMenu.vue';
import AppIcon from '@/components/ui/AppIcon.vue';
import ReportDialog from './ReportDialog.vue';
import ReviewComments from './ReviewComments.vue';

const props = defineProps<{
  kind: ReviewKind;
  reviewId: number;
  social: ReviewSocial;
  /** Dono da resenha: não dá para denunciar a própria. */
  ownerId?: number;
  /** Anime da resenha (personagem não tem): permite esconder as resenhas dele. */
  franchise?: { id: number; title?: string };
  /** A pessoa abriu a resenha escondida: os comentários abrem junto com ela. */
  revealed?: boolean;
  /** Só o menu de três pontos (cartão recolhido no feed). */
  menuOnly?: boolean;
  /** Abre os comentários já de início (página da resenha). */
  open?: boolean;
  /** No feed: o ícone de comentário leva à tela da resenha em vez de abrir aqui. */
  commentsTo?: RouteLocationRaw;
}>();

const { user, isVerified } = useSession();
const toast = useToast();
const router = useRouter();
const locked = computed(
  () =>
    !props.revealed &&
    hidesReview({ ownerId: props.ownerId, franchiseId: props.franchise?.id }, user.value),
);
const { menuItems } = useHiddenReviews();
const hideItems = computed(() => menuItems(props.franchise?.id, props.franchise?.title));

// Estado local otimista; volta ao do servidor quando a resenha muda.
const state = ref({ ...props.social });
const showComments = ref(!!props.open);
// Cancelar na caixa fecha os comentários e devolve o foco ao botão que os abriu.
const commentsToggle = ref<HTMLButtonElement>();
function closeComments() {
  showComments.value = false;
  commentsToggle.value?.focus();
}
watch(
  () => [props.reviewId, props.social] as const,
  () => {
    state.value = { ...props.social };
    showComments.value = !!props.open;
  },
);

async function toggle(field: 'liked' | 'saved') {
  const before = { ...state.value };
  const on = !before[field];
  state.value =
    field === 'liked'
      ? { ...before, liked: on, likes: Math.max(0, before.likes + (on ? 1 : -1)) }
      : { ...before, saved: on };
  try {
    if (field === 'liked') await reviewApi.like(props.kind, props.reviewId, on);
    else {
      await reviewApi.save(props.kind, props.reviewId, on);
      if (on)
        toast.success('Resenha salva nos seus favoritos.', {
          label: 'Ver',
          run: () => void router.push(favoritesRoute('reviews')),
        });
      else toast.success('Resenha removida dos salvos.');
    }
  } catch (reason) {
    state.value = before;
    toast.error(errorMessage(reason));
  }
}

const reporting = ref(false);
const reportPending = ref(false);
async function report(reason: string) {
  if (!reason) return;
  reportPending.value = true;
  try {
    await reviewApi.report(props.kind, props.reviewId, reason);
    toast.success('Denúncia enviada. Obrigado por avisar.');
    reporting.value = false;
  } catch (error) {
    toast.error(errorMessage(error));
  } finally {
    reportPending.value = false;
  }
}

const button =
  'inline-flex items-center gap-1.5 rounded-lg px-2 py-1.5 text-sm focus-ring transition-colors hover:bg-hover disabled:pointer-events-none disabled:opacity-60';
const tone = (active: boolean) => (active ? 'text-accent' : 'text-muted hover:text-ink');
</script>

<!-- Curtir, comentar, salvar e denunciar uma resenha; os comentários abrem logo abaixo. -->
<template>
  <div class="flex flex-col gap-4">
    <div class="-ms-2 flex flex-wrap items-center gap-1">
      <template v-if="!menuOnly">
        <button
          type="button"
          :class="[button, tone(state.liked)]"
          :aria-pressed="state.liked"
          :disabled="!isVerified"
          :title="isVerified ? undefined : 'Confirme seu e-mail para curtir'"
          @click="toggle('liked')"
        >
          <AppIcon name="heart" :solid="state.liked" class="size-5" />
          <span class="tabular-nums">{{ state.likes }}</span>
          <span class="sr-only">{{ state.liked ? 'Descurtir' : 'Curtir' }}</span>
        </button>
        <RouterLink
          v-if="commentsTo"
          :to="commentsTo"
          :class="[button, 'text-muted hover:text-ink']"
        >
          <AppIcon name="chat" class="size-5" />
          <span class="tabular-nums">{{ state.comments }}</span>
          <span class="sr-only">comentários: abrir a resenha</span>
        </RouterLink>
        <button
          v-else
          ref="commentsToggle"
          type="button"
          :class="[button, showComments && !locked ? 'text-ink' : 'text-muted hover:text-ink']"
          :aria-expanded="showComments && !locked"
          :disabled="locked"
          :aria-controls="`comments-${kind}-${reviewId}`"
          @click="showComments = !showComments"
        >
          <AppIcon name="chat" class="size-5" />
          <span class="tabular-nums">{{ state.comments }}</span>
          <span class="sr-only">comentários</span>
        </button>
        <button
          type="button"
          :class="[button, tone(state.saved)]"
          :aria-pressed="state.saved"
          :disabled="!isVerified"
          @click="toggle('saved')"
        >
          <AppIcon name="bookmark" :solid="state.saved" class="size-5" />
          <span class="max-sm:sr-only">{{ state.saved ? 'Salva' : 'Salvar' }}</span>
        </button>
      </template>
      <ActionMenu
        v-if="ownerId !== user?.id && hideItems.length"
        class="ms-auto"
        label="Mais opções da resenha"
        :items="[
          ...hideItems,
          { label: 'Denunciar resenha', icon: 'flag', run: () => (reporting = true) },
        ]"
      />
      <button
        v-else-if="ownerId !== user?.id"
        type="button"
        :class="[button, 'ms-auto text-muted hover:text-ink']"
        @click="reporting = true"
      >
        <AppIcon name="flag" class="size-4" />
        <span class="sr-only">Denunciar resenha</span>
      </button>
    </div>

    <ReviewComments
      v-if="showComments && !locked"
      :id="`comments-${kind}-${reviewId}`"
      :kind="kind"
      :review-id="reviewId"
      @count="state.comments = Math.max(0, state.comments + $event)"
      @close="closeComments"
    />

    <ReportDialog
      :open="reporting"
      title="Resenha"
      :pending="reportPending"
      @close="reporting = false"
      @submit="report"
    />
  </div>
</template>
