<?php

return [
    'read' => (int) env('API_READ_PER_MINUTE', 120),
    'search' => (int) env('API_SEARCH_PER_MINUTE', 30),
    'social' => (int) env('API_WRITE_PER_MINUTE', 30),
    'profile' => (int) env('API_PROFILE_PER_MINUTE', 10),
    'moderation' => (int) env('API_MODERATION_PER_MINUTE', 20),
    'import' => (int) env('API_IMPORT_PER_MINUTE', 5),
];
