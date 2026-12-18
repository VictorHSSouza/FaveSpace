<script setup lang="ts">
import LegalContact from '@/components/legal/LegalContact.vue';
import LegalLayout from '@/components/legal/LegalLayout.vue';
</script>

<template>
  <LegalLayout v-slot="{ legal }" title="Termos de uso">
    <p>
      O FaveSpace é uma rede social para organizar e comentar os animes e personagens que você
      acompanha. Ao criar uma conta, você concorda com estas regras e com a
      <RouterLink :to="{ name: 'legal-privacy' }">Política de privacidade</RouterLink>.
    </p>

    <h2>Quem pode usar</h2>
    <p>
      É preciso ter pelo menos {{ legal?.minimum_age ?? 13 }} anos. Quem tem menos de 18 deve usar o
      site com o conhecimento dos pais ou responsáveis.
    </p>

    <h2>Sua conta</h2>
    <ul>
      <li>Use informações verdadeiras e um nome de usuário que não se passe por outra pessoa.</li>
      <li>Guarde sua senha. O que for feito com a sua conta é responsabilidade sua.</li>
      <li>Uma pessoa, uma conta. Contas automáticas ou para spam serão suspensas.</li>
    </ul>

    <h2>O que você publica</h2>
    <p>
      Notas, resenhas, comentários, tier lists, coleções e fotos continuam sendo seus. Você permite
      que o FaveSpace os mostre no site, para quem você escolheu nas configurações de privacidade.
    </p>
    <p>Não é permitido publicar:</p>
    <ul>
      <li>ofensas, ameaças, assédio ou discurso de ódio;</li>
      <li>
        conteúdo sexual envolvendo menores, ou conteúdo sexual explícito fora das regras de conteúdo
        adulto;
      </li>
      <li>dados pessoais de outras pessoas sem permissão;</li>
      <li>spam, golpes, links para pirataria ou conteúdo que viole direitos de terceiros;</li>
      <li>spoilers sem a marcação de spoiler.</li>
    </ul>

    <h2>Moderação</h2>
    <p>
      Qualquer pessoa pode denunciar uma resenha, um comentário, uma mensagem ou um perfil. A
      moderação pode esconder o conteúdo, tirar a foto ou a bio de um perfil e suspender contas que
      quebrem estas regras. As decisões ficam registradas.
    </p>

    <h2>Catálogo e imagens</h2>
    <p>
      Os dados de animes e personagens vêm de fontes externas, citadas no rodapé do site. Capas e
      imagens pertencem aos seus donos.
    </p>

    <h2>Excluir a conta</h2>
    <p>
      Você pode excluir a conta em Configurações › Conta. Ela some na hora para as outras pessoas e
      é apagada de vez depois de 30 dias; entrar de novo antes disso cancela. As mensagens que você
      enviou continuam com quem as recebeu, como “Conta excluída”.
    </p>

    <h2>Sem garantias</h2>
    <p>
      O FaveSpace está em desenvolvimento e pode mudar, ficar fora do ar ou perder funções. Fazemos
      cópias de segurança, mas não garantimos que nada será perdido.
    </p>

    <h2>Mudanças nestes termos</h2>
    <p>
      Quando algo importante mudar, avisamos e pedimos que você aceite de novo no próximo acesso.
      Correções de texto só mudam a data no topo.
    </p>

    <h2>Contato</h2>
    <LegalContact :legal="legal" />
  </LegalLayout>
</template>
