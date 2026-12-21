#!/bin/sh
set -eu
: "${APP_KEY:?Set a persistent Laravel application key}"
: "${DB_HOST:?Missing TiDB hostname}"
: "${DB_DATABASE:?Missing TiDB database name}"
: "${DB_USERNAME:?Missing TiDB username}"
: "${DB_PASSWORD:?Missing TiDB password}"
: "${MYSQL_ATTR_SSL_CA:?Missing CA bundle path}"
if [ "${DB_CONNECTION:-}" != mysql ] || [ ! -s "$MYSQL_ATTR_SSL_CA" ]; then
    echo "Expected MySQL with a readable CA bundle" >&2
    exit 1
fi
export APP_URL="${APP_URL:-${RENDER_EXTERNAL_URL:?Missing public URL}}"
php artisan migrate --force --no-interaction
exec apache2-foreground
