#!/bin/sh
# Startet die Tesira-Brücke (mit automatischem Neustart) und Apache.
set -e

DATA_DIR="${DATA_DIR:-/var/www/data}"
mkdir -p "$DATA_DIR" "$DATA_DIR/themes"
# Ordner aus dem Volume für den Webserver beschreibbar machen
chown -R www-data:www-data "$DATA_DIR" 2>/dev/null || true
chmod -R u+rwX,g+rwX "$DATA_DIR" 2>/dev/null || true

# Die Brücke braucht keine Root-Rechte. Stürzt sie immer wieder ab, wächst die Pause bis 60 s,
# damit das Protokoll nicht vollläuft.
(
  set +e
  pause=2
  while true; do
    started=$(date +%s)
    setpriv --reuid=www-data --regid=www-data --init-groups php /var/www/bridge/server.php
    [ $(($(date +%s) - started)) -gt 60 ] && pause=2
    echo "[entrypoint] Brücke beendet, Neustart in $pause s" >&2
    sleep "$pause"
    pause=$((pause * 2)); [ "$pause" -gt 60 ] && pause=60
  done
) &

exec apache2-foreground
