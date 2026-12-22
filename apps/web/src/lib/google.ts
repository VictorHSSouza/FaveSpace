/** O que a API manda em `?google=` quando volta do Google. */
export const googleMessages: Record<string, string> = {
  cancelado: 'A entrada com o Google foi cancelada.',
  erro: 'Não deu para falar com o Google agora. Tente de novo em instantes.',
  'nao-confirmado':
    'O Google não confirmou esse e-mail. Confirme o e-mail na conta Google ou entre com a senha.',
  'outra-conta':
    'Esse e-mail já tem conta no FaveSpace, ligada a outra conta Google. Entre com a senha ou com aquele Google.',
  suspensa: 'Esta conta está suspensa.',
  indisponivel: 'Entrar com o Google não está disponível agora.',
  'entre-primeiro': 'Entre na sua conta para ligar o Google.',
  'em-uso': 'Essa conta Google já está ligada a outra conta do FaveSpace.',
  ligado: 'Google ligado. Agora você também entra com ele.',
};
