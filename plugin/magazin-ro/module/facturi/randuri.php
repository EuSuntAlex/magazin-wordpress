<?php
/**
 * Ce scrie pe factura. Sumele sunt in bani, cu TVA inclus. Regula de baza: randurile dau exact totalul comenzii (sau suma rambursata), altfel
 * documentul nu pleaca. Un rand: nume, cod, cant (cu minus la storno), pret (bani, pe bucata), cota (null = firma neplatitoare de TVA), serviciu.
 */
defined( 'ABSPATH' ) || exit;
if ( function_exists( 'mro_factura_bani' ) ) { return; }

function mro_factura_bani( $lei ): int { return (int) round( (float) $lei * 100 ); }
function mro_factura_lei( int $bani ): string { return number_format( $bani / 100, 2, ',', '.' ) . ' lei'; }
function mro_factura_data( string $zi ): string { return implode( '.', array_reverse( explode( '-', $zi ) ) ); }
function mro_factura_suma( array $randuri ): int { return (int) array_sum( array_map( fn( $r ) => $r['cant'] * $r['pret'], $randuri ) ); }
/** Suma pe fiecare cota de TVA: ['21' => bani]. „fara” = firma neplatitoare. */
function mro_factura_pe_cote( array $randuri ): array { $c = array(); foreach ( $randuri as $r ) { $k = null === $r['cota'] ? 'fara' : (string) $r['cota']; $c[ $k ] = ( $c[ $k ] ?? 0 ) + $r['cant'] * $r['pret']; } return $c; }

/** Pret × cantitate trebuie sa dea exact suma: 100,00 lei la 3 bucati devine 2 × 33,33 si 1 × 33,34. Minusul sta la cantitate, nu la pret: asa cere e-Factura. */
function mro_factura_bucati( array $r, int $suma, float $cant ): array {
	$s = abs( $suma ); $semn = $suma < 0 ? -1 : 1; $q = abs( $cant ); if ( ! $s ) { return array(); }
	if ( $q < 1 || floor( $q ) !== $q || $q > $s ) { if ( $q && 1.0 !== $q ) { $r['nume'] .= ' (' . wc_format_localized_decimal( $q ) . ' buc.)'; } $q = 1; }
	$q = (int) $q; $p = intdiv( $s, $q ); $rest = $s % $q; $l = array( array( 'cant' => $semn * ( $q - $rest ), 'pret' => $p ) + $r );
	if ( $rest ) { $l[] = array( 'cant' => $semn * $rest, 'pret' => $p + 1 ) + $r; }
	return $l;
}

/** Numele cotei de 0% a unui rand, cum e scris in contul de facturare: al randului, cel din setari sau cel al garantiei SGR. */
function mro_factura_cota_zero( array $r ): string { return trim( (string) ( ( $r['tva_nume'] ?? '' ) ?: ( mro_set( 'facturi', 'tva_zero' ) ?: apply_filters( 'mro_factura_cota_zero', '' ) ) ) ); }

/** Cotele din comanda: [id-ul cotei => procentul]. null = firma nu e platitoare de TVA, deci factura nu pomeneste TVA-ul. */
function mro_factura_cote( WC_Order $o ): ?array {
	if ( ! wc_tax_enabled() ) { return null; }
	$r = array(); foreach ( $o->get_items( 'tax' ) as $t ) { $p = $t->get_rate_percent(); $r[ (int) $t->get_rate_id() ] = (float) ( null === $p ? WC_Tax::get_rate_percent_value( $t->get_rate_id() ) : $p ); }
	return $r;
}

