<?php

return [
    'frontend_url' => env('FRONTEND_URL', 'http://localhost:3000'),

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */
    'anime' => [
        'provider' => env('ANIME_PROVIDER', 'jikan'),
        'limit' => max(1, min(25, (int) env('ANIME_IMPORT_LIMIT', 10))),
        'bulk_import_enabled' => (bool) env('ANIME_BULK_IMPORT_ENABLED', false),
        // CDNs de imagens do catálogo que o proxy pode buscar (sem CORS para gerar imagens no canvas).
        'image_hosts' => array_values(array_filter(array_map('trim', explode(',', (string) env('ANIME_IMAGE_HOSTS', 's4.anilist.co,img.anili.st,cdn.myanimelist.net,image.tmdb.org'))))),
    ],

    'jikan' => [
        'base_url' => env('JIKAN_BASE_URL', 'https://api.jikan.moe/v4'),
    ],

    'myanimelist' => [
        'base_url' => env(
            'MAL_BASE_URL',
            'https://api.myanimelist.net/v2'
        ),

        'client_id' => env('MAL_CLIENT_ID'),
        'requests_per_minute' => (int) env('MAL_REQUESTS_PER_MINUTE', 30),
    ],

    // TMDB: token de leitura (v4) no .env, nunca no repositório. Os termos limitam o cache a 6 meses.
    'tmdb' => [
        'base_url' => env('TMDB_BASE_URL', 'https://api.themoviedb.org/3'),
        'image_base_url' => env('TMDB_IMAGE_BASE_URL', 'https://image.tmdb.org/t/p'),
        'token' => env('TMDB_TOKEN'),
        'requests_per_minute' => (int) env('TMDB_REQUESTS_PER_MINUTE', 120),
        'refresh_after_days' => (int) env('TMDB_REFRESH_AFTER_DAYS', 150),
    ],

    'wikidata' => [
        'sparql_url' => env('WIKIDATA_SPARQL_URL', 'https://query.wikidata.org/sparql'),
        'user_agent' => env('WIKIDATA_USER_AGENT', 'FaveSpaceCatalog/1.0 (catalog id matching)'),
        'requests_per_minute' => (int) env('WIKIDATA_REQUESTS_PER_MINUTE', 30),
    ],

    'anilist' => [
        'base_url' => env('ANILIST_BASE_URL', 'https://graphql.anilist.co'),
        'requests_per_minute' => (int) env('ANILIST_REQUESTS_PER_MINUTE', 30),
        'public_use_approved' => (bool) env('ANILIST_PUBLIC_USE_APPROVED', false),
    ],

    'character' => [
        // Pages fetched per artisan character:import run (AniList max 25 chars/page).
        'pages_per_run' => (int) env('CHARACTER_IMPORT_PAGES', 1),
    ],

    // Entrar com o Google. Sem as duas chaves, o botão não aparece no site.
    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_REDIRECT_URI') ?: rtrim((string) env('FRONTEND_URL', 'http://localhost:3000'), '/').'/api/v1/auth/google/callback',
        // O Socialite não passa pelo Http::globalOptions: sem isto, no Windows o PHP não confere
        // o certificado do Google. O limite de tempo evita prender a página se ele demorar.
        'guzzle' => [
            'verify' => is_file(base_path('cacert.pem')) ? base_path('cacert.pem') : true,
            'connect_timeout' => 5,
            'timeout' => 10,
        ],
    ],

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
