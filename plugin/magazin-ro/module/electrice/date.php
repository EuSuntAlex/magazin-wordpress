<?php
/**
 * Aparate electrice: timbrul verde scris separat (OUG 5/2015, art. 34), eticheta energetica langa pret (Regulamentul (UE) 2019/2016 si celelalte regulamente
 * pe grupe, anexa VIII: sageata in culoarea clasei, scara claselor, eticheta la un clic, fisa produsului) si preluarea gratuita a aparatului vechi (art. 11).
 */
defined( 'ABSPATH' ) || exit;
if ( function_exists( 'mro_timbru' ) ) { return; }

/** Scarile de pe etichete. Eticheta noua are A–G; hotele, cuptoarele, boilerele sau aparatele de aer conditionat pot avea inca scara cu plusuri. */
function mro_energie_scari(): array { $t = array( 'A+++', 'A++', 'A+', 'A', 'B', 'C', 'D', 'E', 'F', 'G' ); return array( 'A-G' => array_slice( $t, 3 ), 'A+++-D' => array_slice( $t, 0, 7 ), 'A+++-G' => $t, 'A++-G' => array_slice( $t, 1 ), 'A+-G' => array_slice( $t, 2 ), 'A+-F' => array_slice( $t, 2, 7 ) ); }

function mro_electrice_campuri(): array {
	$cl = array( '' => 'Fără etichetă energetică' ); foreach ( mro_energie_scari()['A+++-G'] as $x ) { $cl[ $x ] = $x; } $sc = array( '' => 'A–G, eticheta nouă' ); foreach ( array_slice( array_keys( mro_energie_scari() ), 1 ) as $x ) { $sc[ $x ] = strtr( $x, array( '-' => '–' ) ); }
	return array(
		'_mro_fel_electrice' => array( 'E aparat electric', 'alege', 'La „Nu”, produsul nu mai apare la Verificare, iar clientul nu e întrebat de aparatul vechi.', 'coloana' => 'Aparat electric', 'optiuni' => array( '' => 'Da', 'nu' => 'Nu' ) ),
		'_mro_timbru'        => array( 'Timbru verde (lei, cu TVA)', 'numar', 'Cât din preț e timbrul verde, pe bucată. Îl găsești pe factura furnizorului. Scrie 0 dacă produsul nu are.', 'varianta' => 1, 'coloana' => 'Timbru verde (lei)' ),
		'_mro_energie'       => array( 'Clasa energetică', 'alege', 'Obligatorie la frigidere, mașini de spălat și uscat, cuptoare, hote, aer condiționat, boilere, televizoare și monitoare, telefoane și tablete, becuri.', 'optiuni' => $cl, 'varianta' => 1, 'grup' => 'Eticheta energetică' ),
		'_mro_energie_scara' => array( 'Scara de pe etichetă', 'alege', 'Prima și ultima literă de pe eticheta produsului.', 'optiuni' => $sc, 'varianta' => 1 ),
		'_mro_eprel'         => array( 'Numărul EPREL', 'text', 'Numărul modelului din registrul european, de lângă codul QR de pe etichetă. Din el se deschide fișa produsului.', 'varianta' => 1 ),
		'_mro_eticheta'      => array( 'Poza etichetei', 'poza', 'Eticheta întreagă, de la furnizor. Se deschide când clientul apasă pe săgeată. Fără ea, se deschide pagina din registrul european.', 'varianta' => 1, 'coloana' => 'Poza etichetei energetice' ),
		'_mro_fisa'          => array( 'Fișa produsului (adresa)', 'text', 'Doar dacă vrei alta decât cea din registrul european.', 'varianta' => 1 ),
	);
}

/** Timbrul verde pe bucata, in lei; null cand nu s-a scris nimic. */
function mro_timbru( WC_Product $p ): ?float { return mro_camp_numar( $p, '_mro_timbru' ); }
/** Timbrul de pe un rand al comenzii: cel de cand s-a comandat; la comenzile scrise din panou, cel de pe produs. */
function mro_timbru_rand( WC_Order_Item $i ): float { if ( ! $i instanceof WC_Order_Item_Product ) { return 0.0; } $m = $i->get_meta( '_mro_timbru' ); $p = '' === $m ? $i->get_product() : null; return (float) ( '' !== $m ? $m : ( $p && mro_activ( 'electrice' ) ? mro_timbru( $p ) : 0 ) ); }
function mro_timbru_html( WC_Product $p ): string {
	$t = $p->is_type( 'variable' ) ? array_unique( array_map( fn( $i ) => (float) ( ( $v = wc_get_product( $i ) ) ? mro_timbru( $v ) : 0 ), $p->get_visible_children() ) ) : array( (float) mro_timbru( $p ) );
	return 1 === count( $t ) && (float) reset( $t ) > 0 ? '<p class="mro-timbru">Prețul include timbrul verde: ' . wc_price( (float) reset( $t ) ) . '</p>' : '';
}

