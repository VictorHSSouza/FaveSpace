# Playbook do FaveSpace

`deploy.yml` instala o FaveSpace num servidor Linux ou atualiza o que já está lá. Usa os Composes de `apps/api` e `apps/web` e o código da `main`. Há dois ambientes, escolhidos por `favespace_env`:

- `staging` (padrão): homologação, web em `127.0.0.1:8080` por túnel SSH, e-mails no Mailpit, arquivo `apps/api/.env.staging`.
- `production`: HTTPS pelo Caddy ([deploy/caddy](../caddy)) em `favespace_domain`, e-mail pelo SMTP do Brevo, backup diário com cópia fora do servidor, arquivo `apps/api/.env.production`. Com `APP_ENV=production`, o site não consulta o AniList sem `ANILIST_PUBLIC_USE_APPROVED=true`: o catálogo é o que já está no banco.

## Antes de começar

**No servidor:** Docker com Compose, Git e Python 3. O usuário precisa poder usar o Docker sem `sudo`. O playbook não instala esses programas.

**Rede:** para as notificações no aparelho, o servidor precisa alcançar, pela porta 443, `fcm.googleapis.com`, `*.push.services.mozilla.com`, `*.push.apple.com` e `*.notify.windows.com`. Sem isso, o resto do site funciona normalmente.

**Acesso ao repositório:** o servidor precisa conseguir rodar `git fetch` sem pedir senha. O repositório é público, mas os passos abaixo usam o endereço SSH, que pede uma chave de leitura cadastrada no GitHub.

**Ansible:** não roda no Windows. Rode no próprio servidor ou no WSL, por SSH. Se o Python do servidor for antigo demais para o seu Ansible, indique outro no inventário com `ansible_python_interpreter`.

## Produção: primeira vez

**1. Preparar o servidor** (Ubuntu novo, como root, de outra máquina):

```bash
ssh favespace 'sh -s' < deploy/server/bootstrap.sh
```

Instala Docker, Git, Python, Ansible e rclone, liga o firewall (22, 80 e 443), cria 2 GB de swap e o usuário `favespace` com as mesmas chaves do root. No fim, mostra uma chave pública: cole-a no GitHub em **Settings > Deploy keys**, sem permissão de escrita. Teste `ssh favespace@ENDERECO` numa janela nova; só então feche a senha e o root:

```bash
ssh favespace 'sh -s -- --lock' < deploy/server/bootstrap.sh
```

Depois disso, o `Host favespace` do seu `~/.ssh/config` passa a usar `User favespace`.

**2. DNS:** registros A de `favespace.com.br` e `www` com o IP do servidor. O certificado só sai depois que eles valerem (`dig +short favespace.com.br`).

**3. E-mail (Brevo):** crie a conta, adicione o domínio em **Senders, Domains & Dedicated IPs > Domains** e crie no Registro.br os registros que o Brevo mostrar (código do Brevo, DKIM e DMARC). Em **SMTP & API**, gere uma chave SMTP.

**4. Cópia do backup fora do servidor:** crie um bucket privado no Backblaze B2 ou no Cloudflare R2 e uma chave só para ele. No servidor, como `favespace`, rode `rclone config` e crie dois remotos: um do bucket (tipo `b2` ou `s3`/Cloudflare) e, por cima dele, um do tipo `crypt` chamado **`favespace-offsite`**, com senha gerada. **Guarde as senhas do crypt fora do servidor**: sem elas, a cópia não abre. Opcional: crie dois checks no Healthchecks.io (diário e semanal) para receber e-mail quando o backup ou o teste não rodarem.

**5. Instalar:**

```bash
git clone git@github.com:VictorHSSouza/FaveSpace.git ~/FaveSpace
cd ~/FaveSpace/deploy/ansible
cat > inventory.ini <<'INI'
[favespace]
servidor ansible_connection=local favespace_env=production favespace_domain=favespace.com.br favespace_repo=git@github.com:VictorHSSouza/FaveSpace.git
INI
ansible-playbook deploy.yml
```

