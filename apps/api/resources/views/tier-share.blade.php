<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }}</title>
    <meta name="description" content="{{ $description }}">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="FaveSpace">
    <meta property="og:title" content="{{ $title }}">
    <meta property="og:description" content="{{ $description }}">
    <meta property="og:url" content="{{ $url }}">
    <meta property="og:image" content="{{ $image }}">
    <meta property="og:image:type" content="image/png">
    <meta property="og:image:alt" content="{{ $title }}">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="{{ $title }}">
    <meta name="twitter:description" content="{{ $description }}">
    <meta name="twitter:image" content="{{ $image }}">
    <link rel="canonical" href="{{ $target }}">
    <meta http-equiv="refresh" content="0; url={{ $target }}">
</head>
<body style="font-family: system-ui, sans-serif; background: #09090b; color: #fafafa; text-align: center; padding: 3rem 1rem;">
    <p>Abrindo a tier list no FaveSpace…</p>
    <p><a href="{{ $target }}" style="color: #bef264;">Continuar</a></p>
</body>
</html>
