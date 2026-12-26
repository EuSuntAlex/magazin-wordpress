<?php
/** Raportul lunar pentru contabil: randurile, totalurile si foile Excel. Vanzarile si retururile, pe cote de TVA, vin din nucleu/vanzari.php; sumele sunt in bani. */
defined( 'ABSPATH' ) || exit;
if ( function_exists( 'mro_contabil_luna' ) ) { return; }

function mro_contabil_facturi( WC_Order $o ): array { return function_exists( 'mro_factura_documente' ) ? mro_factura_documente( $o ) : array(); }
/** Magazinul face singur facturile? Atunci raportul porneste de la data lor. */
function mro_contabil_cu_facturi(): bool { return function_exists( 'mro_facturi_serviciu' ) && mro_activ( 'facturi' ) && mro_facturi_serviciu(); }

/** Facturile si stornourile comenzii: [documentul, cotele]. TVA-ul e cel din comanda, cat timp sumele se potrivesc cu ce scrie pe document. */
function mro_contabil_din_facturi( WC_Order $o ): array {
	$l = array(); $ad = array(); $parti = mro_vanzare_documente( $o );
	foreach ( mro_contabil_facturi( $o ) as $d ) {
		$scris = array(); foreach ( $d['cote'] as $c => $s ) { $scris[ 'fara' === $c ? 0 : $c ] = (int) $s; } $scris = array_filter( $scris ); $c = array(); foreach ( $parti as $x ) { if ( 'vanzare' === $x[0] ? 'factura' === $d['fel'] : in_array( $x[1], array_map( 'intval', (array) $d['ramb'] ), true ) ) { $c = mro_cote_aduna( $c, $x[3] ); } }
		if ( $scris != array_filter( mro_cote_brut( $c ) ) ) { // phpcs:ignore
			if ( ! array_filter( mro_cote_brut( mro_cote_aduna( $ad, array_map( fn( $s ) => array( $s, 0 ), $scris ) ) ) ) ) { $c = mro_cote_aduna( array(), $ad, -1 ); } // stornoul care inchide factura
			else { $c = array(); foreach ( $scris as $k => $s ) { $t = (int) round( $s * $k / ( 100 + $k ) ); $c[ $k ] = array( $s - $t, $t ); } }
		}
		$ad = mro_cote_aduna( $ad, $c ); $l[] = array( $d, $c );
	}
	return $l;
}

/** Ce se vede pe fiecare rand al comenzii, indiferent de document. */
function mro_contabil_comanda( WC_Order $o ): array {
	$pj = 'pj' === $o->get_meta( '_billing_tip' ); $m = $o->get_payment_method();
	return array( 'id' => $o->get_id(), 'nr' => $o->get_order_number(), 'client' => trim( $pj && $o->get_billing_company() ? $o->get_billing_company() : $o->get_formatted_billing_full_name() ), 'cui' => $pj ? strtoupper( preg_replace( '/\s+/', '', (string) $o->get_meta( '_billing_cui' ) ) ) : '', 'tara' => $o->get_billing_country() ?: 'RO',
		'plata' => array( 'cod' => 'Ramburs', 'bacs' => 'Transfer bancar' )[ $m ] ?? ( wp_strip_all_tags( $o->get_payment_method_title() ) ?: ( (float) $o->get_total() ? 'Altfel' : 'Nimic de plătit' ) ), 'incasata' => $o->get_date_paid()?->date( 'Y-m-d' ) ?? '', 'livrata' => $o->has_status( array( 'completed', 'refunded' ) ) ? ( $o->get_date_completed()?->date( 'Y-m-d' ) ?? '' ) : '', 'curier' => 'cod' === $m ? (string) $o->get_meta( '_mro_ramburs_data' ) : '' );
}

