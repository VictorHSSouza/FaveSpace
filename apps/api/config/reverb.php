<?php

$frontends = array_filter(explode(',', (string) env('CORS_ALLOWED_ORIGINS', env('FRONTEND_URL', 'http://localhost:3000'))));

return [

    'default' => 'reverb',

    'servers' => [

        'reverb' => [
            'host' => env('REVERB_SERVER_HOST') ?: '127.0.0.1',
            'port' => (int) (env('REVERB_SERVER_PORT') ?: 8078),
            'path' => '',
            'hostname' => env('REVERB_HOST') ?: '127.0.0.1',
            'options' => ['tls' => []],
            'max_request_size' => 10_000,
            'scaling' => ['enabled' => false],
            'pulse_ingest_interval' => 15,
            'telescope_ingest_interval' => 15,
        ],

    ],

    'apps' => [

        'provider' => 'config',

        'apps' => [
            [
                // Os mesmos valores de config/broadcasting.php. A chave é pública; o segredo, não.
                'key' => env('REVERB_APP_KEY') ?: 'favespace',
                'secret' => env('REVERB_APP_SECRET') ?: hash_hmac('sha256', 'reverb', (string) env('APP_KEY')),
                'app_id' => env('REVERB_APP_ID') ?: 'favespace',
                'options' => [
                    'host' => env('REVERB_HOST') ?: '127.0.0.1',
                    'port' => (int) (env('REVERB_PORT') ?: 8078),
                    'scheme' => env('REVERB_SCHEME') ?: 'http',
                    'useTLS' => env('REVERB_SCHEME') === 'https',
                ],
                // Só páginas do próprio site abrem conexão.
                'allowed_origins' => array_values(array_filter(array_map(fn (string $url) => parse_url(trim($url), PHP_URL_HOST), $frontends))),
                'ping_interval' => 60,
                'activity_timeout' => 30,
                // Sem a extensão uv, o PHP acompanha até 1024 conexões; quem passa daqui usa a consulta periódica.
                'max_connections' => (int) (env('REVERB_APP_MAX_CONNECTIONS') ?: 900),
                'max_message_size' => 10_000,
                'max_channels_per_connection' => 10,
                // O navegador só escuta: quem publica é a API.
                'accept_client_events_from' => 'none',
                'rate_limiting' => ['enabled' => true, 'max_attempts' => 60, 'decay_seconds' => 60, 'terminate_on_limit' => true],
            ],
        ],

    ],

];
