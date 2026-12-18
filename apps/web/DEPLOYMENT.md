# Homologação do frontend com Docker

Esta configuração inicia somente o frontend do FaveSpace. O build Vue é servido por Nginx e encaminha `/api` e `/sanctum`, sem remover os caminhos, para uma API HTTP configurável. O navegador usa uma única origem, cookies e CSRF; nenhuma chave de API ou Bearer token é incluído na imagem.

O projeto Compose se chama `favespace-web`. Seu único serviço é `web`, e a porta padrão fica restrita a `127.0.0.1:8080` da VM. Ele pode ser iniciado junto dos containers de outros projetos. Node e npm são usados na construção da imagem; não precisam ser instalados no host. O processo Nginx usa o usuário `nginx`, sem capabilities adicionais. Código-fonte, `.env`, bancos de preview e dependências de desenvolvimento não entram na imagem final.

## 1. Baixar o código na VM

Com Docker Engine, Compose e Git disponíveis, execute com seu usuário:

```bash
git clone --branch frontend --single-branch https://github.com/VictorHSSouza/FaveSpace.git
cd FaveSpace
git branch --show-current
```

Se a pasta já existir, entre nela, confirme a branch `frontend` e atualize com `git pull --ff-only origin frontend`. O build contém o código commitado obtido da branch; alterações locais em outro computador não são transferidas.

## 2. Criar a rede e iniciar o frontend

Na raiz do repositório, crie a rede compartilhada caso ainda não exista:

```bash
docker network inspect favespace-test >/dev/null 2>&1 || docker network create favespace-test
docker compose -f apps/web/compose.yaml config --quiet
docker compose -f apps/web/compose.yaml up -d --build
docker compose -f apps/web/compose.yaml ps
curl -fsS http://127.0.0.1:8080/healthz
```

O último comando deve retornar `ok`. Esse healthcheck confirma somente o servidor do frontend. Sem a API, as chamadas `/api` e `/sanctum` retornam `502` e a aplicação apresenta a tela de conexão indisponível, inclusive ao tentar restaurar a sessão antes do login. Isso não é um ambiente funcional completo nem uma validação de autenticação.

A resolução do nome da API ocorre durante as requisições usando o DNS interno do Docker. O frontend pode iniciar antes da API; quando ela entrar na rede, a resolução é atualizada sem reconstruir o Vue. O Nginx preserva `Host`, incluindo a porta externa, cookies, `Origin` e CSRF. HTML é revalidado; assets com hash têm cache longo; assets inexistentes retornam `404`.

Para selecionar outra porta ou outra origem de API, configure as variáveis na execução:

```bash
FAVESPACE_WEB_PORT=8081 FAVESPACE_API_UPSTREAM=http://api:8080 \
  docker compose -f apps/web/compose.yaml up -d --build
```

`FAVESPACE_API_UPSTREAM` é uma origem HTTP(S) acessível **pelo container**, sem caminho nem barra final. O padrão é `http://api:8080`. `localhost` dentro do container aponta para o próprio frontend. Em uma origem HTTPS, o certificado da API precisa ser confiável para a imagem. Alterar a variável de ambiente recria o serviço, sem exigir um novo build do frontend.

## 3. Acessar pelo computador usando SSH

Abra outro terminal no seu computador e mantenha o túnel ativo:

```bash
ssh -l 'SEU_USUARIO' -N -L 8080:127.0.0.1:8080 IP_DA_VM
```

Abra `http://localhost:8080`. Para usuários de domínio, o argumento de `-l` pode conter o nome completo, por exemplo `vhsouza.terceiro@ad.mpmg.mp.br`. Se escolheu outra porta no passo anterior, ajuste os dois lados do túnel e as URLs do backend. Esse modo é homologação HTTP acessada pelo túnel SSH; publicação em um domínio HTTPS exige uma configuração própria de TLS/proxy e cookies.

## 4. Contrato para o chat de backend

Preparar a API e seu worker em um projeto Compose próprio, usando banco e credenciais exclusivos de homologação. A entrega de backend deve fornecer:

