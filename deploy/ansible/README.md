# Playbook do FaveSpace

`deploy.yml` instala o FaveSpace num servidor Linux ou atualiza o que já está lá. Usa os Composes de `apps/api` e `apps/web` e o código da `main`.

## Antes de começar

**No servidor:** Docker com Compose, Git e Python 3. O usuário precisa poder usar o Docker sem `sudo`. O playbook não instala esses programas.

**Rede:** para as notificações no aparelho, o servidor precisa alcançar, pela porta 443, `fcm.googleapis.com`, `*.push.services.mozilla.com`, `*.push.apple.com` e `*.notify.windows.com`. Sem isso, o resto do site funciona normalmente.

**Acesso ao repositório:** ele é privado, então o servidor precisa conseguir rodar `git fetch` sem pedir senha (chave SSH de leitura ou credencial salva).

**Ansible:** não roda no Windows. Rode no próprio servidor ou no WSL, por SSH. Se o Python do servidor for antigo demais para o seu Ansible, indique outro no inventário com `ansible_python_interpreter`.

## Usar

No servidor, dentro do checkout:

```bash
cd deploy/ansible
cp inventory.example.ini inventory.ini   # só na primeira vez
git pull --ff-only                       # pega a versão mais nova do próprio playbook
ansible-playbook deploy.yml
```

> **Já tem o FaveSpace instalado?** O padrão é a pasta `~/FaveSpace`. Se a API roda em outra pasta, informe-a: `-e favespace_dir=/caminho/da/api`. É a pasta que tem o `apps/api/.env.staging` em uso. O playbook passa essa pasta para a branch `main` e serve a API e a web a partir dela.

As opções estão em [group_vars/favespace.yml](group_vars/favespace.yml). Para mudar uma só neste servidor, ponha-a no `inventory.ini`:

```ini
servidor ansible_connection=local favespace_dir=/srv/FaveSpace favespace_web_port=8081
```

## O que ele faz

1. **Prepara, com o site no ar:** atualiza o código e constrói as imagens. Se houver alterações locais no servidor, para sem descartá-las.
2. **Para o site e faz o backup:** banco, arquivos enviados e `.env.staging`, em `~/favespace-backups/<data>`. Se o backup falhar, religa a versão que estava no ar.
3. **Atualiza:** roda as migrations e o seeder de permissões, que redefine os papéis para o padrão do código.
4. **Sobe e confere:** espera os serviços ficarem saudáveis e testa a web e a API.

Na primeira instalação não há backup: ele cria o `.env.staging` com chaves novas. **Guarde uma cópia desse arquivo.** Depois disso, o playbook nunca troca um valor dele; só acrescenta as chaves das notificações (`FAVESPACE_VAPID_*`), se faltarem. O e-mail de contato das páginas de Termos e Privacidade não é criado: para mostrá-lo, acrescente `FAVESPACE_CONTACT_EMAIL=` com o endereço nesse arquivo e rode o deploy de novo.

Os backups não são apagados sozinhos. Copie-os também para fora do servidor.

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

- O ambiente é o de homologação: a web fica em `127.0.0.1:8080`, acessada por túnel SSH, e os e-mails vão para o Mailpit. HTTPS e e-mail de verdade pedem mudanças nos Composes.
- O site fica fora do ar do backup até o fim da atualização.
- O Redis só guarda cache e fica fora do backup; reiniciá-lo não perde dados do usuário.
