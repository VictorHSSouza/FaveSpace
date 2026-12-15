<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Minishlink\WebPush\VAPID;

class CreatePushKeys extends Command
{
    protected $signature = 'push:keys {--prefix= : Prefixo dos nomes das variáveis, como FAVESPACE_}';

    protected $description = 'Cria o par de chaves das notificações no aparelho, para pôr no arquivo de ambiente';

    public function handle(): int
    {
        try {
            $keys = VAPID::createVapidKeys();
        } catch (\Throwable) {
            $this->error('O OpenSSL não criou a chave. No Windows, aponte OPENSSL_CONF para extras/ssl/openssl.cnf da pasta do PHP.');

            return self::FAILURE;
        }
        $this->line($this->option('prefix').'VAPID_PUBLIC_KEY='.$keys['publicKey']);
        $this->line($this->option('prefix').'VAPID_PRIVATE_KEY='.$keys['privateKey']);

        return self::SUCCESS;
    }
}
