<?php

return [
    'read' => (int) env('API_READ_PER_MINUTE', 120),
    // Capas repassadas para desenhar a tier list em imagem: uma por item, todas de uma vez.
    'media' => (int) env('API_MEDIA_PER_MINUTE', 600),
    'search' => (int) env('API_SEARCH_PER_MINUTE', 30),
    'social' => (int) env('API_WRITE_PER_MINUTE', 30),
    'profile' => (int) env('API_PROFILE_PER_MINUTE', 10),
    'moderation' => (int) env('API_MODERATION_PER_MINUTE', 20),
    'import' => (int) env('API_IMPORT_PER_MINUTE', 5),
];
