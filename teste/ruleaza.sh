#!/bin/bash
# Face un magazin de proba de la zero (separat de al tau), il testeaza si il sterge.
B="$(cd "$(dirname "$0")/.." && pwd)"; T="$(mktemp -d /tmp/magazin-test.XXXX)"
export MAGAZIN_LOCAL="$T/local" MAGAZIN_SITE="$T/site" MAGAZIN_PORT="${TEST_PORT:-8097}"
curata() { "$B/bin/opreste.sh" >/dev/null 2>&1; [ -n "$PASTREAZA" ] && echo "Pastrat in $T" || rm -rf "$T"; }; trap curata EXIT
mkdir -p "$T/local" "$T/site/wp-content/plugins" "$T/site/wp-content/languages"
# Copiaza WordPress si WooCommerce din site/, ca sa nu le descarce din nou.
if [ -f "$B/site/wp-load.php" ]; then (cd "$B/site" && cp -R wp-admin wp-includes *.php "$T/site/" && rm -f "$T/site/wp-config.php" && cp -R wp-content/plugins/woocommerce "$T/site/wp-content/plugins/" && { [ ! -d wp-content/plugins/samedaycourier-shipping ] || cp -R wp-content/plugins/samedaycourier-shipping "$T/site/wp-content/plugins/"; } && cp -R wp-content/languages "$T/site/wp-content/"); fi
"$B/bin/instaleaza.sh" "$B/client.exemplu.json" --demo > "$T/instalare.log" 2>&1 || { tail -20 "$T/instalare.log"; echo "INSTALAREA A PICAT"; exit 1; }
"$B/bin/porneste.sh" >/dev/null; sleep 1; source "$B/bin/_comun.sh"
# Cu o adresa reala in fisierul clientului nu ramane nicio adresa inventata; cu una de proba, exportul se opreste.
echo "Adresa magazinului la export"; ra=0; sed 's/@huma\.test/@huma-magazin.ro/g' "$B/client.exemplu.json" > "$T/real.json"
wp magazin aplica "$T/real.json" >/dev/null 2>&1; if wp magazin verifica > "$T/verifica.log" 2>&1; then echo "  ok   cu o adresa reala nu ramane nicio adresa inventata"; else echo "  RAU  au ramas adrese inventate"; cat "$T/verifica.log"; ra=1; fi
wp magazin aplica "$B/client.exemplu.json" >/dev/null 2>&1; "$B/bin/exporta.sh" https://proba-export.test > "$T/export.log" 2>&1; if [ $? != 0 ] && grep -q "exportul s-a oprit" "$T/export.log" && [ ! -e "$B/gata/proba-export.test" ]; then echo "  ok   exportul se opreste cand gaseste o adresa .test"; else echo "  RAU  exportul nu s-a oprit"; tail -3 "$T/export.log"; rm -rf "$B/gata/proba-export.test"; ra=1; fi
echo "Paginile la o versiune noua"; wp eval '$p=get_option("mro_pagini"); foreach(array("livrare","contact") as $k){ wp_update_post(array("ID"=>$p[$k],"post_content"=>"<p>text vechi</p>")); } update_post_meta($p["livrare"],"_mro_text",md5(get_post($p["livrare"])->post_content));' 2>/dev/null
wp magazin aplica "$B/client.exemplu.json" >/dev/null 2>&1; if [ "$(wp eval '$p=get_option("mro_pagini"); echo (int)str_contains(get_post($p["livrare"])->post_content,"[plata_livrare]"),(int)str_contains(get_post($p["contact"])->post_content,"text vechi"); wp_update_post(array("ID"=>$p["contact"],"post_content"=>"<!-- wp:shortcode -->[contact]<!-- /wp:shortcode -->"));' 2>/dev/null)" = 11 ]; then echo "  ok   o pagina neatinsa primeste textul nou, una editata ramane cum e"; else echo "  RAU  paginile nu s-au actualizat corect"; ra=1; fi
wp eval-file "$B/teste/teste.php"; r=$(( $? | ra ))
# Stergerea folderelor: pe o copie a pluginului, raman doar 6 module.
echo "Stergerea modulelor"; "$B/bin/opreste.sh" >/dev/null; rm "$SITE/wp-content/plugins/magazin-ro"; cp -R "$B/plugin/magazin-ro" "$SITE/wp-content/plugins/magazin-ro"
for m in "$SITE"/wp-content/plugins/magazin-ro/module/*/; do case "$(basename "$m")" in retragere|anpc|firma-checkout|termeni|cookies|transport-gratuit) ;; *) rm -r "$m";; esac; done
"$B/bin/porneste.sh" >/dev/null; sleep 1; n=$(wp magazin module --format=count 2>/dev/null); rau=""
for u in / /magazin/ /produs/vaza-sfera/ /produs/card-cadou-200/ /cos/ /contul-meu/ /contact/ /termeni-si-conditii/ /favorite/; do c=$(curl -s -o "$T/p.html" -w '%{http_code}' "http://localhost:$PORT$u"); [ "$c" = 200 ] || rau="$rau $u:$c"; grep -qE '\[(firma|newsletter|contact|favorite)[^]]*\]' "$T/p.html" && rau="$rau $u:cod-scurt"; done
if [ "$n" = 6 ] && [ -z "$rau" ]; then echo "  ok   magazinul merge cu toate celelalte foldere sterse"; else echo "  RAU  module ramase: $n; probleme:$rau"; r=1; fi
if [ -s "$T/local/wp-erori.log" ] && grep -E "PHP (Fatal|Warning|Notice|Deprecated)" "$T/local/wp-erori.log" | grep -vE "just_in_time|HTTP_HOST|Deprecated.*samedaycourier-shipping" | grep -q .; then echo "Erori PHP:"; grep -E "PHP (Fatal|Warning|Notice|Deprecated)" "$T/local/wp-erori.log" | grep -vE "just_in_time|HTTP_HOST|Deprecated.*samedaycourier-shipping" | cut -c1-300 | sort | uniq -c | head; r=1; fi
exit $r
