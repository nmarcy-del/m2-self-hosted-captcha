#!/usr/bin/env bash
set -euo pipefail
umask 077
ROOT=$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/../.." && pwd -P)
WORK=$(mktemp -d "${TMPDIR:-/tmp}/del001-altcha-sdk.XXXXXXXX")
printf 'Isolated Composer project: %s\n' "$WORK"
cat > "$WORK/composer.json" <<'JSON'
{"name":"del001/altcha-sdk-fixture","require":{"altcha-org/altcha":"2.4.0"},"config":{"allow-plugins":false,"preferred-install":"dist"}}
JSON
# Use host Composer if present; otherwise use an already installed lab image.
# Neither branch mounts an existing Magento installation or uses its credentials.
if command -v composer >/dev/null 2>&1; then
    export COMPOSER_HOME="$WORK/composer-home"
    export COMPOSER_CACHE_DIR="$WORK/composer-cache"
    unset COMPOSER_AUTH COMPOSER COMPOSER_ROOT_VERSION || true
    composer --no-interaction --no-plugins --no-scripts --working-dir="$WORK" update --no-dev --prefer-dist
    composer --no-interaction --no-plugins --no-scripts --working-dir="$WORK" audit --locked --no-dev
    php "$ROOT/Test/Standalone/sdk-contract.php" "$WORK/vendor/autoload.php"
elif command -v docker >/dev/null 2>&1 && docker image inspect markoshust/magento-php:8.4-fpm-3 >/dev/null 2>&1; then
    docker run --rm --pull=never --user "$(id -u):$(id -g)" \
        --mount "type=bind,src=$WORK,dst=/work" \
        --workdir /work -e COMPOSER_HOME=/work/composer-home -e COMPOSER_CACHE_DIR=/work/composer-cache \
        --entrypoint composer markoshust/magento-php:8.4-fpm-3 \
        --no-interaction --no-plugins --no-scripts update --no-dev --prefer-dist
    docker run --rm --pull=never --user "$(id -u):$(id -g)" \
        --mount "type=bind,src=$WORK,dst=/work" \
        --workdir /work -e COMPOSER_HOME=/work/composer-home -e COMPOSER_CACHE_DIR=/work/composer-cache \
        --entrypoint composer markoshust/magento-php:8.4-fpm-3 \
        --no-interaction --no-plugins --no-scripts audit --locked --no-dev
    docker run --rm --pull=never --network none --user "$(id -u):$(id -g)" \
        --mount "type=bind,src=$WORK,dst=/work,readonly" \
        --mount "type=bind,src=$ROOT,dst=/module,readonly" \
        --entrypoint php markoshust/magento-php:8.4-fpm-3 \
        /module/Test/Standalone/sdk-contract.php /work/vendor/autoload.php
else
    echo 'Host Composer or the existing Magento 8.4 lab image is required.' >&2
    exit 2
fi
printf 'SDK fixture retained for evidence: %s\n' "$WORK"