/** Eticheta unui produs: [clasa, scara, poza, fisa]. Null cand nu are sau cand clasa nu e pe scara aleasa. */
function mro_energie( WC_Product $p ): ?array {
	$c = mro_camp( $p, '_mro_energie' ); $s = mro_camp( $p, '_mro_energie_scara' ) ?: 'A-G'; if ( ! in_array( $c, mro_energie_scari()[ $s ] ?? array(), true ) ) { return null; }
	$nr = preg_replace( '/\D/', '', mro_camp( $p, '_mro_eprel' ) ); $e = $nr ? "https://eprel.ec.europa.eu/qr/$nr" : ''; $f = mro_camp( $p, '_mro_fisa' ); return array( $c, $s, esc_url_raw( mro_camp( $p, '_mro_eticheta' ) ), ( str_starts_with( $f, 'http' ) ? esc_url_raw( $f ) : '' ) ?: $e, $e );
}
/** Sageata: litera alba in culoarea clasei, cu contur negru, iar langa ea prima si ultima clasa a scarii. */
function mro_energie_svg( string $c, string $s ): string {
	$l = mro_energie_scari()[ $s ]; $cul = array( '#009640', '#52ae32', '#c8d400', '#ffed00', '#fbba00', '#ec6608', '#e30613' )[ min( 6, (int) array_search( $c, $l, true ) ) ]; $w = 26 + 13 * strlen( $c ); $st = 11 + 6 * ( strlen( $l[0] ) - 1 ); $f = 'font-family="Calibri,Carlito,Arial,sans-serif" font-weight="700"'; $t = $st + $w + 13;
	return "<svg viewBox=\"0 0 $t 34\" width=\"$t\" height=\"34\" aria-hidden=\"true\" focusable=\"false\"><rect x=\".5\" y=\".5\" width=\"$st\" height=\"33\" fill=\"#fff\" stroke=\"#000\"/><g fill=\"#000\" $f font-size=\"11\" text-anchor=\"middle\"><text x=\"" . ( $st / 2 + .5 ) . '" y="11">' . $l[0] . '</text><text x="' . ( $st / 2 + .5 ) . '" y="31">' . end( $l ) . '</text></g><path d="M' . ( $st / 2 + .5 ) . ' 21v-7m-2.500 2.500l2.500-2.500 2.500 2.500" fill="none" stroke="#000" stroke-width="1.200"/>'
		. '<path d="M' . ( $st + .5 ) . " .8h{$w}l12 16.200-12 16.200h-{$w}z\" fill=\"$cul\" stroke=\"#000\" stroke-width=\"1.200\"/><text x=\"" . ( $st + $w / 2 + 3 ) . "\" y=\"25.500\" $f font-size=\"24\" text-anchor=\"middle\" fill=\"#fff\" stroke=\"#000\" stroke-width=\"2\" paint-order=\"stroke\">$c</text></svg>";
}
/** Sageata cu linkul spre eticheta si, pe pagina produsului, fisa lui. */
function mro_energie_html( WC_Product $p, bool $cu_fisa = true ): string {
	$e = mro_energie( $p ); if ( ! $e ) { return ''; } $l = mro_energie_scari()[ $e[1] ]; $n = "Clasa energetică {$e[0]}, pe o scară de la {$l[0]} la " . end( $l ) . '.'; $u = $e[2] ?: $e[4]; $svg = mro_energie_svg( $e[0], $e[1] );
	$h = $u ? '<a class="mro-energie__sageata" href="' . esc_url( $u ) . '" target="_blank" rel="noopener"' . ( $e[2] ? ' data-mro-eticheta="' . esc_url( $e[2] ) . '"' : '' ) . ' aria-label="' . esc_attr( "$n Vezi eticheta." ) . "\">$svg</a>" : '<span class="mro-energie__sageata" role="img" aria-label="' . esc_attr( $n ) . "\">$svg</span>";
	return '<div class="mro-energie">' . $h . ( $cu_fisa && $e[3] ? '<a href="' . esc_url( $e[3] ) . '" target="_blank" rel="noopener">Fișa cu informații despre produs</a>' : '' ) . '</div>';
}
function mro_electrice_html( WC_Product $p ): string { return mro_energie_html( $p ) . mro_timbru_html( $p ); }

function mro_electrice_lipsa( WC_Product $p ): array {
	$n = array(); $c = mro_camp( $p, '_mro_energie' ); $copii = $p->is_type( 'variable' ) ? array_filter( array_map( 'wc_get_product', $p->get_children() ) ) : array( $p );
	if ( array_filter( $copii, fn( $v ) => null === mro_timbru( $v ) ) ) { $n[] = 'timbrul verde (scrie 0 dacă nu are)'; } if ( ! $c ) { return $n; } $e = mro_energie( $p );
	if ( ! $e ) { $n[] = 'scara potrivită pentru clasa ' . $c; } elseif ( ! $e[2] && ! $e[4] ) { $n[] = 'eticheta energetică (poza sau numărul EPREL)'; } if ( $e && ! $e[3] ) { $n[] = 'fișa produsului (numărul EPREL)'; } return $n;
}
/** Are cosul sau comanda vreun aparat electric? Atunci clientul poate preda unul vechi. */
function mro_electrice_in( iterable $randuri ): bool { foreach ( $randuri as $i ) { $p = is_array( $i ) ? $i['data'] : $i->get_product(); if ( $p && mro_fisa_tine( 'electrice', $p ) ) { return true; } } return false; }
