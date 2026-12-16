<script setup lang="ts">
import { computed, ref } from 'vue';
import { profileApi } from '@/api';
import type { PersonSummary } from '@/api/types';
import { useAsync } from '@/composables/useAsync';
import { useToast } from '@/composables/useToast';
import { errorMessage } from '@/lib/http';
import UserRow from '@/components/social/UserRow.vue';
import AsyncState from '@/components/ui/AsyncState.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import PaginationBar from '@/components/ui/PaginationBar.vue';

const toast = useToast();
const page = ref(1);
const blocks = useAsync((signal) => profileApi.blocks(page.value, signal), { watch: [page] });
const people = computed(() => (blocks.data.value?.data ?? []).map((item) => item.blocked));

const busy = ref<number>();
async function unblock(person: PersonSummary) {
  busy.value = person.id;
  try {
    await profileApi.unblock(person.id);
    toast.success(`Você desbloqueou ${person.name}.`);
    // Último da página: volta uma, e a troca de página já recarrega.
    if (people.value.length === 1 && page.value > 1) page.value--;
    else await blocks.reload();
  } catch (error) {
    toast.error(errorMessage(error));
  } finally {
    busy.value = undefined;
  }
}
</script>

<template>
  <section class="flex flex-col gap-4 py-8">
    <div>
      <h3 class="text-lg font-bold">Pessoas bloqueadas</h3>
      <p class="text-sm text-muted">
        Vocês não veem as publicações um do outro nem trocam mensagens. Para bloquear, use o botão
        no perfil da pessoa.
      </p>
    </div>
    <AsyncState
      :loading="blocks.loading.value && !blocks.data.value"
      :error="blocks.error.value"
      :empty="!people.length"
      empty-text="Você não bloqueou ninguém."
      @retry="blocks.reload"
    >
      <ul class="flex flex-col">
        <UserRow v-for="person in people" :key="person.id" :person="person">
          <BaseButton
            size="sm"
            variant="outline"
            :loading="busy === person.id"
            :aria-label="`Desbloquear ${person.name}`"
            @click="unblock(person)"
          >
            Desbloquear
          </BaseButton>
        </UserRow>
      </ul>
      <PaginationBar
        v-if="blocks.data.value"
        :page="blocks.data.value.meta.current_page"
        :last-page="blocks.data.value.meta.last_page"
        @change="page = $event"
      />
    </AsyncState>
  </section>
</template>
