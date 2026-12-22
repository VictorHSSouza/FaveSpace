<script setup lang="ts">
import LegalContact from '@/components/legal/LegalContact.vue';
import LegalLayout from '@/components/legal/LegalLayout.vue';
</script>

<template>
  <LegalLayout v-slot="{ legal }" title="Política de privacidade">
    <p>
      Esta política explica, de acordo com a Lei Geral de Proteção de Dados (LGPD), quais dados o
      FaveSpace guarda, para quê e o que você pode fazer com eles. Quem cuida dos dados é a
      {{ legal?.responsible ?? 'Equipe FaveSpace' }}.
    </p>

    <h2>O que guardamos</h2>
    <ul>
      <li>
        <strong>Cadastro:</strong> nome, nome de usuário, e-mail e senha (guardada embaralhada, sem
        como ser lida).
      </li>
      <li><strong>Perfil:</strong> foto e bio, se você colocar.</li>
      <li>
        <strong>O que você faz no site:</strong> biblioteca, notas, datas, resenhas, tier lists,
        coleções, comentários, curtidas, quem você segue e bloqueia, desafios e conquistas.
      </li>
      <li>
        <strong>Conta Google</strong>, se você entrar com ela: o identificador da conta, o nome e o
        e-mail que o Google informa. Não recebemos a senha do Google nem acesso a mais nada dela.
      </li>
      <li><strong>Mensagens privadas</strong> que você envia e recebe.</li>
      <li><strong>Denúncias</strong> que você faz.</li>
      <li>
        <strong>Dados técnicos:</strong> endereço de internet (IP) e navegador, nas sessões e nos
        registros do servidor, e o endereço de notificações do aparelho, se você ligar os avisos.
      </li>
      <li>
        <strong>Registro de acessos:</strong> quando você cria a conta, entra (com senha ou com o
        Google), sai, erra a senha, troca a senha ou o e-mail ou liga e desliga o Google, guardamos
        a data, o IP e o tipo de navegador (como "Chrome · Windows"). Guardamos também a data do
        último login e da última atividade.
      </li>
    </ul>

    <h2>Para quê</h2>
    <ul>
      <li>Fazer o site funcionar para você (a sua conta e o que você publica).</li>
      <li>Manter o site seguro: limites contra spam, proteção da conta e moderação.</li>
      <li>
        Investigar acessos indevidos e fraudes, com o registro de acessos. Isso é feito por legítimo
        interesse (segurança e prevenção de fraude) e para cumprir o Marco Civil da Internet. Só a
        administração do site vê esse registro.
      </li>
      <li>
        Mandar e-mails da conta: confirmar o e-mail, trocar a senha e avisar que seus dados estão
        prontos.
      </li>
      <li>Mandar notificações no aparelho, só se você ligar, e desligar quando quiser.</li>
    </ul>
    <p>Não vendemos seus dados e não usamos publicidade nem rastreadores de outras empresas.</p>

    <h2>Quem vê</h2>
    <p>
      O que você publica aparece para quem você escolheu em Configurações › Privacidade. Mensagens
      só são vistas pelas duas pessoas da conversa; a moderação só vê o trecho de uma mensagem que
      foi denunciada. As mensagens ficam guardadas no servidor e
      <strong>não têm criptografia de ponta a ponta</strong>.
    </p>

    <h2>Com quem compartilhamos</h2>
    <ul>
      <li>O serviço de hospedagem, onde o site e o banco de dados ficam.</li>
      <li>O serviço de envio de e-mails, que recebe o seu endereço e o texto do e-mail.</li>
      <li>
        O Google, só se você entrar com ele: ele fica sabendo que você entrou no FaveSpace. Para
        desligar, use Configurações › Conta.
      </li>
      <li>
        Os serviços de notificação do navegador (como Google, Apple e Mozilla), que recebem o aviso
        cifrado, se você ligar as notificações.
      </li>
      <li>
        A fonte do catálogo: capas e imagens podem ser carregadas direto dela, que então vê o
        endereço de internet do seu aparelho. Ela não recebe seus dados de conta.
      </li>
    </ul>

    <h2>Cookies e dados no aparelho</h2>
    <p>
      Usamos só os cookies necessários para manter você na conta e proteger os formulários. O
      aparelho guarda também preferências como o tema claro ou escuro.
    </p>

    <h2>Por quanto tempo</h2>
    <p>
      Enquanto a conta existir. Ao excluir a conta, ela é apagada de vez depois de 30 dias, e some
      das cópias de segurança quando elas forem substituídas. As mensagens que você enviou continuam
      com quem as recebeu, sem o seu nome. Registros técnicos do servidor são guardados por pouco
      tempo.
    </p>
    <p>
      O registro de acessos fica 6 meses, como pede o Marco Civil da Internet (art. 15), mesmo que a
      conta seja excluída antes, e depois é apagado.
    </p>

    <h2>Seus direitos</h2>
    <ul>
      <li><strong>Ver e baixar seus dados:</strong> Configurações › Conta › Baixar meus dados.</li>
      <li><strong>Corrigir:</strong> Editar perfil e Configurações › Conta.</li>
      <li><strong>Escolher quem vê:</strong> Configurações › Privacidade.</li>
      <li><strong>Desligar notificações:</strong> Configurações › Notificações.</li>
      <li><strong>Excluir a conta:</strong> Configurações › Conta › Excluir conta.</li>
    </ul>
    <p>
      Para qualquer outro pedido, fale com a gente pelo contato abaixo. Você também pode procurar a
      Autoridade Nacional de Proteção de Dados (ANPD).
    </p>

    <h2>Idade</h2>
    <p>
      O FaveSpace é para quem tem pelo menos {{ legal?.minimum_age ?? 13 }} anos. Se soubermos de
      uma conta de alguém mais novo, ela será excluída.
    </p>

    <h2>Segurança</h2>
    <p>
      As senhas ficam embaralhadas, o acesso aos dados é restrito e fazemos cópias de segurança.
      Nenhum sistema é perfeito: se algo grave acontecer com seus dados, avisaremos.
    </p>

    <h2>Mudanças nesta política</h2>
    <p>
      Quando algo importante mudar, avisamos e pedimos que você aceite de novo no próximo acesso.
      Correções de texto só mudam a data no topo.
    </p>

    <h2>Contato</h2>
    <LegalContact :legal="legal" />
  </LegalLayout>
</template>
