#!/bin/bash
# Face versiunea noua pentru magazinele lansate: gata/versiuni, cu arhivele pluginului si temei si lista semnata. O urci pe gazduirea ta, iar magazinele o vad in panou.
#   bin/impacheteaza.sh                                       versiunea scrisa in magazin-ro.php si in tema
#   bin/impacheteaza.sh --adresa=https://versiuni.firma.ro    prima data, sau cand muti folderul: de unde o iau magazinele
#   bin/impacheteaza.sh --din-nou                             reface o versiune impachetata, dar neurcata inca
source "$(dirname "$0")/_comun.sh"
DIN_NOU=""; for a in "$@"; do case "$a" in --adresa=*) versiuni adresa "${a#--adresa=}" || exit 1;; --din-nou) DIN_NOU=--din-nou;; *) eroare "optiune necunoscuta: $a";; esac; done
versiuni verifica $DIN_NOU || exit 1; versiuni cheie || exit 1; V="$(versiuni versiune)"; D="$GATA/versiuni"; mkdir -p "$D"
M="$(git -C "$BAZA" status --porcelain -- plugin tema NOUTATI.md 2>/dev/null)"; [ -z "$M" ] || spune "Atentie: ai schimbari nesalvate in git; intra si ele in versiune"
T="$(mktemp -d)"; trap 'rm -rf "$T"' EXIT; rsync -a --exclude .DS_Store "$BAZA/plugin/magazin-ro" "$BAZA/tema/magazin-baza" "$T/" || eroare "copierea"
for x in magazin-ro magazin-baza; do rm -f "$D/$x-$V.zip"; (cd "$T" && zip -qrX "$D/$x-$V.zip" "$x") || eroare "impachetarea $x"; done
versiuni lista || exit 1
rm -f "$GATA/magazin-ro.zip" "$GATA/magazin-baza.zip"; ls -lh "$D"
spune "Versiunea $V e gata. Urca intai cele doua arhive $V, apoi versiuni.json: din clipa aia magazinele o vad in Panou control > Actualizari."
spune "Pentru un magazin fara lista de fisiere, aceleasi arhive se urca de mana din panou: Module > Adauga modul > Incarca modulul."
