#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."

FILE="${1:-}"
if [ -z "${FILE}" ]; then
  if [ -f mivlgu-webdev.tar.gz ]; then
    FILE="mivlgu-webdev.tar.gz"
  elif [ -f mivlgu-webdev.tar ]; then
    FILE="mivlgu-webdev.tar"
  else
    echo "Не найден mivlgu-webdev.tar. Укажите путь: ./scripts/load-image.sh /path/to/file.tar" >&2
    exit 1
  fi
fi

if [ ! -f "${FILE}" ]; then
  echo "Файл не найден: ${FILE}" >&2
  exit 1
fi

echo "Загружаю образ из ${FILE} (интернет не нужен)..."
docker load -i "${FILE}"
echo
echo "Запуск:"
echo "  docker compose up"
