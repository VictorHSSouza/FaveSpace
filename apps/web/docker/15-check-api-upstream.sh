#!/bin/sh
set -eu

if ! printf '%s\n' "${API_UPSTREAM:-}" | grep -Eq '^https?://([A-Za-z0-9._-]+|\[[0-9A-Fa-f:]+\])(:[0-9]{1,5})?$'; then
    echo >&2 'API_UPSTREAM must be an HTTP(S) origin, for example http://api:8080, without a path or trailing slash.'
    exit 1
fi
