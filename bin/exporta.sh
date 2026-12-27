#!/bin/bash
# Pregateste magazinul local pentru gazduire: fisierele si baza de date, cu adresa finala.
#   bin/exporta.sh https://www.client.ro
#   bin/exporta.sh https://proba.firma-ta.ro --proba   pentru un magazin de incercare: nu se opreste la verificare si ramane ascuns de Google
# Intai verifica magazinul. Se opreste daca gaseste adrese de proba (.test), date de exemplu, TVA sau plati gresite.
source "$(dirname "$0")/_comun.sh"
URL=""; PROBA=0; for a in "$@"; do case "$a" in --proba) PROBA=1;; -*) eroare "optiune necunoscuta: $a";; *) URL="${a%/}";; esac; done
[[ "$URL" =~ ^https?://[^/]+ ]] || eroare "Spune-mi adresa finala: bin/exporta.sh https://www.client.ro"
porneste_db; D="$GATA/$(echo "$URL" | sed -E 's#https?://##; s#[^A-Za-z0-9.-]#_#g')"; [ -e "$D" ] && eroare "Exista deja $D. Muta-l sau sterge-l, ca sa nu amestec doua exporturi."
versiuni cheie || exit 1 # magazinul pleaca stiind ce semnatura sa accepte la versiunile viitoare
spune "Verific magazinul"
if ! wp magazin verifica; then [ $PROBA = 1 ] || eroare "exportul s-a oprit: repara intai ce scrie la „De reparat acum”. Pentru un magazin de incercare, adauga --proba"; spune "Continui: e un magazin de incercare"; fi
versiuni ingheata || [ $PROBA = 1 ] || exit 1 # pleaca si cu lista fisierelor lui: dupa ea vede ce s-a schimbat doar in el
mkdir -p "$D"; spune "Baza de date, cu adresa $URL"
# Pe local parola e „admin”. In export intra una noua, scrisa in parola-admin.txt; apoi contul local revine la cea veche.
NOUA="$(openssl rand -base64 24 | tr -d '/+=')"; inapoi() { wp user update admin --user_pass="$(cat "$LOCAL/.parola")" --skip-email --quiet; }
trap inapoi EXIT; wp user update admin --user_pass="$NOUA" --skip-email --quiet || eroare "schimbarea parolei"
wp search-replace "http://localhost:$PORT" "$URL" --all-tables --export="$D/baza.sql" --quiet || eroare "exportul bazei"
inapoi; trap - EXIT; (umask 077; printf 'Utilizator: admin\nParola: %s\n' "$NOUA" > "$D/parola-admin.txt")
# Copiile, borderourile si facturile puse deoparte pentru eMAG raman pe calculatorul tau: nu au ce cauta pe gazduire, iar emailul de proba se confirma din nou acolo.
T="$(wp eval 'echo $GLOBALS["wpdb"]->options;')"; { echo; echo "DELETE FROM \`$T\` WHERE option_name IN ('updraft_last_backup','updraft_backup_history','mro_copie_buna','mro_email_ok','mro_email_proba','mro_emailuri_picate','mro_versiuni','mro_borderouri');"
  J="$(wp eval 'global $wpdb; echo $wpdb->get_var( "SHOW TABLES LIKE \"{$wpdb->prefix}mro_jurnal\"" );')"; [ -z "$J" ] || echo "DELETE FROM \`$J\`;"
  L="$(wp eval 'global $wpdb; echo $wpdb->get_var( "SHOW TABLES LIKE \"{$wpdb->prefix}mro_adrese_lipsa\"" );')"; [ -z "$L" ] || echo "DELETE FROM \`$L\` WHERE lista=0; UPDATE \`$L\` SET vizite=0, de_la=''; UPDATE \`${L/adrese_lipsa/redirect}\` SET vizite=0, ultima=NULL;" # vizitele tale de pe calculator; adresele vechi raman
  [ $PROBA = 1 ] && echo "UPDATE \`$T\` SET option_value='0' WHERE option_name='blog_public';"; } >> "$D/baza.sql"
spune "Fisierele"; T="$(mktemp -d)"
rsync -aL --exclude wp-config.php --exclude .magazin-local --exclude 'mu-plugins/emailuri-locale.php' --exclude 'wp-content/upgrade*' --exclude 'wp-content/updraft' --exclude 'uploads/wc-logs' --exclude 'uploads/magazin-ro/borderou-*' --exclude 'uploads/magazin-ro/emag-*' --exclude '.DS_Store' "$SITE/" "$T/" || eroare "copierea"
(cd "$T" && zip -qrX "$D/fisiere.zip" .) ; rm -rf "$T"; ls -lh "$D"
spune "Pe gazduire: dezarhivezi fisiere.zip, importi baza.sql, faci wp-config.php cu datele bazei. Contul de admin e in parola-admin.txt; nu urca fisierul asta."
versiuni are-adresa || spune "Magazinul nu stie inca de unde vin versiunile noi. Cand ai folderul pe gazduirea ta: bin/impacheteaza.sh --adresa=https://…, iar in magazinul asta scrii aceeasi adresa in Magazin > Functii > Actualizari din panou."
spune "Apoi, in panou, Magazin > Verificare iti arata ce a ramas: emailul de proba, cronul, copiile de siguranta, Google."
