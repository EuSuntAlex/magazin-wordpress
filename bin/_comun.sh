# Variabile si functii folosite de toate scripturile. Nu se ruleaza direct.
BAZA="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
LOCAL="${MAGAZIN_LOCAL:-$BAZA/.local}"
SITE="${MAGAZIN_SITE:-$BAZA/site}"
PORT="${MAGAZIN_PORT:-8090}"
GATA="${MAGAZIN_GATA:-$BAZA/gata}"
CHEI="${MAGAZIN_CHEI:-$BAZA/chei}"
SOCK="$LOCAL/mysql.sock"
export XDEBUG_MODE=off
export WP_CLI_PHP_ARGS="-d memory_limit=1024M -d error_reporting=8191"
export WP_CLI_CACHE_DIR="$LOCAL/wp-cli-cache"

wp() { php -d memory_limit=1024M -d error_reporting=8191 -d display_errors=stderr \
  "$BAZA/unelte/vendor/wp-cli/wp-cli/php/boot-fs.php" --path="$SITE" "$@"; }

# Numele bazei de date si wp-config.php pentru magazinul local; $1 = prefixul tabelelor.
nume_baza() { DB="magazin"; [ "$SITE" = "$BAZA/site" ] || DB="magazin_$(basename "$SITE" | tr -c 'a-z0-9\n' '_')"; }
sql() { "$MC" --no-defaults --socket="$SOCK" -uroot "$@"; }
fa_config() {
  sql -e "CREATE DATABASE IF NOT EXISTS \`$DB\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
  wp config create --dbname="$DB" --dbuser=root --dbpass= --dbhost="localhost:$SOCK" --dbprefix="${1:-wp_}" --locale=ro_RO --skip-check --quiet || exit 1
  wp config set WP_ENVIRONMENT_TYPE local --quiet; wp config set WP_DEVELOPMENT_MODE theme --quiet # un model nou pus in tema se vede pe loc
  wp config set WP_DEBUG true --raw --quiet; wp config set WP_DEBUG_LOG "$LOCAL/wp-erori.log" --quiet; wp config set WP_DEBUG_DISPLAY false --raw --quiet
  wp config set MAGAZIN_EMAILURI "$LOCAL/emailuri" --quiet; wp config set DISALLOW_FILE_EDIT true --raw --quiet
}
# Sterge magazinul LOCAL; baza ramane salvata in .local/copii.
sterge_local() {
  [ -f "$SITE/.magazin-local" ] || [ "$SITE" = "$BAZA/site" ] || eroare "$SITE nu pare facut de aceste scripturi; nu sterg nimic."
  spune "Sterg magazinul local vechi (copie a bazei in $LOCAL/copii)"
  mkdir -p "$LOCAL/copii"; "$MDUMP" --no-defaults --socket="$SOCK" -uroot "$DB" 2>/dev/null | gzip > "$LOCAL/copii/$DB-$(date +%Y%m%d-%H%M%S).sql.gz"
  sql -e "DROP DATABASE IF EXISTS \`$DB\`"; rm -rf "$SITE/wp-content/uploads" "$SITE/wp-config.php"
}

# Cheia de semnat, amprentele si lista versiunilor: unelte/versiuni.php.
versiuni() { MAGAZIN_CHEI="$CHEI" MAGAZIN_GATA="$GATA" MAGAZIN_SITE="$SITE" php "$BAZA/unelte/versiuni.php" "$@"; }

spune() { printf '\033[1m→ %s\033[0m\n' "$*"; }
eroare() { printf '\033[31mEroare: %s\033[0m\n' "$*" >&2; exit 1; }

# MariaDB din Homebrew daca exista, altfel binarele din XAMPP (cu date separate, nu baza ta XAMPP).
gaseste_mariadb() {
  if [ -x /opt/homebrew/opt/mariadb/bin/mariadbd ]; then
    MB=/opt/homebrew/opt/mariadb; MD=$MB/bin/mariadbd; MI=$MB/bin/mariadb-install-db; MC=$MB/bin/mariadb; MA=$MB/bin/mariadb-admin; MDUMP=$MB/bin/mariadb-dump
  elif [ -x /Applications/XAMPP/xamppfiles/sbin/mysqld ]; then
    MB=/Applications/XAMPP/xamppfiles; MD=$MB/sbin/mysqld; MI=$MB/bin/mariadb-install-db; MC=$MB/bin/mariadb; MA=$MB/bin/mariadb-admin; MDUMP=$MB/bin/mariadb-dump
  else eroare "Nu gasesc MariaDB. Instaleaza-l cu: brew install mariadb"; fi
}

porneste_db() {
  gaseste_mariadb; mkdir -p "$LOCAL"
  if [ ! -d "$LOCAL/mysql/mysql" ]; then
    spune "Creez baza de date locala"
    "$MI" --no-defaults --basedir="$MB" --datadir="$LOCAL/mysql" --auth-root-authentication-method=normal --skip-test-db >"$LOCAL/db-init.log" 2>&1 || { tail -5 "$LOCAL/db-init.log"; eroare "initializarea bazei de date"; }
  fi
  if ! "$MA" --no-defaults --socket="$SOCK" -uroot ping >/dev/null 2>&1; then
    # skip-networking: baza se vede doar prin socket, de pe acest Mac.
    nohup "$MD" --no-defaults --basedir="$MB" --datadir="$LOCAL/mysql" --socket="$SOCK" --pid-file="$LOCAL/mysql.pid" \
      --skip-networking --character-set-server=utf8mb4 --collation-server=utf8mb4_unicode_ci --lower-case-table-names=2 \
      >"$LOCAL/db.log" 2>&1 &
    for _ in $(seq 1 60); do "$MA" --no-defaults --socket="$SOCK" -uroot ping >/dev/null 2>&1 && return 0; sleep 0.5; done
    tail -5 "$LOCAL/db.log"; eroare "baza de date nu a pornit"
  fi
}
