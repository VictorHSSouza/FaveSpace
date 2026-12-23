<?php

// Por minuto e por conta. Vazio ou zero no ambiente (o compose repassa vazio) usa o padrão daqui.
return [
    'read' => (int) env('API_READ_PER_MINUTE') ?: 300,
    // Capas repassadas para desenhar a tier list em imagem: uma por item, todas de uma vez.
    'media' => (int) env('API_MEDIA_PER_MINUTE') ?: 600,
    'search' => (int) env('API_SEARCH_PER_MINUTE') ?: 60,
    'social' => (int) env('API_WRITE_PER_MINUTE') ?: 60,
    'profile' => (int) env('API_PROFILE_PER_MINUTE') ?: 10,
    // Só as ações; abrir as telas da moderação conta como leitura.
    'moderation' => (int) env('API_MODERATION_PER_MINUTE') ?: 120,
    'import' => (int) env('API_IMPORT_PER_MINUTE') ?: 5,
];
