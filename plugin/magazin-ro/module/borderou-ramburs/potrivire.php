<?php
/**
 * Borderoul de ramburs: citirea fisierului si potrivirea lui cu comenzile. Fiecare curier are alt tabel, deci coloanele se recunosc intai dupa continut (AWB-urile
 * si sumele din magazin) si abia apoi dupa nume. Sumele sunt in bani.
 *
 * Pe comanda raman: _mro_ramburs_primit (suma), _mro_ramburs_data (ziua), _mro_ramburs_borderou (din ce borderou), _mro_ramburs_awb si, cand e ceva de lamurit,
 * _mro_ramburs_dif: alta (alta suma), card (era platita altfel), refuzata (era intoarsa).
 */
defined( 'ABSPATH' ) || exit;
if ( function_exists( 'mro_borderou_awb' ) ) { return; }

/** AWB-ul cum se compara: litere mari si cifre, fara zerourile din fata, pe care Excel le pierde. Gol daca nu arata a AWB. */
function mro_borderou_awb( $v ): string { $a = ltrim( strtoupper( (string) preg_replace( '/[^A-Za-z0-9]+/', '', mro_foaie_text( $v ) ) ), '0' ); return preg_match( '/^(?=.*\d{4})[A-Z0-9]{7,30}$/', $a ) ? $a : ''; }
function mro_borderou_lei( int $b ): string { return mro_suma( $b ) . ' ' . mro_moneda(); }
/** Ziua dintr-o celula, ca 2026-12-01. Gol daca nu e o data sau e una din viitor. */
function mro_borderou_ziua( $v ): string {
	if ( is_int( $v ) && $v > 40000 && $v < 60000 ) { $v = gmdate( 'Y-m-d', ( $v - 25569 ) * DAY_IN_SECONDS ); } $t = trim( mro_foaie_text( $v ) ); // ziua tinuta ca numar simplu
	if ( preg_match( '/^(20\d\d)[-.\/](\d{1,2})[-.\/](\d{1,2})(?!\d)/', $t, $m ) ) { list( , $a, $l, $z ) = $m; } elseif ( preg_match( '/^(\d{1,2})[-.\/](\d{1,2})[-.\/](20\d\d|\d\d)(?!\d)/', $t, $m ) ) { list( , $z, $l, $a ) = $m; $a = 2 === strlen( $a ) ? "20$a" : $a; if ( $l > 12 ) { list( $l, $z ) = array( $z, $l ); } } else { return ''; }
	$d = checkdate( (int) $l, (int) $z, (int) $a ) ? sprintf( '%04d-%02d-%02d', $a, $l, $z ) : ''; return $d > wp_date( 'Y-m-d' ) ? '' : $d;
}

/** Ce e intr-o coloana, dupa numele ei: [awb, suma, data sau comanda; cat de sigur]. „Data virament” e ziua banilor mai degraba decat „Data AWB”. */
function mro_borderou_ce( string $a ): array {
	$t = ' ' . trim( (string) preg_replace( '/[^a-z0-9]+/', ' ', strtolower( remove_accents( (string) preg_replace( '/(?<=[a-z])(?=[A-Z])/', ' ', $a ) ) ) ) ) . ' '; $e = fn( string $r ) => 1 === preg_match( "/ (?:$r) /", $t );
	if ( $e( 'data|date|ziua|zi' ) ) { return array( 'data', $e( 'vira\w*|transfer\w*|plat\w*|op|ordin\w*|decont\w*|banc\w*|bank|payment|payout' ) ? 5 : ( $e( 'incas\w*|colect\w*|collect\w*' ) ? 4 : ( $e( 'livr\w*|deliver\w*' ) ? 3 : ( $e( 'awb|expedi\w*|comanda|comenzii|crear\w*|emiter\w*|ridic\w*|prelu\w*|pickup|order' ) ? 1 : 2 ) ) ) ); }
	if ( $e( 'awb|awb ?uri|colet|coletului|expediti\w*|parcel|shipment|tracking|barcode|cod (?:de )?bare' ) && ! $e( 'retur\w*|return\w*|ramburs\w*|reimbursement|cost|tip|type|status|stare|greutate|weight|taxa|tarif|valoare|suma' ) ) { return array( 'awb', $e( 'awb' ) ? 5 : 3 ); }
	if ( $e( 'comanda|comenzii|order|referint\w*|reference|ref' ) && ! $e( 'valoare|suma|status|stare' ) ) { return array( 'comanda', 4 ); } if ( $e( 'observati\w*|continut|content|nota|mentiuni' ) ) { return array( 'comanda', 1 ); }
	if ( $e( 'cost\w*|taxa|taxe|tarif|comision|transport|declarat\w*|asigur\w*|insur\w*|tva|vat|fee|moneda|currency|tip|type|nr|numar|status|stare|awb' ) ) { return array( '', 0 ); }
	$r = $e( 'ramburs\w*|cash on delivery|cod (?:amount|value)|(?:amount|valoare|suma) cod' ); $s = $e( 'suma|sume|valoare|amount|incasat\w*|colectat\w*|collected|virat\w*' ); return $r || $s ? array( 'suma', $r && $s ? 5 : ( $r || $e( 'incasat\w*|colectat\w*|collected|virat\w*' ) ? 4 : 3 ) ) : array( '', 0 );
}
/** Randul cu numele coloanelor, printre primele: macar doua recunoscute si niciun numar pe el. 0 daca tabelul incepe direct cu coletele. */
function mro_borderou_cap( array $primele ): int {
	$cap = 0; $max = 1; foreach ( $primele as $nr => $x ) { if ( array_filter( $x, fn( $v ) => is_int( $v ) || is_float( $v ) || mro_borderou_awb( $v ) ) ) { continue; } $n = count( array_unique( array_filter( array_map( fn( $v ) => mb_strlen( (string) $v ) < 60 ? mro_borderou_ce( (string) $v )[0] : '', $x ) ) ) ); if ( $n > $max ) { $max = $n; $cap = $nr; } } return $cap;
}