/** Un produs, transportul sau o taxa. La rambursari, cota se ia de la randul initial: poti da inapoi o suma si fara sa scrii TVA-ul ei. */
function mro_factura_articol( WC_Order_Item $i, ?array $cote, ?WC_Order_Item $initial = null ): array {
	$cota = null === $cote ? null : 0.0; foreach ( null === $cote ? array() : ( ( $initial ?? $i )->get_taxes()['total'] ?? array() ) as $id => $s ) { if ( (float) $s ) { $cota = max( $cota, $cote[ $id ] ?? 0.0 ); } }
	$prod = $i instanceof WC_Order_Item_Product; $p = $prod ? $i->get_product() : null; $n = trim( html_entity_decode( wp_strip_all_tags( $i->get_name() ), ENT_QUOTES, 'UTF-8' ) );
	// Fiecare rand are cod: in SmartBill, o firma care lucreaza cu coduri nu poate emite fara ele.
	if ( $prod ) { $cod = ( $p ? $p->get_sku() : '' ) ?: 'P' . ( $i->get_variation_id() ?: $i->get_product_id() ); } elseif ( $i instanceof WC_Order_Item_Shipping ) { $cod = 'TRANSPORT'; $n = "Transport: $n"; } else { $cod = strtoupper( substr( sanitize_title( $n ), 0, 30 ) ) ?: 'TAXA'; }
	// Alte functii pot completa randul: timbrul verde in nume; la garantia SGR, cate ambalaje sunt („fix” = pretul pe bucata nu se rotunjeste) si numele cotei ei.
	return apply_filters( 'mro_factura_articol', array( 'nume' => mb_substr( $n, 0, 200 ), 'cod' => $cod, 'cota' => $cota, 'serviciu' => ! $prod || ( $p && $p->is_virtual() ), 'suma' => mro_factura_bani( (float) $i->get_total() + (float) $i->get_total_tax() ), 'q' => $prod ? (float) $i->get_quantity() : 1.0 ), $i, $initial );
}

/** WooCommerce rotunjeste pe comanda, factura pe rand. Un ban sau doi in plus intra in randul cel mai mare; o diferenta mai mare inseamna ca lipseste ceva. */
function mro_factura_potriveste( array $x, int $tinta ) {
	$x = array_filter( $x, fn( $a ) => 0 !== $a['suma'] ); $are = (int) array_sum( array_column( $x, 'suma' ) ); $dif = $tinta - $are;
	if ( ! $x || abs( $dif ) > max( 2, count( $x ) ) ) { return new WP_Error( 'definitiv', 'Produsele și taxele dau ' . mro_factura_lei( $are ) . ', dar totalul comenzii e ' . mro_factura_lei( $tinta ) . '. Deschide comanda și apasă „Recalculează”.' ); }
	if ( $dif ) { $m = array_map( fn( $a ) => empty( $a['fix'] ) ? abs( $a['suma'] ) : 0, $x ); $x[ array_search( max( $m ), $m, true ) ]['suma'] += $dif; }
	$r = array(); foreach ( $x as $a ) { $s = $a['suma']; $q = $a['q']; unset( $a['suma'], $a['q'] ); $r = array_merge( $r, mro_factura_bucati( $a, $s, $q ) ); }
	return $r;
}

/** Randurile facturii: comanda, minus ce ai dat inapoi pana acum. */
function mro_factura_randuri( WC_Order $o, array $ramb ) {
	$cote = mro_factura_cote( $o ); $fel = array( 'line_item', 'shipping', 'fee' ); $x = array(); $doar_sume = 0; $tinta = mro_factura_bani( $o->get_total() );
	foreach ( $o->get_items( $fel ) as $id => $i ) { $x[ $id ] = mro_factura_articol( $i, $cote ); }
	foreach ( $ramb as $r ) {
		$s = 0; $n = 0; foreach ( $r->get_items( $fel ) as $i ) { $id = (int) $i->get_meta( '_refunded_item_id' ); if ( ! isset( $x[ $id ] ) ) { continue; } $a = mro_factura_articol( $i, $cote, $o->get_item( $id ) ?: null ); $x[ $id ]['suma'] += $a['suma']; if ( $i instanceof WC_Order_Item_Product || ! empty( $a['fix'] ) ) { $x[ $id ]['q'] += $a['q']; } $s += $a['suma']; $n++; }
		$d = -mro_factura_bani( $r->get_amount() ) - $s; $tinta -= mro_factura_bani( $r->get_amount() ); if ( abs( $d ) > max( 2, $n ) ) { $doar_sume += $d; }
	}
	if ( $doar_sume ) { $p = array(); foreach ( array_filter( $x, fn( $a ) => empty( $a['fix'] ) ) ?: $x as $a ) { $k = null === $a['cota'] ? 'fara' : (string) $a['cota']; $p[ $k ] = ( $p[ $k ] ?? 0 ) + $a['suma']; } foreach ( mro_imparte( $doar_sume, $p ) as $k => $s ) { $x[] = array( 'nume' => 'Reducere', 'cod' => 'REDUCERE', 'cota' => 'fara' === $k ? null : (float) $k, 'serviciu' => true, 'suma' => $s, 'q' => 1.0 ); } }
	return mro_factura_potriveste( $x, $tinta );
}

