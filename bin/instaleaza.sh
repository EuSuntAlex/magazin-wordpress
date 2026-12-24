#!/bin/bash
# Face un magazin nou dintr-un fisier de client.
#   bin/instaleaza.sh clienti/firma.json              magazin gol, gata de umplut
#   bin/instaleaza.sh clienti/firma.json --demo       cu produsele demo
#   bin/instaleaza.sh clienti/firma.json --de-la-zero sterge magazinul LOCAL existent si il face din nou
source "$(dirname "$0")/_comun.sh"
FISIER=""; DEMO=0; ZERO=0
for a in "$@"; do case "$a" in --demo) DEMO=1;; --de-la-zero) ZERO=1;; -*) eroare "optiune necunoscuta: $a";; *) FISIER="$a";; esac; done
[ -f "$FISIER" ] || eroare "Spune-mi fisierul clientului: bin/instaleaza.sh client.exemplu.json"
FISIER="$(cd "$(dirname "$FISIER")" && pwd)/$(basename "$FISIER")"
php -r 'exit(is_array(json_decode(file_get_contents($argv[1]),true))?0:1);' "$FISIER" || eroare "$(basename "$FISIER") nu e JSON corect"
[ -d "$BAZA/unelte/vendor" ] || { command -v composer >/dev/null || eroare "Lipseste composer: brew install composer"; spune "Instalez WP-CLI"; composer install -q -d "$BAZA/unelte" || exit 1; }

DB="magazin"; [ "$SITE" = "$BAZA/site" ] || DB="magazin_$(basename "$SITE" | tr -c 'a-z0-9\n' '_')"
porneste_db
sql() { "$MC" --no-defaults --socket="$SOCK" -uroot "$@"; }
if [ $ZERO = 1 ] && [ -f "$SITE/wp-config.php" ]; then
  [ -f "$SITE/.magazin-local" ] || [ "$SITE" = "$BAZA/site" ] || eroare "$SITE nu pare facut de acest script; nu sterg nimic."
  spune "Sterg magazinul local vechi (copie a bazei in $LOCAL/copii)"
  mkdir -p "$LOCAL/copii"; "$MDUMP" --no-defaults --socket="$SOCK" -uroot "$DB" 2>/dev/null | gzip > "$LOCAL/copii/$DB-$(date +%Y%m%d-%H%M%S).sql.gz"
  sql -e "DROP DATABASE IF EXISTS \`$DB\`"; rm -rf "$SITE/wp-content/uploads" "$SITE/wp-config.php"
fi
mkdir -p "$SITE"; touch "$SITE/.magazin-local"
[ -f "$SITE/wp-load.php" ] || { spune "Descarc WordPress"; wp core download --locale=ro_RO --skip-content || exit 1; }
mkdir -p "$SITE/wp-content/plugins" "$SITE/wp-content/themes"
if [ ! -f "$SITE/wp-config.php" ]; then
  sql -e "CREATE DATABASE IF NOT EXISTS \`$DB\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
  wp config create --dbname="$DB" --dbuser=root --dbpass= --dbhost="localhost:$SOCK" --locale=ro_RO --quiet || exit 1
  wp config set WP_ENVIRONMENT_TYPE local --quiet; wp config set WP_DEBUG true --raw --quiet; wp config set WP_DEBUG_LOG "$LOCAL/wp-erori.log" --quiet; wp config set WP_DEBUG_DISPLAY false --raw --quiet
  wp config set MAGAZIN_EMAILURI "$LOCAL/emailuri" --quiet; wp config set DISALLOW_FILE_EDIT true --raw --quiet
fi
mkdir -p "$SITE/wp-content/mu-plugins"; cp "$BAZA/unelte/emailuri-locale.php" "$SITE/wp-content/mu-plugins/" 
if ! wp core is-installed 2>/dev/null; then
  EMAIL="$(php -r '$j=json_decode(file_get_contents($argv[1]),true);echo ($j["magazin"]["email"]??"")?:($j["firma"]["email"]??"");' "$FISIER")" # „aplica” o pune apoi si la retrageri, stoc si comenzi
  spune "Instalez WordPress"; printf 'admin\n' > "$LOCAL/.parola" # doar pe local; exporta.sh pune alta parola in ce pleaca la client
  wp core install --url="http://localhost:$PORT" --title="Magazin" --admin_user=admin --admin_password="$(cat "$LOCAL/.parola")" --admin_email="${EMAIL:-admin@magazin.test}" --skip-email --quiet || exit 1
fi
(umask 077; printf 'Adresa: http://localhost:%s/wp-admin\nUtilizator: admin\nParola: %s\n' "$PORT" "$(cat "$LOCAL/.parola")" > "$LOCAL/acces-admin.txt")
# Legate, nu copiate: ce schimbi in tema/ si plugin/ se vede imediat.
ln -sfn "$BAZA/plugin/magazin-ro" "$SITE/wp-content/plugins/magazin-ro"; ln -sfn "$BAZA/tema/magazin-baza" "$SITE/wp-content/themes/magazin-baza"
wp plugin is-installed woocommerce || { spune "Descarc WooCommerce"; wp plugin install woocommerce --quiet || exit 1; }
wp plugin is-active woocommerce || wp plugin activate woocommerce --quiet
wp language plugin install woocommerce ro_RO --quiet 2>/dev/null
wp plugin is-active magazin-ro || wp plugin activate magazin-ro --quiet || exit 1
# Integrarile intai: „aplica” seteaza si pluginul Sameday, daca e instalat.
php -r 'foreach(json_decode(file_get_contents($argv[1]),true)["integrari"]??[] as $x) echo $x,"\n";' "$FISIER" | while read -r p; do spune "Integrare: $p"; wp plugin install "$p" --activate --quiet </dev/null; done
spune "Aplic $(basename "$FISIER")"
wp magazin aplica "$FISIER" || exit 1
[ $DEMO = 1 ] && { spune "Pun produsele demo"; wp magazin demo "$BAZA/continut/demo" || exit 1; }
wp rewrite flush --quiet
spune "Gata. Porneste-l cu: bin/porneste.sh"