- Servidor **HTTP** para Laravel, acessível como `http://api:8080` pela rede externa Docker `favespace-test`. PHP-FPM puro na porta 9000 não atende esse contrato. O hostname `api` pode ser o nome do serviço ou um alias da rede; outro endereço pode ser configurado no frontend.
- Rede declarada como `external: true`, com `name: favespace-test`. O banco e o worker não precisam publicar portas no host. Somente o servidor HTTP da API precisa compartilhar a rede com o frontend.
- Banco persistente e exclusivo da homologação, `APP_KEY` gerada uma única vez, migrations e seeders necessários executados de forma controlada. Não copiar os bancos de preview/teste do frontend nem suas credenciais de fixture.
- WebSocket das mensagens em `/app/`, no mesmo endereço HTTP da API (o Compose da API já encaminha ao Reverb). Um proxy externo na frente da web precisa repassar `Upgrade` e `Connection`; sem isso, o site usa a consulta periódica.
- Sessões, cache e fila com armazenamento persistente/compartilhado, worker ativo e configuração de e-mail de homologação.
- Sanctum stateful por cookies/CSRF, incluindo validação do login pelo navegador e do PATCH das listas. O Nginx repassa `X-Forwarded-For` e `X-Forwarded-Proto` (os do Caddy, na produção); a API confia neles só vindos das redes privadas do Docker.
- `/share/` (prévia das tier lists compartilhadas) também vai para a API.
- Cabeçalhos de segurança em `docker/security-headers*.conf`, incluídos em cada `location` que tem `add_header` própria. A CSP só aceita scripts do próprio site: nada de `<script>` inline no `index.html` (o tema inicial fica em `public/theme-init.js`). A página `offline.html` fica fora da CSP.

Para o acesso inicial pelo túnel acima, o ambiente da **API** deve refletir a origem vista pelo navegador:

```dotenv
APP_ENV=staging
APP_DEBUG=false
APP_URL=http://localhost:8080
FRONTEND_URL=http://localhost:8080
CORS_ALLOWED_ORIGINS=http://localhost:8080
SANCTUM_STATEFUL_DOMAINS=localhost:8080
SESSION_DOMAIN=null
SESSION_SECURE_COOKIE=false
SESSION_DRIVER=database
CACHE_STORE=database
QUEUE_CONNECTION=database
```

`SESSION_SECURE_COOKIE=false` se aplica a este acesso HTTP pelo túnel. Um ambiente público HTTPS usa cookies seguros, origens e hostname correspondentes e deve preservar o protocolo externo através do proxy. Depois de configurar o ambiente, recriar o cache de configuração do Laravel e reiniciar os processos conforme a entrega do backend.

## Operação

Na raiz do repositório:

```bash
# Atualizar o código e reconstruir somente este projeto
git pull --ff-only origin frontend
docker compose -f apps/web/compose.yaml up -d --build

# Diagnosticar o servidor web
docker compose -f apps/web/compose.yaml logs --tail=100 web

# Parar somente o frontend do FaveSpace
docker compose -f apps/web/compose.yaml stop web
```

Não há migration, importação ou criação de conta executada automaticamente pelo frontend. A prontidão do backend deve ser verificada separadamente; `GET /api/v1/user` com `Accept: application/json`, sem sessão, deve alcançar a API e retornar `401` JSON, e `GET /sanctum/csrf-cookie` deve retornar os cookies esperados. Os fluxos completos dependem da entrega da API.

## Validação local — 18/11/2026

- Lint, validação do Compose e build multistage Linux com Node 24 aprovados. A imagem final inicia com o usuário `nginx` (UID 101 na imagem verificada), capabilities removidas e configuração Nginx válida.
- Compose iniciado em um projeto local isolado e encerrado após o teste. Healthcheck, acesso direto a rotas Vue, cache de HTML/assets, `404` para assets ausentes, `502` para API ausente e tela de conexão indisponível conferidos. Origem de API contendo caminho é rejeitada na inicialização.
- Dois cenários Playwright existentes executados através do Nginx do container: cookies/CSRF, restauração/logout e catálogo/PATCH com persistência de nota e nova versão. API real, SQLite descartável `favespace_integration_browser_3119.sqlite` e portas 3119/8099; o banco do preview não foi alterado.
- A imagem foi validada localmente em Docker Linux. A instalação na VM RHEL, a entrega do container da API, a suíte completa de navegador e o acesso público HTTPS não foram executados nesta entrega.
