#!/bin/bash
# Porneste magazinul local: baza de date + serverul PHP.
source "$(dirname "$0")/_comun.sh"
[ -f "$SITE/wp-config.php" ] || eroare "Nu exista niciun magazin instalat. Ruleaza intai: bin/instaleaza.sh client.exemplu.json"
[ ! -f "$SITE/wp-content/mu-plugins/emailuri-locale.php" ] || cp "$BAZA/unelte/emailuri-locale.php" "$SITE/wp-content/mu-plugins/" # si magazinele facute mai demult primesc varianta noua
porneste_db
if [ -f "$LOCAL/web.pid" ] && kill -0 "$(cat "$LOCAL/web.pid")" 2>/dev/null; then spune "Serverul merge deja"; else
  PHP_CLI_SERVER_WORKERS=6 nohup php -d memory_limit=512M -d upload_max_filesize=64M -d post_max_size=64M -d opcache.enable_cli=1 \
    -S "127.0.0.1:$PORT" -t "$SITE" "$BAZA/bin/router.php" >"$LOCAL/web.log" 2>&1 &
  echo $! > "$LOCAL/web.pid"; sleep 1
fi
spune "Magazin:  http://localhost:$PORT"
spune "Admin:    http://localhost:$PORT/wp-admin  (datele de acces: $LOCAL/acces-admin.txt)"
