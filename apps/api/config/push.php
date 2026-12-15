<?php

$frontend = (string) env('FRONTEND_URL', 'http://localhost:3000');

return [

    // Par de chaves VAPID deste ambiente, criado por `php artisan push:keys`. Sem ele, as
    // notificações no aparelho ficam desligadas. Trocá-lo obriga todos a ativar de novo.
    'public_key' => env('VAPID_PUBLIC_KEY') ?: null,
    'private_key' => env('VAPID_PRIVATE_KEY') ?: null,

    // Contato para os serviços de notificação: um `mailto:` ou um endereço HTTPS.
    'subject' => env('VAPID_SUBJECT') ?: (str_starts_with($frontend, 'https://') ? $frontend : 'mailto:admin@example.com'),

    // O endereço do aparelho vem do navegador e o servidor faz um pedido para ele: só os
    // serviços conhecidos, senão daria para alcançar a rede interna. Com ponto no começo,
    // vale qualquer subdomínio.
    'hosts' => [
        'fcm.googleapis.com',
        'jmt17.google.com',
        '.push.services.mozilla.com',
        '.push.apple.com',
        '.notify.windows.com',
    ],

    'max_devices' => 10,

];
