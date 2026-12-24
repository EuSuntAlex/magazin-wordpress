#!/bin/bash
# Opreste serverul si baza de date pornite de porneste.sh.
source "$(dirname "$0")/_comun.sh"; gaseste_mariadb
if [ -f "$LOCAL/web.pid" ]; then P=$(cat "$LOCAL/web.pid"); pkill -P "$P" 2>/dev/null; kill "$P" 2>/dev/null; rm -f "$LOCAL/web.pid"; fi
"$MA" --no-defaults --socket="$SOCK" -uroot shutdown 2>/dev/null
spune "Oprit"