/** Raportul unei luni („2026-11”): randurile, in ordinea zilelor, comenzile incasate fara factura si cele la care TVA-ul nu se potriveste cu baza. */
function mro_contabil_luna( string $luna, string $dupa ): array {
	$l = $fara = $stramb = array(); $cu = mro_contabil_cu_facturi();
	$pune = function ( WC_Order $o, string $zi, string $fel, string $factura, array $cote, bool $schimb ) use ( &$l, &$stramb ) {
		$n = 2 + count( $o->get_items( array( 'line_item', 'shipping', 'fee' ) ) ); foreach ( $cote as $c => $x ) { if ( abs( $x[0] * $c / 100 - $x[1] ) > $n ) { $stramb[ $o->get_id() ] = $o->get_order_number(); } }
		$l[] = array( 'zi' => $zi, 'fel' => $fel, 'factura' => $factura, 'cote' => $cote, 'tva' => array_sum( array_column( $cote, 1 ) ), 'total' => array_sum( mro_cote_brut( $cote ) ) ) + ( $schimb ? array( 'plata' => 'Schimb' ) : array() ) + mro_contabil_comanda( $o ); // un produs dat la schimb nu scade din banii primiti
	};
	foreach ( mro_vanzari_luna( $luna ) as list( $o, $fel, $id, $zi, $cote ) ) {
		$f = mro_contabil_facturi( $o ); if ( $cu && 'vanzare' === $fel && ! $f && (float) $o->get_total() > (float) $o->get_total_refunded() ) { $fara[ $o->get_id() ] = $o->get_order_number(); } if ( 'factura' === $dupa || ! $cote ) { continue; }
		$f = array_filter( $f, fn( $x ) => 'retur' === $fel ? 'storno' === $x['fel'] && in_array( $id, array_map( 'intval', (array) $x['ramb'] ), true ) : 'factura' === $x['fel'] ); $pune( $o, $zi, 'retur' === $fel ? 'Retur' : 'Vânzare', implode( ', ', array_map( fn( $x ) => trim( "{$x['serie']} {$x['numar']}" ), $f ) ), $cote, 'retur' === $fel && mro_rambursare_schimb( $id ) );
	}
	foreach ( 'factura' === $dupa ? mro_comenzi_cauta( array( 'meta_query' => array( array( 'key' => '_mro_facturi', 'value' => "\"$luna-", 'compare' => 'LIKE' ) ) ) ) : array() as $o ) { // phpcs:ignore — luna sta scrisa in lista de documente a comenzii
		foreach ( mro_contabil_din_facturi( $o ) as list( $d, $c ) ) { if ( str_starts_with( $d['data'], "$luna-" ) ) { $pune( $o, $d['data'], 'storno' === $d['fel'] ? 'Storno' : 'Factură', trim( "{$d['serie']} {$d['numar']}" ), $c, 'storno' === $d['fel'] && 1 === count( (array) $d['ramb'] ) && mro_rambursare_schimb( (int) current( (array) $d['ramb'] ) ) ); } }
	}
	usort( $l, fn( $a, $b ) => array( $a['zi'], $a['id'], $b['total'] ) <=> array( $b['zi'], $b['id'], $a['total'] ) ); return array( $l, $fara, $stramb );
}

/** Totalurile: pe cote [cota => [baza vanzari, TVA, baza retururi, TVA]], pe metode de plata [nume => [comenzi, incasat, dat inapoi]]. */
function mro_contabil_totaluri( array $randuri ): array {
	$c = $p = array(); foreach ( $randuri as $r ) {
		$i = in_array( $r['fel'], array( 'Retur', 'Storno' ), true ) ? 2 : 0; foreach ( $r['cote'] as $k => $x ) { $c[ $k ] ??= array( 0, 0, 0, 0 ); $c[ $k ][ $i ] += $x[0]; $c[ $k ][ $i + 1 ] += $x[1]; }
		$p[ $r['plata'] ] ??= array( 0, 0, 0 ); $p[ $r['plata'] ][0] += $i ? 0 : 1; $p[ $r['plata'] ][ $i ? 2 : 1 ] += $r['total'];
	}
	uksort( $c, fn( $a, $b ) => (float) $b <=> (float) $a ); uasort( $p, fn( $a, $b ) => $b[1] <=> $a[1] ); return array( $c, $p );
}

