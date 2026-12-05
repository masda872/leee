#!/bin/sh
set -eu
db=${1:?Передайте имя пустой базы MySQL}
case "$db" in *[!A-Za-z0-9_]*) exit 2;; esac
shift
cd "$(dirname "$0")/.."
if [ "$(mysql "$@" -N --database="$db" -e 'SHOW TABLES')" ]; then
    echo 'Для установки требуется пустая база.' >&2
    exit 1
fi
for file in schema.sql catalog.sql migrations/*.sql; do
    mysql "$@" --default-character-set=utf8mb4 --database="$db" < "$file"
done