/** Comenzile cu AWB-urile astea: [AWB => [id-uri]]. Doua comenzi trimise in acelasi colet au acelasi AWB. */
function mro_borderou_cauta( array $awb ): array {
	global $wpdb; static $scrise = null; $r = array(); $caut = array(); foreach ( $awb as $a ) { $caut[ $a ] = $a; } foreach ( $awb as $a ) { if ( preg_match( '/^(.{8,})0\d\d$/', $a, $m ) && ! isset( $caut[ $m[1] ] ) ) { $caut[ $m[1] ] = $a; } } // numarul coletului: AWB-ul si inca trei cifre
	$pune = function ( $gasit, $id ) use ( &$r, $caut ) { $a = $caut[ mro_borderou_awb( $gasit ) ] ?? ''; if ( $a && ! in_array( (int) $id, $r[ $a ] ?? array(), true ) ) { $r[ $a ][] = (int) $id; } };
	$t = \Automattic\WooCommerce\Utilities\OrderUtil::get_table_for_order_meta(); $k = \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled() ? 'order_id' : 'post_id'; $s = "{$wpdb->prefix}sameday_awb"; static $sameday = null; $sameday ??= $s === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $s ) ) );
	foreach ( array_chunk( array_map( 'strval', array_keys( $caut ) ), 300 ) as $l ) {
		$in = $wpdb->prepare( implode( ',', array_fill( 0, count( $l ), '%s' ) ), $l ); // phpcs:ignore
		foreach ( $wpdb->get_results( "SELECT $k AS id, meta_value AS a FROM $t WHERE meta_key IN ('_mro_awb','_mro_ramburs_awb') AND meta_value IN ($in)" ) as $x ) { $pune( $x->a, $x->id ); } if ( $sameday ) { foreach ( $wpdb->get_results( "SELECT order_id AS id, awb_number AS a FROM $s WHERE awb_number IN ($in)" ) as $x ) { $pune( $x->a, $x->id ); } } // phpcs:ignore
		foreach ( apply_filters( 'mro_awb_cauta', array(), $l ) as $id => $a ) { $pune( $a, $id ); }
	}
	$scrise ??= $wpdb->get_results( "SELECT $k AS id, meta_value AS a FROM $t WHERE meta_key='_mro_awb' AND meta_value REGEXP '[^A-Za-z0-9]|^0'" ); foreach ( $scrise as $x ) { $pune( $x->a, $x->id ); } return $r; // phpcs:ignore — scrise de om cu spatii, puncte sau zero in fata
}

/** Ce suma trebuia sa ia curierul, in bani, urmata de celelalte sume care se explica: totalul, mai putin ce ai dat inapoi pana atunci. */
function mro_borderou_sume( WC_Order $o ): array {
	$t = $a = (int) round( 100 * (float) $o->get_total() ); $l = array( $t ); $livrata = $o->get_date_completed()?->getTimestamp() ?? PHP_INT_MAX; $ret = $o->get_refunds(); usort( $ret, fn( $x, $y ) => $x->get_date_created() <=> $y->get_date_created() );
	foreach ( $ret as $r ) { $t -= (int) round( 100 * (float) $r->get_amount() ); if ( $t > 0 ) { $l[] = $t; } if ( $r->get_date_created()?->getTimestamp() < $livrata ) { $a = max( 0, $t ); } } return array_values( array_unique( array_merge( array( $a ), $l ) ) );
}
/** AWB-ul comenzii, pentru afisat. */
function mro_borderou_awb_al( WC_Order $o ): string { return (string) $o->get_meta( '_mro_awb' ) ?: (string) $o->get_meta( '_mro_ramburs_awb' ) ?: ( function_exists( 'mro_awb_al' ) ? (string) mro_awb_al( $o )[0] : '' ); }

