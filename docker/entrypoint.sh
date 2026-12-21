#!/bin/sh
# Startet die Tesira-Brücke (mit automatischem Neustart) und Apache.
set -e

DATA_DIR="${DATA_DIR:-/var/www/data}"
mkdir -p "$DATA_DIR" "$DATA_DIR/themes"
# Ordner aus dem Volume für den Webserver beschreibbar machen
chown -R www-data:www-data "$DATA_DIR" 2>/dev/null || true
chmod -R u+rwX,g+rwX "$DATA_DIR" 2>/dev/null || true

(
  while true; do
    php /var/www/bridge/server.php
    echo "[entrypoint] Brücke beendet, Neustart in 2 s" >&2
    sleep 2
  done
) &

exec apache2-foreground
