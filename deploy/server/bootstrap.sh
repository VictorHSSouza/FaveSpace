#!/bin/sh
# Prepara um Ubuntu novo para o FaveSpace. Roda como root, de outra máquina, em duas vezes:
#
#   ssh favespace 'sh -s' < deploy/server/bootstrap.sh            # instala e cria o usuário
#   ssh favespace 'sh -s -- --lock' < deploy/server/bootstrap.sh  # depois de testar o usuário novo
#
# A primeira vez pode ser repetida. A segunda desliga a senha e a entrada como root: antes dela,
# confira que `ssh favespace@ENDERECO` entra com a sua chave, com a sessão root ainda aberta.
set -eu

user=favespace
home=/home/$user

if [ "$(id -u)" != 0 ]; then
    echo 'Rode como root.' >&2
    exit 1
fi

if [ "${1:-}" = --lock ]; then
    if [ ! -s "$home/.ssh/authorized_keys" ]; then
        echo "O usuário $user ainda não tem chave: rode sem --lock primeiro." >&2
        exit 1
    fi
    cat > /etc/ssh/sshd_config.d/10-favespace.conf <<'EOF'
PasswordAuthentication no
KbdInteractiveAuthentication no
PermitRootLogin no
EOF
    sshd -t
    systemctl reload ssh
    echo "Pronto: só entra o $user, só com chave."
    exit 0
fi

export DEBIAN_FRONTEND=noninteractive
apt-get update -q
apt-get upgrade -yq
apt-get install -yq ca-certificates curl git python3 ansible-core rclone ufw unattended-upgrades

# Docker pelo repositório oficial: o do Ubuntu não traz o Compose novo.
if ! command -v docker >/dev/null; then
    . /etc/os-release
    install -m 0755 -d /etc/apt/keyrings
    curl -fsSL https://download.docker.com/linux/ubuntu/gpg -o /etc/apt/keyrings/docker.asc
    chmod a+r /etc/apt/keyrings/docker.asc
    echo "deb [arch=$(dpkg --print-architecture) signed-by=/etc/apt/keyrings/docker.asc] https://download.docker.com/linux/ubuntu $VERSION_CODENAME stable" \
        > /etc/apt/sources.list.d/docker.list
    apt-get update -q
    apt-get install -yq docker-ce docker-ce-cli containerd.io docker-buildx-plugin docker-compose-plugin
fi

# Atualizações de segurança sozinhas; o horário dos timers do backup segue o de Brasília.
dpkg-reconfigure -f noninteractive unattended-upgrades
timedatectl set-timezone America/Sao_Paulo

# Memória de folga para o build das imagens, que passa dos 4 GB em pico.
if [ -z "$(swapon --show --noheadings)" ]; then
    fallocate -l 2G /swapfile
    chmod 600 /swapfile
    mkswap /swapfile
    swapon /swapfile
    echo '/swapfile none swap sw 0 0' >> /etc/fstab
fi

# Usuário do deploy: entra com as mesmas chaves do root e usa o Docker sem sudo.
if ! id "$user" >/dev/null 2>&1; then
    adduser --disabled-password --gecos '' "$user"
fi
usermod -aG docker "$user"
install -d -m 700 -o "$user" -g "$user" "$home/.ssh"
if [ -s /root/.ssh/authorized_keys ]; then
    install -m 600 -o "$user" -g "$user" /root/.ssh/authorized_keys "$home/.ssh/authorized_keys"
fi
# Os timers do backup (systemd do próprio usuário) rodam mesmo sem ninguém conectado.
loginctl enable-linger "$user"

# Chave só de leitura para baixar o repositório por SSH. A pública vai em
# GitHub > Settings > Deploy keys, sem permissão de escrita.
if [ ! -f "$home/.ssh/github" ]; then
    su - "$user" -c "ssh-keygen -q -t ed25519 -N '' -C favespace-deploy -f ~/.ssh/github"
    su - "$user" -c "ssh-keyscan -t ed25519 github.com >> ~/.ssh/known_hosts 2>/dev/null"
    su - "$user" -c "printf 'Host github.com\n  IdentityFile ~/.ssh/github\n  IdentitiesOnly yes\n' >> ~/.ssh/config && chmod 600 ~/.ssh/config"
fi

# Firewall: SSH e o site. O Docker publica só o Caddy (80 e 443); o resto fica em 127.0.0.1.
ufw allow OpenSSH
ufw allow 80/tcp
ufw allow 443/tcp
ufw allow 443/udp
ufw --force enable

echo
echo "Chave de leitura do GitHub (cole em Deploy keys):"
cat "$home/.ssh/github.pub"
echo
echo "Agora teste, de outra janela: ssh $user@ENDERECO. Funcionou? Rode de novo com --lock."