/** In ce coloane sunt AWB-ul, suma, ziua si numarul comenzii: [rol => indexul]. $randuri: primele, fara capul de tabel. */
function mro_borderou_coloane( array $randuri, array $antet ): array {
	$lat = $randuri ? max( array_map( 'count', $randuri ) ) : 0; $nume = array(); foreach ( $antet as $i => $v ) { $nume[ $i ] = mro_borderou_ce( (string) $v ); } $scor = fn( int $i, string $rol ) => $rol === ( $nume[ $i ][0] ?? '' ) ? $nume[ $i ][1] : 0; $col = array();
	$alege = function ( string $rol, array $puncte ) use ( &$col, $scor ) { $max = array( 0, 0 ); foreach ( $puncte as $i => $n ) { $x = array( $n, $scor( $i, $rol ) ); if ( ! in_array( $i, $col, true ) && $x > $max ) { $max = $x; $col[ $rol ] = $i; } } };
	$toate = array(); foreach ( $randuri as $r ) { foreach ( $r as $v ) { $a = mro_borderou_awb( $v ); if ( $a ) { $toate[ $a ] = $a; } } } $ids = mro_borderou_cauta( $toate ); $gol = array_fill( 0, max( 1, $lat ), 0 );
	$p = $gol; foreach ( $randuri as $r ) { foreach ( $r as $i => $v ) { $a = mro_borderou_awb( $v ); if ( $a && isset( $ids[ $a ] ) ) { ++$p[ $i ]; } } } $alege( 'awb', $p );
	$p = $gol; if ( isset( $col['awb'] ) ) { $zec = array(); foreach ( $randuri as $r ) { $o = wc_get_order( $ids[ mro_borderou_awb( $r[ $col['awb'] ] ?? '' ) ][0] ?? 0 ); if ( ! $o instanceof WC_Order ) { continue; } $s = mro_borderou_sume( $o ); foreach ( $r as $i => $v ) { $zec[ $i ] ??= mro_numar_zecimala( array_column( $randuri, $i ) ); $n = mro_numar( $v, $zec[ $i ] ); if ( null !== $n && in_array( (int) round( 100 * $n ), $s, true ) ) { ++$p[ $i ]; } } } } $alege( 'suma', $p );
	$p = array(); for ( $i = 0; $i < $lat; $i++ ) { if ( array_filter( $randuri, fn( $r ) => ! is_int( $r[ $i ] ?? '' ) && mro_borderou_ziua( $r[ $i ] ?? '' ) ) ) { $p[ $i ] = 0; } } if ( 1 === count( $p ) ) { $p[ array_key_first( $p ) ] = 1; } $alege( 'data', $p ); $alege( 'comanda', $gol ); return $col;
}

/** Coletele din fisier, cate unul pe AWB: [awb => [rand, sume, ziua, textul cu numarul comenzii]]. Randurile fara AWB (titluri, totaluri) si cele fara bani se sar. */
function mro_borderou_citeste( string $f, string $foaie, int $cap, array $col ): array {
	$l = $texte = $r = array(); foreach ( mro_foaie_randuri( $f, $foaie ) as $nr => $x ) { $a = $nr > $cap ? mro_borderou_awb( $x[ $col['awb'] ] ?? '' ) : ''; if ( ! $a || count( $l ) >= 20000 ) { continue; } $s = $x[ $col['suma'] ] ?? ''; if ( is_string( $s ) ) { $texte[] = $s; } $l[] = array( $a, $nr, $s, isset( $col['data'] ) ? mro_borderou_ziua( $x[ $col['data'] ] ?? '' ) : '', isset( $col['comanda'] ) ? mro_foaie_text( $x[ $col['comanda'] ] ?? '' ) : '' ); }
	$zec = mro_numar_zecimala( $texte ); foreach ( $l as list( $a, $nr, $s, $zi, $t ) ) { $n = (int) round( 100 * (float) mro_numar( $s, $zec ) ); if ( ! $n ) { continue; } $r[ $a ] ??= array( 'rand' => $nr, 'sume' => array(), 'zi' => '', 'text' => $t ); $r[ $a ]['sume'][] = $n; $r[ $a ]['zi'] = max( $r[ $a ]['zi'], $zi ); } return $r;
}

