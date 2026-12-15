<script setup lang="ts">
import { computed, watch } from 'vue';
import { tierShareApi } from '@/api';
import { useAsync } from '@/composables/useAsync';
import { useSession } from '@/composables/useSession';
import { formatDate } from '@/lib/format';
import AsyncState from '@/components/ui/AsyncState.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import UserAvatar from '@/components/ui/UserAvatar.vue';
import BrandLogo from '@/components/layout/BrandLogo.vue';

const props = defineProps<{ token: string }>();
const { isAuthenticated } = useSession();

const share = useAsync((signal) => tierShareApi.show(props.token, signal), {
  watch: [() => props.token],
});
const label = computed(() =>
  share.data.value?.category === 'character' ? 'personagens' : 'animes',
);
watch(share.data, (data) => {
  if (data?.owner) document.title = `Tier list de ${data.owner.name} · FaveSpace`;
});
</script>

<!-- Tier list compartilhada por link: aberta para qualquer pessoa, com convite para entrar. -->
<template>
  <div class="flex min-h-dvh flex-col">
    <header
      class="flex items-center justify-between gap-4 border-b border-line p-4 page-x pt-[calc(1rem+env(safe-area-inset-top))]"
    >
      <BrandLogo class="text-2xl" />
      <BaseButton v-if="isAuthenticated" to="/" variant="outline" size="sm">Abrir o app</BaseButton>
      <BaseButton v-else :to="{ name: 'auth' }" size="sm">Entrar</BaseButton>
    </header>

    <main class="flex flex-1 flex-col items-center gap-8 page-x py-10">
      <AsyncState
        :loading="share.loading.value && !share.data.value"
        :error="
          share.error.value &&
          'Esse link não existe mais. A pessoa pode ter desativado a tier list.'
        "
        @retry="share.reload"
      >
        <template v-if="share.data.value">
          <div class="flex flex-col items-center gap-3 text-center">
            <UserAvatar
              :name="share.data.value.owner?.name ?? '?'"
              :src="share.data.value.owner?.avatar"
            />
            <p class="text-sm font-bold tracking-widest text-accent uppercase">
              Tier list de {{ label }}
            </p>
            <h1 class="text-3xl font-bold text-ink-strong md:text-5xl">
              O ranking de {{ share.data.value.owner?.name }}
            </h1>
            <p class="text-sm text-muted">
              Atualizada em {{ formatDate(share.data.value.updated_at, 'long') }}
            </p>
          </div>

          <img
            :src="share.data.value.image_url"
            :alt="`Tier list de ${label} de ${share.data.value.owner?.name}`"
            class="w-full max-w-5xl rounded-xl border-2 border-line shadow-2xl"
          />

          <section
            class="flex w-full max-w-3xl flex-col items-center gap-4 rounded-2xl bg-brand/15 p-8 text-center"
          >
            <h2 class="text-2xl font-bold">Do S ao F, sem medo. E a sua?</h2>
            <p class="text-muted">
              No FaveSpace você monta sua biblioteca de animes e personagens, dá notas e a tier list
              se monta sozinha. Depois é só compartilhar.
            </p>
            <div class="flex flex-wrap justify-center gap-3">
              <template v-if="isAuthenticated">
                <BaseButton :to="{ name: 'tiers' }" icon="tiers">Ver minha tier list</BaseButton>
                <BaseButton
                  v-if="share.data.value.owner"
                  :to="{ name: 'profile', params: { id: share.data.value.owner.id } }"
                  variant="outline"
                >
                  Ver perfil
                </BaseButton>
              </template>
              <BaseButton v-else :to="{ name: 'auth' }" icon="sparkles">
                Crie a sua no FaveSpace
              </BaseButton>
            </div>
          </section>
        </template>
      </AsyncState>
    </main>
  </div>
</template>
