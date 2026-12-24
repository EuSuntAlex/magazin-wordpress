#!/bin/bash
# Face arhivele de urcat pe gazduire: gata/magazin-ro.zip (plugin), gata/magazin-baza.zip (tema).
source "$(dirname "$0")/_comun.sh"
mkdir -p "$BAZA/gata"; rm -f "$BAZA/gata/magazin-ro.zip" "$BAZA/gata/magazin-baza.zip"
(cd "$BAZA/plugin" && zip -qrX "$BAZA/gata/magazin-ro.zip" magazin-ro -x '*.DS_Store') && (cd "$BAZA/tema" && zip -qrX "$BAZA/gata/magazin-baza.zip" magazin-baza -x '*.DS_Store') || eroare "impachetarea"
ls -lh "$BAZA/gata"