/** Comanda al carei numar apare in text („Comanda 1234”), daca e una cu plata la livrare, fara bani inca, si suma e chiar a ei. */
function mro_borderou_dupa_numar( string $text, int $suma ): array {
	preg_match_all( '/(?<!\d)\d{1,9}(?!\d)/', $text, $m ); foreach ( array_slice( $m[0], 0, 5 ) as $n ) { $o = wc_get_order( (int) $n ); if ( $o instanceof WC_Order && (string) $o->get_order_number() === ltrim( $n, '0' ) && 'cod' === $o->get_payment_method() && ! $o->get_meta( '_mro_ramburs_data' ) && in_array( $suma, mro_borderou_sume( $o ), true ) ) { return array( $o->get_id() ); } } return array();
}

/**
 * Fiecare colet cu comenzile lui si cu ce se scrie: [awb, rand, zi, suma, fel, id-uri, asteptat, parti => [id => bani], era]. $fel: bun; deja (scris inainte, la fel);
 * alta, card, refuzata (se scriu, dar raman de lamurit); dublu (a mai venit, cu alta suma); necunoscut.
 */
function mro_borderou_potriveste( array $colete ): array {
	$ids = mro_borderou_cauta( array_map( 'strval', array_keys( $colete ) ) ); $l = array();
	foreach ( $colete as $awb => $c ) {
		$awb = (string) $awb; $suma = array_sum( $c['sume'] ); $lista = $ids[ $awb ] ?? mro_borderou_dupa_numar( $c['text'], $suma ); $o = array_values( array_filter( array_map( 'wc_get_order', $lista ), fn( $x ) => $x instanceof WC_Order && 'trash' !== $x->get_status() ) );
		$x = array( 'awb' => $awb, 'rand' => $c['rand'], 'zi' => $c['zi'], 'suma' => $suma, 'fel' => 'necunoscut', 'ids' => array_map( fn( $y ) => $y->get_id(), $o ), 'asteptat' => 0, 'parti' => array(), 'era' => 0 ); if ( ! $o ) { $l[] = $x; continue; }
		$sume = 1 === count( $o ) ? mro_borderou_sume( $o[0] ) : array( array_sum( array_map( fn( $y ) => mro_borderou_sume( $y )[0], $o ) ) ); $x['asteptat'] = $sume[0]; $x['era'] = (int) array_sum( array_map( fn( $y ) => (int) $y->get_meta( '_mro_ramburs_primit' ), $o ) );
		foreach ( $c['sume'] as $s ) { if ( count( $c['sume'] ) > 1 && in_array( $s, $sume, true ) ) { $x['suma'] = $suma = $s; break; } } // acelasi colet pe doua randuri, cu toata suma pe fiecare
		if ( ! array_filter( $o, fn( $y ) => 'cod' === $y->get_payment_method() ) ) { $x['fel'] = 'card'; $x['asteptat'] = 0; } elseif ( ! array_filter( $o, fn( $y ) => ! $y->has_status( array( 'cancelled', 'refuzata', 'returnata', 'failed' ) ) || $y->get_date_paid() ) ) { $x['fel'] = 'refuzata'; $x['asteptat'] = 0; } else { $x['fel'] = in_array( $suma, $sume, true ) ? 'bun' : 'alta'; }
		if ( $x['era'] ) { if ( $x['era'] === $suma ) { $x['fel'] = 'deja'; } elseif ( in_array( $x['era'] + $suma, $sume, true ) && 'card' !== $x['fel'] ) { $x['suma'] = $suma = $x['era'] + $suma; $x['fel'] = 'bun'; } elseif ( 'bun' !== $x['fel'] ) { $x['fel'] = 'dublu'; } }
		$rest = $suma; foreach ( $o as $i => $y ) { $p = $i === count( $o ) - 1 ? $rest : min( $rest, mro_borderou_sume( $y )[0] ); $x['parti'][ $y->get_id() ] = $p; $rest -= $p; } $l[] = $x;
	}
	return $l;
}
/** Se scrie ceva din randul asta? */
function mro_borderou_se_scrie( array $x ): bool { return in_array( $x['fel'], array( 'bun', 'alta', 'card', 'refuzata' ), true ); }
/** Comenzile din borderou care nu sunt inca Finalizate: banii au venit, deci coletul a ajuns. */
function mro_borderou_nefinalizate( array $l ): array { $r = array(); foreach ( $l as $x ) { if ( in_array( $x['fel'], array( 'bun', 'alta', 'deja' ), true ) ) { foreach ( $x['ids'] as $id ) { $o = wc_get_order( $id ); if ( $o && $o->has_status( array( 'processing', 'expediata' ) ) ) { $r[] = $id; } } } } return $r; }
