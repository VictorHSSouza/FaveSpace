<script setup lang="ts">
import PageHeading from '../../components/ui/PageHeading.vue';
import ButtonLink from '../../components/ui/ButtonLink.vue';
import { useFeedQuery } from './queries';

import AppButton from '../../components/ui/AppButton.vue';

import { computed } from 'vue';
import { ListVideo } from 'lucide-vue-next';

import ActivityCard from './ActivityCard.vue';
import { uniqueFeed } from './feed';
import { currentUser, canWrite } from '../auth/session';
import AvatarImage from '../../components/ui/AvatarImage.vue';
import AsyncState from '../../components/ui/AsyncState.vue';
const feed = useFeedQuery();
const items = computed(() => uniqueFeed(feed.data.value?.pages ?? []));
</script>
<template>
  <PageHeading>
    <div>
      <h1>Atividades</h1>
      <p>Pessoas que você segue</p>
    </div>
    <AppButton
      class="text-xs"
      :disabled="feed.isFetching.value"
      @click="feed.refetch()"
      variant="ghost"
    >
      Atualizar
    </AppButton>
  </PageHeading>
  <div class="flex gap-4 border-b border-line py-6 [&>div]:min-w-0 [&>div]:flex-1">
    <AvatarImage :name="currentUser?.name || 'Seu perfil'" :src="currentUser?.avatar" />
    <div>
      <RouterLink class="block py-2 pb-5 text-sm text-muted" to="/minha-lista?editar=1"
        >Atualizar nota, status ou review</RouterLink
      >
      <div class="flex flex-wrap items-center justify-between gap-3">
        <span class="inline-flex items-center gap-1.5 text-xs text-muted [&>svg]:size-3.5"
          ><ListVideo />Da sua lista</span
        ><ButtonLink to="/minha-lista?editar=1" variant="primary">{{
          canWrite() ? 'Atualizar' : 'Ver lista'
        }}</ButtonLink>
      </div>
    </div>
  </div>
  <div class="flex justify-between gap-3 border-b border-line py-4 text-sm [&>span]:text-muted">
    <strong>Seguindo</strong><span>Atividade recente</span>
  </div>
  <AsyncState
    :loading="feed.isPending.value"
    :error="feed.error.value"
    :empty="!items.length"
    empty-title="Nenhuma atividade por aqui"
    @retry="feed.refetch()"
    ><template #empty
      ><p>As atualizações de listas das pessoas que você segue aparecem aqui.</p>
      <RouterLink to="/explorar">Explorar catálogo</RouterLink></template
    >
    <ActivityCard v-for="item in items" :key="`${item.type}:${item.id}`" :item="item" />
    <AppButton
      v-if="feed.hasNextPage.value"
      class="my-5 w-full"
      :disabled="feed.isFetchingNextPage.value"
      @click="feed.fetchNextPage()"
    >
      {{ feed.isFetchingNextPage.value ? 'Carregando…' : 'Carregar mais' }}
    </AppButton></AsyncState
  >
</template>
