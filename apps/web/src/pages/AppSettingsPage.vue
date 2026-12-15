<script setup lang="ts">
import { useInstall } from '@/composables/useInstall';
import { useToast } from '@/composables/useToast';
import { errorMessage } from '@/lib/http';
import BaseButton from '@/components/ui/BaseButton.vue';
import PageHero from '@/components/ui/PageHero.vue';

const { mode, install } = useInstall();
const toast = useToast();

async function start() {
  try {
    if (await install()) toast.success('FaveSpace instalado. Procure o ícone no seu aparelho.');
  } catch (reason) {
    toast.error(errorMessage(reason));
  }
}

const iosSteps = [
  'Abra este site no Safari.',
  'Toque no botão Compartilhar, o quadrado com uma seta para cima.',
  'Escolha “Adicionar à Tela de Início” e confirme em “Adicionar”.',
  'Abra pelo ícone novo e entre com a sua conta uma vez.',
];
</script>

<template>
  <section class="flex flex-col divide-y divide-line page-x py-12 md:py-16">
    <PageHero
      eyebrow="Aplicativo"
      title="O FaveSpace no seu aparelho."
      subtitle="Instale e abra pelo ícone, em tela cheia. É o mesmo site, sempre na última versão, e quase não ocupa espaço."
    >
      <template #actions>
        <BaseButton :to="{ name: 'profile' }" icon="user" variant="outline">Ver perfil</BaseButton>
      </template>
    </PageHero>

    <section class="flex max-w-3xl flex-col items-start gap-4 py-8" aria-live="polite">
      <h2 class="text-xl font-bold">Instalar</h2>
      <p v-if="mode === 'installed'" class="text-muted">
        Pronto: você já está usando o aplicativo neste aparelho.
      </p>
      <template v-else-if="mode === 'prompt'">
        <p class="text-muted">O navegador pede uma confirmação e coloca o ícone no aparelho.</p>
        <BaseButton icon="download" @click="start">Instalar aplicativo</BaseButton>
      </template>
      <template v-else-if="mode === 'ios'">
        <p class="text-muted">No iPhone e no iPad, a instalação é feita pelo Safari:</p>
        <ol class="flex list-decimal flex-col gap-2 ps-5">
          <li v-for="step in iosSteps" :key="step">{{ step }}</li>
        </ol>
      </template>
      <p v-else-if="mode === 'insecure'" class="text-muted">
        Este endereço não usa HTTPS, e os navegadores só instalam sites seguros.
      </p>
      <p v-else class="text-muted">
        Procure “Instalar” ou “Adicionar à tela inicial” no menu do navegador. Se você já instalou,
        abra pelo ícone. Nem todo navegador de computador tem essa opção; o Chrome e o Edge têm.
      </p>
    </section>

    <section class="flex max-w-3xl flex-col items-start gap-4 py-8">
      <h2 class="text-xl font-bold">Notificações</h2>
      <p class="text-muted">Receba avisos de mensagens e comentários neste aparelho.</p>
      <BaseButton :to="{ name: 'push-settings' }" icon="bell" variant="outline">
        Configurar notificações
      </BaseButton>
    </section>
  </section>
</template>
