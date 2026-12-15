#!/usr/bin/env bash
# Runs tests/checks.php inside a Docker Compose TastyIgniter app container.
# Usage: DEV=~/path/to/compose/project EXT=/var/www/html/extensions/datacleanup/retention tests/run-checks-docker.sh
set -euo pipefail
DEV="${DEV:-$PWD}"
EXT="${EXT:-/var/www/html/extensions/datacleanup/retention}"
cd "$DEV"
docker compose exec -T --user www-data -e XDG_CONFIG_HOME=/tmp -e HOME=/tmp app \
  php artisan datacleanup:run --install >/dev/null
docker compose exec -T --user www-data -e XDG_CONFIG_HOME=/tmp -e HOME=/tmp app \
  php artisan tinker --execute="require '$EXT/tests/checks.php';"
