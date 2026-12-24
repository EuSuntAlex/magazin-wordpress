#!/bin/bash
# Pregateste magazinul local pentru gazduire: fisierele si baza de date, cu adresa finala.
#   bin/exporta.sh https://www.client.ro
# Se opreste daca in baza de date au ramas adrese de proba (.test).
source "$(dirname "$0")/_comun.sh"
URL="${1%/}"; [[ "$URL" =~ ^https?://[^/]+ ]] || eroare "Spune-mi adresa finala: bin/exporta.sh https://www.client.ro"
porneste_db; D="$BAZA/gata/$(echo "$URL" | sed -E 's#https?://##; s#[^A-Za-z0-9.-]#_#g')"; [ -e "$D" ] && eroare "Exista deja $D. Muta-l sau sterge-l, ca sa nu amestec doua exporturi."
spune "Caut adrese de proba"; wp magazin verifica || eroare "exportul s-a oprit: in magazinul clientului, mesajele ar pleca la adrese inventate"
mkdir -p "$D"; spune "Baza de date, cu adresa $URL"
# Pe local parola e „admin”. In export intra una noua, scrisa in parola-admin.txt; apoi contul local revine la cea veche.
NOUA="$(openssl rand -base64 24 | tr -d '/+=')"; inapoi() { wp user update admin --user_pass="$(cat "$LOCAL/.parola")" --skip-email --quiet; }
trap inapoi EXIT; wp user update admin --user_pass="$NOUA" --skip-email --quiet || eroare "schimbarea parolei"
wp search-replace "http://localhost:$PORT" "$URL" --all-tables --export="$D/baza.sql" --quiet || eroare "exportul bazei"
inapoi; trap - EXIT; (umask 077; printf 'Utilizator: admin\nParola: %s\n' "$NOUA" > "$D/parola-admin.txt")
spune "Fisierele"; T="$(mktemp -d)"
rsync -aL --exclude wp-config.php --exclude .magazin-local --exclude 'mu-plugins/emailuri-locale.php' --exclude 'wp-content/upgrade*' --exclude 'uploads/wc-logs' --exclude '.DS_Store' "$SITE/" "$T/" || eroare "copierea"
(cd "$T" && zip -qrX "$D/fisiere.zip" .) ; rm -rf "$T"; ls -lh "$D"
spune "Pe gazduire: dezarhivezi fisiere.zip, importi baza.sql, faci wp-config.php cu datele bazei. Contul de admin e in parola-admin.txt; nu urca fisierul asta."
