#!/bin/bash
set -euo pipefail

CACHE="/opt/node_modules_cache"
DEST="/var/www/frontend/node_modules"

mkdir -p /var/www/html/data /var/www/frontend
chmod 777 /var/www/html/data || true

if [ -d "${CACHE}/node_modules" ]; then
  CACHE="${CACHE}/node_modules"
fi

if [ -d "$CACHE" ] && [ ! -x "${DEST}/.bin/vite" ]; then
  echo "Восстанавливаю node_modules из образа (офлайн)..."
  rm -rf "$DEST"
  cp -a "$CACHE" "$DEST"
fi

exec "$@"
