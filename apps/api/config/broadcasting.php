<?php

return [

    // `reverb` liga o tempo real das mensagens; com outro valor, o site usa só a consulta periódica.
    'default' => env('BROADCAST_CONNECTION', 'null'),

    'connections' => [

        'reverb' => [
            'driver' => 'reverb',
            'key' => env('REVERB_APP_KEY') ?: 'favespace',
            // Sem segredo próprio, deriva da APP_KEY: instalações antigas não precisam de variável nova.
            'secret' => env('REVERB_APP_SECRET') ?: hash_hmac('sha256', 'reverb', (string) env('APP_KEY')),
            'app_id' => env('REVERB_APP_ID') ?: 'favespace',
            // Endereço do Reverb visto pela API, não pelo navegador.
            'options' => [
                'host' => env('REVERB_HOST') ?: '127.0.0.1',
                'port' => (int) (env('REVERB_PORT') ?: 8078),
                'scheme' => env('REVERB_SCHEME') ?: 'http',
                'useTLS' => env('REVERB_SCHEME') === 'https',
            ],
            // Com o Reverb fora do ar, desiste logo: a mensagem já foi gravada.
            'client_options' => ['connect_timeout' => 1, 'timeout' => 2],
        ],

        'log' => ['driver' => 'log'],

        'null' => ['driver' => 'null'],

    ],

];