/** Un singur rand pe fiecare cota, dupa cat a mai ramas pe factura. */
function mro_factura_randuri_suma( int $suma, array $rest, string $nume ): array {
	$r = array(); foreach ( mro_imparte( $suma, $rest ) as $k => $s ) { $r = array_merge( $r, mro_factura_bucati( array( 'nume' => $nume, 'cod' => 'STORNO', 'cota' => 'fara' === $k ? null : (float) $k, 'serviciu' => true ), $s, 1 ) ); } return $r;
}

/** Randurile stornoului: produsele rambursate sau, daca ai dat inapoi doar o suma, suma impartita pe cotele facturii. */
function mro_factura_randuri_storno( WC_Order $o, WC_Order_Refund $r, array $rest, string $nume ): array {
	$cote = mro_factura_cote( $o ); $suma = -min( mro_factura_bani( $r->get_amount() ), array_sum( $rest ) ); $x = array();
	foreach ( $r->get_items( array( 'line_item', 'shipping', 'fee' ) ) as $i ) { $a = mro_factura_articol( $i, $cote, $o->get_item( (int) $i->get_meta( '_refunded_item_id' ) ) ?: null ); if ( ! $a['q'] ) { $a['nume'] = 'Reducere: ' . $a['nume']; } $x[] = $a; }
	$l = $x ? mro_factura_potriveste( $x, $suma ) : null;
	// Ultimul storno inchide factura pe fiecare cota, nu doar pe total.
	if ( ! is_array( $l ) || ( -$suma === array_sum( $rest ) && array_map( fn( $v ) => -$v, $rest ) != mro_factura_pe_cote( $l ) ) ) { $l = mro_factura_randuri_suma( $suma, $rest, $nume ); } // phpcs:ignore
	return $l;
}

/** Sectorul din Bucuresti, cum il cere e-Factura la localitate („Sector 1”–„Sector 6”): din localitate, din adresa sau din codul postal (01…06). „S3” se intelege doar la localitate; in adresa poate fi un bloc. */
function mro_factura_sector( string $oras, string $cod = '', string $adresa = '' ): string {
	$s = mro_sector( $oras, $cod, $adresa ); return $s ? "Sector $s" : '';
}

/** Pe cine e factura. WP_Error daca datele nu ajung pentru o factura buna. */
function mro_factura_client( WC_Order $o ) {
	$pj = 'pj' === $o->get_meta( '_billing_tip' ); $cui = $pj ? strtoupper( preg_replace( '/\s+/', '', (string) $o->get_meta( '_billing_cui' ) ) ) : ''; $nume = trim( $pj ? $o->get_billing_company() : $o->get_formatted_billing_full_name() );
	$tara = $o->get_billing_country() ?: 'RO'; $tari = WC()->countries->get_countries(); if ( $pj && 'RO' !== $tara ) { return new WP_Error( 'definitiv', 'Firma e din altă țară (' . ( $tari[ $tara ] ?? $tara ) . '). Factura se face de mână: TVA-ul depinde de codul ei, verificat în VIES.' ); }
	if ( $pj && ( ! mro_cui_valid( $cui ) || ! $nume ) ) { return new WP_Error( 'definitiv', 'Comanda e pe firmă, dar lipsește denumirea sau CUI-ul ei.' ); } if ( ! $nume ) { return new WP_Error( 'definitiv', 'Comanda nu are numele clientului.' ); }
	$judet = remove_accents( html_entity_decode( WC()->countries->get_states( $tara )[ $o->get_billing_state() ] ?? $o->get_billing_state(), ENT_QUOTES, 'UTF-8' ) ); $oras = $o->get_billing_city(); $adresa = trim( $o->get_billing_address_1() . ' ' . $o->get_billing_address_2() );
	if ( 'RO' === $tara && 'B' === $o->get_billing_state() ) { $oras = mro_factura_sector( $oras, $o->get_billing_postcode(), $adresa ); if ( ! $oras ) { return new WP_Error( 'definitiv', 'Adresa e în București, dar nu spune sectorul, iar e-Factura îl cere. Scrie în comandă, la localitate, de exemplu „Sector 3”, și salvează.' ); } }
	return array( 'nume' => $nume, 'cui' => $cui, 'tva' => str_starts_with( $cui, 'RO' ), 'reg' => $pj ? (string) $o->get_meta( '_billing_reg_com' ) : '', 'adresa' => $adresa, 'oras' => $oras, 'judet' => $judet, 'tara' => remove_accents( html_entity_decode( $tari[ $tara ] ?? $tara, ENT_QUOTES, 'UTF-8' ) ), 'email' => $o->get_billing_email(), 'telefon' => $o->get_billing_phone() );
}