A primeira rodada cria `apps/api/.env.production` e para pedindo o SMTP: preencha `FAVESPACE_MAIL_USERNAME`, `FAVESPACE_MAIL_PASSWORD` e, se quiser, `FAVESPACE_CONTACT_EMAIL`, e rode de novo. **Guarde uma cópia desse arquivo fora do servidor.** Os endereços do Healthchecks.io vão no inventário: `favespace_backup_ping_url=https://hc-ping.com/...` e `favespace_restore_ping_url=...`.

**Começar com dados de outro banco:** na primeira instalação, passe um dump e os arquivos enviados, e eles entram no lugar do `DatabaseSeeder`:

```bash
ansible-playbook deploy.yml -e favespace_seed_dump=$HOME/inicial/banco.dump -e favespace_seed_files=$HOME/inicial/arquivos.tar.gz
```

O dump sai de uma **cópia** do banco de origem, numa base com nome terminado em `_copia`, depois de `php artisan accounts:keep-only EMAIL --database=NOME_copia`. O comando apaga as outras contas, as sessões, as filas e a senha da conta que fica (no site novo, ela usa "esqueci a senha"), e lista os arquivos da conta para o `tar` (`tar -czf arquivos.tar.gz -C storage app/private/avatars/...`: o disco `local` fica em `storage/app/private`). Gere o dump com `pg_dump -Fc` de um PostgreSQL 17, a versão do banco do servidor.

**6. Conferir:** abra `https://favespace.com.br`, peça "esqueci a senha" e entre. Para testar o backup na hora:

```bash
systemctl --user start favespace-backup.service && journalctl --user -u favespace-backup -n 20
systemctl --user start favespace-restore-test.service && journalctl --user -u favespace-restore-test -n 20
```

**Desafios oficiais:** com banco inicial, o deploy não cria os 12 desafios oficiais (o `DatabaseSeeder` só roda numa instalação vazia, porque recriaria os que um admin apagou). Para criá-los uma vez:

```bash
ansible-playbook deploy.yml -e '{"favespace_extra_seeders": ["ChallengeSeeder"]}'
```

Rodar de novo não duplica, mas recria um desafio oficial que tenha sido apagado.

**Conta oficial e equipe:** a conta admin do site é a `favespace`, separada da sua. O deploy já cria os papéis; a conta, crie uma vez, com um e-mail que você leia (ele recebe o link para definir a senha, válido por 60 minutos):

```bash
cd ~/FaveSpace
docker compose --env-file apps/api/.env.production -f apps/api/compose.yaml run --rm artisan php artisan users:create-admin EMAIL
```

Moderadores, o admin nomeia em **Administração → Equipe**. Admin e editor só pelo servidor: `... run --rm artisan php artisan users:role NOME admin` (ou `--remove` para tirar; o site nunca fica sem admin).

**7. Aviso de queda:** num monitor externo gratuito (UptimeRobot ou parecido), crie um teste HTTPS de `https://favespace.com.br/healthz` a cada minuto, com aviso por e-mail.

## Usar

No servidor, dentro do checkout:

```bash
cd deploy/ansible
cp inventory.example.ini inventory.ini   # só na primeira vez
git pull --ff-only                       # pega a versão mais nova do próprio playbook
ansible-playbook deploy.yml
```

Na produção, o `inventory.ini` é o do passo 5 acima.

> **Já tem o FaveSpace instalado?** O padrão é a pasta `~/FaveSpace`. Se a API roda em outra pasta, informe-a: `-e favespace_dir=/caminho/da/api`. É a pasta que tem o `apps/api/.env.staging` em uso. O playbook passa essa pasta para a branch `main` e serve a API e a web a partir dela.

As opções estão em [group_vars/favespace.yml](group_vars/favespace.yml). Para mudar uma só neste servidor, ponha-a no `inventory.ini`:

```ini
servidor ansible_connection=local favespace_dir=/srv/FaveSpace favespace_web_port=8081
```

## O que ele faz

1. **Prepara, com o site no ar:** atualiza o código e constrói as imagens. Se houver alterações locais no servidor, para sem descartá-las.
2. **Para o site e faz o backup:** banco, arquivos enviados e o `.env`, em `~/favespace-backups/<data>`. Se o backup falhar, religa a versão que estava no ar.
3. **Atualiza:** roda as migrations e o seeder de permissões, que redefine os papéis para o padrão do código.
4. **Sobe e confere:** espera os serviços ficarem saudáveis e testa a web e a API. Na produção, sobe o Caddy, recarrega o `Caddyfile` (conferido antes de parar o site) e confere o HTTPS (sem derrubar nada se o certificado ainda não saiu).
5. **Na produção, backup diário:** instala `~/bin/favespace-backup` e dois timers do systemd do usuário: backup às 4h (7 diários e 4 semanais em `~/favespace-backups`, e 35 dias no `favespace-offsite`) e teste de restauração aos domingos às 5h, num banco descartável. Sem o remoto do rclone, o backup termina com erro.

Na primeira instalação não há backup: ele cria o `.env.staging` com chaves novas. **Guarde uma cópia desse arquivo.** Depois disso, o playbook nunca troca um valor dele; só acrescenta as chaves das notificações (`FAVESPACE_VAPID_*`), se faltarem. O e-mail de contato das páginas de Termos e Privacidade não é criado: para mostrá-lo, acrescente `FAVESPACE_CONTACT_EMAIL=` com o endereço nesse arquivo e rode o deploy de novo.

Os backups do deploy não são apagados sozinhos. Copie-os também para fora do servidor.

## Se falhar

A mensagem final diz em que etapa parou e onde está o backup. Corrija a causa e rode de novo. Para investigar:

```bash
docker compose --env-file apps/api/.env.staging -f apps/api/compose.yaml ps
docker compose --env-file apps/api/.env.staging -f apps/api/compose.yaml logs --tail=100 php api worker reverb
```

### Voltar o banco ao backup

Apaga tudo o que foi gravado depois do backup. Na raiz do checkout:

```bash
COMPOSE="docker compose --env-file apps/api/.env.staging -f apps/api/compose.yaml"
BACKUP=~/favespace-backups/DATA_DO_BACKUP

docker compose -f apps/web/compose.yaml stop web
$COMPOSE stop php api worker scheduler reverb
$COMPOSE exec -T db sh -c 'dropdb -U "$POSTGRES_USER" --force "$POSTGRES_DB" && createdb -U "$POSTGRES_USER" -O "$FAVESPACE_DB_USER" "$POSTGRES_DB"'
$COMPOSE exec -T db sh -c 'pg_restore -U "$POSTGRES_USER" -d "$POSTGRES_DB" --exit-on-error' < $BACKUP/banco.dump
```

Isso não volta o código. Antes de religar, deixe o checkout na versão compatível com o backup e reconstrua as imagens, ou rode o playbook para atualizar de novo.

## Limites

- Na homologação, a web fica em `127.0.0.1:8080`, acessada por túnel SSH, e os e-mails vão para o Mailpit.
- Se o HTTPS não responder: `docker compose --env-file apps/api/.env.production -f deploy/caddy/compose.yaml logs caddy`. O Let's Encrypt limita as tentativas por hora: confira o DNS antes de repetir.
- O site fica fora do ar do backup até o fim da atualização. Na produção, o Caddy mostra nesse meio-tempo a página de [deploy/caddy/manutencao](../caddy/manutencao/index.html), com status 503; a API responde JSON com `"code": "maintenance"`. A mesma página aparece se a web cair. Ela só vale a partir do deploy seguinte ao que a instalou.
- O Redis só guarda cache e fica fora do backup; reiniciá-lo não perde dados do usuário.
