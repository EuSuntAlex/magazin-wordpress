#!/bin/bash
# Un magazin cu versiunea veche se actualizeaza din panou. Se cheama din ruleaza.sh:  teste/actualizare.sh <copia sablonului> <folder de lucru>
# Schimba versiunea si fisierele sablonului, deci nu il rula pe cel adevarat. La sfarsit, pluginul si tema din magazinul local sunt foldere, nu legaturi.
B="$1"; T="$2"; [ -f "$B/.copie-de-proba" ] || { echo "actualizare.sh merge doar pe o copie a sablonului"; exit 1; }; source "$B/bin/_comun.sh"
ra=0; bine() { echo "  ok   $1"; }; rau() { echo "  RAU  $1"; [ -n "$2" ] && tail -8 "$2"; ra=1; }; P="$B/plugin/magazin-ro"; M="$B/tema/magazin-baza"; GV="$GATA/versiuni"; L="$T/versiuni.log"; V="$(versiuni versiune)"; V0=1.0.1; rm -rf "$GV"
scrie() { perl -pi -e "s/^( \\* Version: ).*/\${1}$1/; s/(MRO_VERSIUNE', ')[^']+/\${1}$1/" "$P/magazin-ro.php"; perl -pi -e "s/^(Version: ).*/\${1}${2:-$1}/" "$M/style.css"; }
nu() { if "$B/bin/impacheteaza.sh" "${@:3}" > "$L" 2>&1; then rau "$1: a trecut" "$L"; elif grep -q "$2" "$L"; then bine "$1"; else rau "$1: alt motiv" "$L"; fi; } # nu "ce" "motivul asteptat" optiuni

echo "Versiunea noua, pe calculatorul tau"; versiuni cheie > /dev/null
nu "fara adresa, nu face versiunea" "nu stiu de unde isi iau magazinele"; nu "adresa fara https e refuzata" "https://" --adresa=http://versiuni.firma.ro; versiuni adresa "http://localhost:$PORT/versiuni" > /dev/null
mv "$P/module/ghid" "$T/ghid"; printf '\n## %s\n\n- Prima versiune.\n' "$V0" >> "$B/NOUTATI.md"; scrie $V0; "$B/bin/impacheteaza.sh" > "$L" 2>&1 && cp -R "$GV" "$T/vechi" && bine "versiunea veche, $V0" || rau "versiunea veche" "$L"
mv "$T/ghid" "$P/module/ghid"; nu "continut nou sub aceeasi versiune: refuzat, cu fisierele lui" "plugin/magazin-ro/module/ghid/modul.php"; nu "alta adresa, dar aceeasi versiune: refuzat" "doar dintr-o versiune mai mare" --adresa=https://alta.firma.ro; versiuni adresa "http://localhost:$PORT/versiuni" > /dev/null; scrie "$V" $V0; nu "tema cu alta versiune decat pluginul: refuzat" "aceeasi in trei locuri"; scrie "$V"
perl -pi -e "s/^## \Q$V\E\$/## 0.0.1/" "$B/NOUTATI.md"; nu "fara noutati scrise: refuzat" "NOUTATI.md"; perl -pi -e "s/^## 0\.0\.1\$/## $V/" "$B/NOUTATI.md"
echo '<?php function (' > "$P/nucleu/stricat.php"; nu "un fisier PHP stricat: refuzat" "stricat.php"; rm "$P/nucleu/stricat.php"
K="$CHEI/versiuni.cheie"; mv "$K" "$T/cheie"; nu "fara cheia ta, nu face alta pe tacute" "lipseste .*versiuni.cheie"; php -r 'echo base64_encode(sodium_crypto_sign_secretkey(sodium_crypto_sign_keypair())),"\n";' > "$K"; nu "nici cu alta cheie decat cea din plugin" "nu e perechea"; mv "$T/cheie" "$K"
touch "$P/.DS_Store"; if "$B/bin/impacheteaza.sh" > "$L" 2>&1 && "$B/bin/impacheteaza.sh" > "$L" 2>&1; then bine "versiunea noua, $V"; else rau "versiunea noua" "$L"; fi
unzip -Z1 "$GV/magazin-ro-$V.zip" > "$T/l.txt"; if [ "$(stat -f %Lp "$K" 2>/dev/null || stat -c %a "$K")" = 600 ] && grep -qx "magazin-ro/amprenta.json" "$T/l.txt" && unzip -Z1 "$GV/magazin-baza-$V.zip" | grep -qx "magazin-baza/amprenta.json" && ! grep -q "DS_Store" "$T/l.txt" && ! unzip -p "$GV/magazin-ro-$V.zip" | grep -aqF "$(cat "$K")"; then bine "arhivele au lista fisierelor; cheia ta nu e in ele si o citesti doar tu"; else rau "arhivele"; fi