/** Foile fisierului Excel. O firma care nu plateste TVA primeste doar totalurile. */
function mro_contabil_foi( array $randuri, array $fara, array $stramb ): array {
	list( $cote, $plati ) = mro_contabil_totaluri( $randuri ); $lei = fn( int $b ) => $b / 100 + 0.0; $cu_tva = (bool) array_filter( array_keys( $cote ) ); $zi = fn( string $z ) => $z ? new DateTimeImmutable( $z ) : ''; $tari = (bool) array_filter( $randuri, fn( $r ) => 'RO' !== $r['tara'] ); $curier = (bool) array_filter( array_column( $randuri, 'curier' ) );
	$cap = array_merge( array( 'Data', 'Document', 'Comanda', 'Factura', 'Client', 'CUI' ), $tari ? array( 'Țara' ) : array(), array( 'Plata' ) ); if ( $cu_tva ) { foreach ( $cote as $c => $x ) { $cap = array_merge( $cap, (float) $c ? array( 'Bază ' . mro_contabil_nume( $c ), 'TVA ' . mro_contabil_nume( $c ) ) : array( 'Fără TVA' ) ); } $cap[] = 'Total TVA'; } $cap = array_merge( $cap, array( 'Total', 'Încasată', 'Livrată' ), $curier ? array( 'Bani primiți de la curier' ) : array() ); $l = array( $cap );
	foreach ( $randuri as $r ) {
		$x = array_merge( array( $zi( $r['zi'] ), $r['fel'], ctype_digit( (string) $r['nr'] ) ? (int) $r['nr'] : $r['nr'], $r['factura'], $r['client'], $r['cui'] ), $tari ? array( $r['tara'] ) : array(), array( $r['plata'] ) );
		if ( $cu_tva ) { foreach ( $cote as $c => $y ) { $v = $r['cote'][ $c ] ?? null; $x = array_merge( $x, (float) $c ? array( $v ? $lei( $v[0] ) : '', $v ? $lei( $v[1] ) : '' ) : array( $v ? $lei( $v[0] ) : '' ) ); } $x[] = $lei( $r['tva'] ); } $l[] = array_merge( $x, array( $lei( $r['total'] ), $zi( $r['incasata'] ), $zi( $r['livrata'] ) ), $curier ? array( $zi( $r['curier'] ) ) : array() );
	}
	$foi = array( 'Comenzi' => $l );
	if ( $cu_tva ) { $foi['TVA'] = array( array( 'Cota', 'Vânzări, fără TVA', 'TVA vânzări', 'Retururi, fără TVA', 'TVA retururi', 'TVA, după retururi', 'Total' ) ); foreach ( $cote + array( 'Total' => mro_contabil_total( $cote ) ) as $c => $x ) { $foi['TVA'][] = array_merge( array( 'Total' === $c ? $c : mro_contabil_nume( $c ) ), array_map( $lei, array_merge( $x, array( $x[1] + $x[3], array_sum( $x ) ) ) ) ); } }
	$foi['Plăți'] = array( array( 'Plata', 'Comenzi', 'Vândut', 'Dat înapoi', 'Rămâne' ) ); foreach ( $plati as $n => $x ) { $foi['Plăți'][] = array( (string) $n, $x[0], $lei( $x[1] ), $lei( $x[2] ), $lei( $x[1] + $x[2] ) ); }
	$v = array(); foreach ( $fara as $nr ) { $v[] = array( (string) $nr, 'E încasată, dar nu are factură' ); } foreach ( $stramb as $nr ) { $v[] = array( (string) $nr, 'TVA-ul din comandă nu se potrivește cu baza lui' ); } if ( $v ) { $foi['De verificat'] = array_merge( array( array( 'Comanda', 'De ce' ) ), $v ); }
	return $foi;
}
function mro_contabil_total( array $cote ): array { $t = array( 0, 0, 0, 0 ); foreach ( $cote as $x ) { foreach ( $x as $i => $v ) { $t[ $i ] += $v; } } return $t; }
/** „21%”, „5,5%”, „fără TVA”. */
function mro_contabil_nume( $c ): string { return (float) $c ? str_replace( '.', ',', (string) $c ) . '%' : 'Fără TVA'; }
