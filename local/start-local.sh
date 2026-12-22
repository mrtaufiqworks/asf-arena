#!/usr/bin/env bash
# ASF ARENA - local test on macOS/Linux (synthetic data only). Usage: ./local/start-local.sh [--reset]
set -e
cd "$(dirname "$0")/.."
PORT=${PORT:-8080}
command -v php >/dev/null || { echo "PHP not found. Install PHP 8.1+ (see local/BACA-SAYA.md)"; exit 1; }
php scripts/local-setup.php --port="$PORT" "$@"
export ASF_ENV_FILE="$PWD/local-data/.env"
echo "Server running at http://127.0.0.1:$PORT (Ctrl+C to stop)"
( sleep 1; (command -v xdg-open >/dev/null && xdg-open "http://127.0.0.1:$PORT/") || (command -v open >/dev/null && open "http://127.0.0.1:$PORT/") || true ) &
php -S 127.0.0.1:"$PORT" -t public public/index.php