# Cat timp folderele sunt legate de sablon, nimic din panou nu are voie sa le atinga.
echo "Pe calculatorul tau"; N="$(find "$P" "$M" -type f | wc -l)"; if PROBA=legat ZIP="$GV/magazin-ro-$V.zip" ZIPT="$GV/magazin-baza-$V.zip" wp eval-file "$B/teste/actualizare.php" && [ "$N" = "$(find "$P" "$M" -type f | wc -l)" ]; then bine "sablonul a ramas intreg"; else rau "sablonul atins din panou"; fi
WP="$SITE/wp-content"; rm "$WP/plugins/magazin-ro" "$WP/themes/magazin-baza" || exit 1; unzip -q "$T/vechi/magazin-ro-$V0.zip" -d "$WP/plugins"; unzip -q "$T/vechi/magazin-baza-$V0.zip" -d "$WP/themes"; mkdir -p "$SITE/versiuni"; cp "$GV"/* "$SITE/versiuni/"
# Ce are doar magazinul asta: un modul al lui, un model in tema, un folder de modul sters.
mkdir -p "$WP/plugins/magazin-ro/module/propriu"; cat > "$WP/plugins/magazin-ro/module/propriu/modul.php" <<'PHP'
<?php
defined( 'ABSPATH' ) || exit;
return array( 'titlu' => 'Al clientului', 'descriere' => 'Facut doar pentru el.', 'setari' => array( 'text' => array( 'eticheta' => 'Text', 'tip' => 'text', 'implicit' => 'implicit' ) ), 'porneste' => fn() => add_action( 'wp_footer', fn() => print '<!-- propriu: ' . esc_html( mro_set( 'propriu', 'text' ) ) . ' -->' ) );
PHP
mkdir -p "$WP/themes/al-clientului"; printf '/*\nTheme Name: Al clientului\nTemplate: magazin-baza\nVersion: 1.0.0\nUpdate URI: false\n*/\n.antet { --al-clientului: 1; }\n' > "$WP/themes/al-clientului/style.css"; wp theme activate al-clientului --quiet 2>/dev/null
printf '<?php\n/**\n * Title: Al clientului\n * Slug: magazin-baza/al-clientului\n */\n?>\n<!-- wp:paragraph --><p>Al clientului</p><!-- /wp:paragraph -->\n' > "$WP/themes/magazin-baza/patterns/al-clientului.php"; rm -rf "$WP/plugins/magazin-ro/module/comparare"
# WordPress.org nu e intrebat in probe. Restul merge ca pe gazduire, in afara de adresa versiunilor, care aici nu are https.
cat > "$WP/mu-plugins/proba-actualizare.php" <<'PHP'
<?php
add_filter( 'pre_http_request', function ( $r, $a, $u ) { if ( ! str_contains( $u, 'api.wordpress.org' ) ) { return $r; } $g = array( 'translations' => array(), 'no_update' => array() ); $info = str_contains( $u, '/info/' ); return array( 'headers' => array(), 'body' => wp_json_encode( $info ? array( 'error' => 'Plugin not found.' ) : ( str_contains( $u, 'plugins/' ) ? $g + array( 'plugins' => array() ) : ( str_contains( $u, 'themes/' ) ? $g + array( 'themes' => array() ) : array( 'offers' => array(), 'translations' => array() ) ) ) ), 'response' => array( 'code' => $info ? 404 : 200, 'message' => '' ), 'cookies' => array(), 'filename' => null ); }, 10, 3 );
add_filter( 'mro_local', fn( $x ) => doing_action( 'plugins_loaded' ) ? false : $x );
// Sarcinile programate isi vad de treaba lor in alta zi: aici comparam doar ce schimba actualizarea.
defined( 'DISABLE_WP_CRON' ) || define( 'DISABLE_WP_CRON', true ); add_filter( 'action_scheduler_allow_async_request_runner', '__return_false' );
add_filter( 'upgrader_source_selection', fn( $s ) => file_exists( WP_CONTENT_DIR . '/pica-instalarea' ) ? new WP_Error( 'proba', 'Discul e plin.' ) : $s, 99 );
PHP
# Serverul tine minte unde duceau legaturile, deci porneste din nou.
"$B/bin/opreste.sh" >/dev/null 2>&1; "$B/bin/porneste.sh" >/dev/null; sleep 1; PROBA=actualizare VERSIUNEA="$V" PACHET_VECHI="$T/vechi/magazin-ro-$V0.zip" wp eval-file "$B/teste/actualizare.php" || ra=1; rm -rf "$WP/mu-plugins/proba-actualizare.php" "$SITE/versiuni"; wp theme activate magazin-baza --quiet 2>/dev/null; rm -rf "$WP/themes/al-clientului"; exit $ra
