#!/bin/bash
# Reface un magazin pe calculatorul tau, din copia facuta de UpdraftPlus (fisierele din Google Drive, Dropbox sau wp-content/updraft).
#   bin/restaureaza.sh ~/Downloads/copie-client                 intr-un loc gol
#   bin/restaureaza.sh ~/Downloads/copie-client --de-la-zero    sterge intai magazinul LOCAL existent
# Ia cea mai noua copie completa din folder. Pe gazduire, restaurarea se face din panou: Setari > UpdraftPlus > Restaurare.
source "$(dirname "$0")/_comun.sh"
D=""; ZERO=0; for a in "$@"; do case "$a" in --de-la-zero) ZERO=1;; -*) eroare "optiune necunoscuta: $a";; *) D="$a";; esac; done
[ -d "$D" ] || eroare "Spune-mi folderul cu fisierele copiei: bin/restaureaza.sh ~/Downloads/copie-client"
D="$(cd "$D" && pwd)"; COPIE=""
for f in $(ls "$D" | grep -E '^backup_.*-db\.gz$' | sort -r); do b="${f%-db.gz}"; ok=1; for x in plugins themes uploads; do ls "$D/$b-$x"*.zip >/dev/null 2>&1 || ok=0; done; [ $ok = 1 ] && { COPIE="$b"; break; }; done
[ -n "$COPIE" ] || eroare "Nu gasesc in $D o copie completa. Imi trebuie: backup_…-db.gz, -plugins.zip, -themes.zip, -uploads.zip si -others.zip"
gunzip -t "$D/$COPIE-db.gz" || eroare "baza de date din copie e stricata"; for z in "$D/$COPIE"-*.zip; do unzip -tqq "$z" >/dev/null || eroare "$(basename "$z") e stricat"; done
nume_baza; porneste_db
if [ -f "$SITE/wp-config.php" ]; then [ $ZERO = 1 ] || eroare "Exista deja un magazin in $SITE. Adauga --de-la-zero ca sa il inlocuiesc."; sterge_local; fi
antet() { gunzip -c "$D/$COPIE-db.gz" 2>/dev/null | head -80 | sed -n "s/^# $1: *//p" | head -1; }
VECHI="$(antet 'Home URL')"; PREFIX="$(antet 'Table prefix')"; VWP="$(antet 'WordPress Version' | sed -E 's/,.*//')"; spune "Refac $VECHI din $COPIE"
mkdir -p "$SITE"; touch "$SITE/.magazin-local"
[ -f "$SITE/wp-load.php" ] || { spune "Descarc WordPress $VWP"; wp core download --version="$VWP" --locale=ro_RO --skip-content || exit 1; }
spune "Fisierele"; T="$(mktemp -d)"; mkdir -p "$SITE/wp-content"
for z in "$D/$COPIE"-*.zip; do unzip -oqq "$z" -d "$T" || eroare "dezarhivarea $(basename "$z")"; done
for x in plugins themes uploads mu-plugins; do [ -d "$T/$x" ] && rm -rf "$SITE/wp-content/$x"; done; cp -R "$T/." "$SITE/wp-content/" || eroare "copierea fisierelor"; rm -rf "$T"
# Inainte sa porneasca WordPress: pe calculatorul tau, emailurile magazinului refacut nu pleaca la clientii adevarati.
mkdir -p "$SITE/wp-content/mu-plugins"; cp "$BAZA/unelte/emailuri-locale.php" "$SITE/wp-content/mu-plugins/"
spune "Baza de date"; fa_config "$PREFIX"
gunzip -c "$D/$COPIE-db.gz" | sql --default-character-set=utf8mb4 --init-command="SET SESSION sql_mode='NO_AUTO_VALUE_ON_ZERO', foreign_key_checks=0" "$DB" || eroare "importul bazei de date"
# O copie locala nu are voie sa scrie in Google Drive-ul clientului: ar sterge de acolo copiile lui bune.
wp option delete updraft_service updraft_googledrive updraft_dropbox updraft_s3 updraft_onedrive updraft_ftp --skip-plugins --skip-themes --quiet 2>/dev/null
[ "$VECHI" = "http://localhost:$PORT" ] || wp search-replace "$VECHI" "http://localhost:$PORT" --all-tables --skip-plugins --skip-themes --quiet || eroare "schimbarea adresei"
wp rewrite flush --quiet; wp cache flush --quiet
spune "Gata. Porneste-l cu: bin/porneste.sh. Conturile sunt cele din copie; alta parola: bin/wp.sh user update <nume> --user_pass=…"
spune "Atentie: are conturile reale de curier, facturare si plati ale magazinului. Nu face comenzi de proba cu ele."
