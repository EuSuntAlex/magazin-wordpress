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

nume_baza; porneste_db
[ $ZERO = 1 ] && [ -f "$SITE/wp-config.php" ] && sterge_local
mkdir -p "$SITE"; touch "$SITE/.magazin-local"
[ -f "$SITE/wp-load.php" ] || { spune "Descarc WordPress"; wp core download --locale=ro_RO --skip-content || exit 1; }
mkdir -p "$SITE/wp-content/plugins" "$SITE/wp-content/themes"
[ -f "$SITE/wp-config.php" ] || fa_config
mkdir -p "$SITE/wp-content/mu-plugins"; cp "$BAZA/unelte/emailuri-locale.php" "$SITE/wp-content/mu-plugins/" 
if ! wp core is-installed 2>/dev/null; then
  EMAIL="$(php -r '$j=json_decode(file_get_contents($argv[1]),true);echo ($j["magazin"]["email"]??"")?:($j["firma"]["email"]??"");' "$FISIER")" # „aplica” o pune apoi si la retrageri, stoc si comenzi
  spune "Instalez WordPress"; printf 'admin\n' > "$LOCAL/.parola" # doar pe local; exporta.sh pune alta parola in ce pleaca la client
  wp core install --url="http://localhost:$PORT" --title="Magazin" --admin_user=admin --admin_password="$(cat "$LOCAL/.parola")" --admin_email="${EMAIL:-admin@magazin.test}" --skip-email --quiet || exit 1
fi
(umask 077; printf 'Adresa: http://localhost:%s/wp-admin\nUtilizator: admin\nParola: %s\n' "$PORT" "$(cat "$LOCAL/.parola")" > "$LOCAL/acces-admin.txt")
# Legate, nu copiate: ce schimbi in tema/ si plugin/ se vede imediat.
ln -sfn "$BAZA/plugin/magazin-ro" "$SITE/wp-content/plugins/magazin-ro"; ln -sfn "$BAZA/tema/magazin-baza" "$SITE/wp-content/themes/magazin-baza"
# Tema clientului, in clienti/<fisier>/: ce schimbi in ea ramane la versiunile noi si nu ajunge in alte magazine. Exemplul nu are; clientul dinainte, daca a fost unul, pleaca.
find "$SITE/wp-content/themes" -maxdepth 1 -type l ! -name magazin-baza -delete; TEMA=magazin-baza
if [ "$(dirname "$FISIER")" = "$BAZA/clienti" ]; then
  TEMA="$(basename "$FISIER" .json | tr 'A-Z' 'a-z' | tr -c 'a-z0-9\n' '-' | sed -E 's/-+/-/g; s/^-|-$//g')"; [ -n "$TEMA" ] && [ "$TEMA" != magazin-baza ] || eroare "da-i fisierului numele clientului, de exemplu clienti/firma.json"
  if [ ! -f "$BAZA/clienti/$TEMA/style.css" ]; then
    mkdir -p "$BAZA/clienti/$TEMA"; NUME="$(php -r '$j=json_decode(file_get_contents($argv[1]),true);echo trim(preg_replace("#[\r\n*/]+#"," ",$j["magazin"]["nume"]??""))?:"Magazin";' "$FISIER")"
    printf '/*\nTheme Name: %s\nTemplate: magazin-baza\nVersion: 1.0.0\nUpdate URI: false\n*/\n\n/* Doar pentru magazinul asta. Se incarca dupa stilul comun. */\n' "$NUME" > "$BAZA/clienti/$TEMA/style.css"
    printf '{\n\t"$schema": "https://schemas.wp.org/trunk/theme.json",\n\t"version": 3,\n\t"settings": {},\n\t"styles": {}\n}\n' > "$BAZA/clienti/$TEMA/theme.json"; spune "Tema clientului: clienti/$TEMA. Aspectul lui se schimba acolo"
  fi
  ln -sfn "$BAZA/clienti/$TEMA" "$SITE/wp-content/themes/$TEMA"
fi
wp plugin is-installed woocommerce || { spune "Descarc WooCommerce"; wp plugin install woocommerce --quiet || exit 1; }
wp plugin is-active woocommerce || wp plugin activate woocommerce --quiet
wp language plugin install woocommerce ro_RO --quiet 2>/dev/null
wp plugin is-active magazin-ro || wp plugin activate magazin-ro --quiet || exit 1
# Integrarile intai, cu tot cu pluginul procesatorului de card: „aplica” le seteaza doar daca sunt instalate. Un plugin nou vine fara traducere, asa ca o
# iau separat, daca exista; altfel, clientul ar citi in engleza de ce i s-a refuzat cardul.
wp magazin integrari "$FISIER" | grep -E '^[a-z0-9-]+$' | while read -r p; do
  spune "Integrare: $p"; wp plugin is-installed "$p" </dev/null; era=$?
  wp plugin install "$p" --activate --quiet </dev/null; [ $era = 0 ] || wp language plugin install "$p" ro_RO --quiet </dev/null 2>/dev/null
done
wp theme activate "$TEMA" --quiet || exit 1
spune "Aplic $(basename "$FISIER")"
wp magazin aplica "$FISIER" || exit 1
[ $DEMO = 1 ] && { spune "Pun produsele demo"; wp magazin demo "$BAZA/continut/demo" || exit 1; }
wp rewrite flush --quiet
spune "Gata. Porneste-l cu: bin/porneste.sh"
