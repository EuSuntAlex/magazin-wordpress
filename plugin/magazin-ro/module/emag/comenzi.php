<?php
/**
 * Comenzile de pe eMAG, in lista magazinului. La 15 minute se iau cele noi si cele schimbate acolo; pe eMAG ramane adevarul despre produse, sume, plata si adresa,
 * iar in magazin se misca doar ce s-a schimbat la ei, ca starile puse de tine sa ramana. Pe comanda: _mro_emag_id e numarul ei de acolo, _mro_emag_loc platforma,
 * _mro_emag ce stiam ultima data (fara ea, comanda a ramas la jumatate si se face din nou), _mro_emag_problema ce ai de verificat. Fiecare rand isi stie perechea
 * de la eMAG din _mro_emag_linie: p… produs, v… voucher, s garantia SGR, l livrarea. Ce faci tu in magazin pleaca spre eMAG din raspuns.php.
 */
defined( 'ABSPATH' ) || exit;
if ( function_exists( 'mro_emag_comenzi' ) ) { return; }

/** Platforma pe care e contul. Numerele comenzilor sunt ale platformei, nu ale vanzatorului. */
function mro_emag_loc(): string { return (string) mro_set( 'emag', 'platforma' ) ?: 'emag'; }
/** Orele lor sunt ale Romaniei, oricare ar fi fusul magazinului. */
function mro_emag_ora( string $t ): int { $d = $t ? date_create_immutable( $t, new DateTimeZone( 'Europe/Bucharest' ) ) : false; return $d ? $d->getTimestamp() : 0; }
/** Cat timp magazinul lucreaza dupa eMAG, schimbarile facute aici nu pleaca inapoi spre ei. */
function mro_emag_lucreaza( ?bool $da = null ): bool { static $x = false; if ( null !== $da ) { $x = $da; } return $x; }

/** Comanda din magazin cu numarul de pe eMAG, si din cosul de gunoi. Una ramasa la jumatate, cand serverul s-a oprit, se sterge si se face din nou. */
function mro_emag_gaseste( int $nr ): ?WC_Order {
	$l = wc_get_orders( array( 'type' => 'shop_order', 'limit' => 5, 'status' => array_merge( array_keys( wc_get_order_statuses() ), array( 'trash' ) ), 'meta_query' => array( array( 'key' => '_mro_emag_id', 'value' => (string) $nr ) ) ) ); $l = array_filter( $l, fn( $o ) => mro_emag_loc() === $o->get_meta( '_mro_emag_loc' ) ); $r = null; // phpcs:ignore
	foreach ( $l as $o ) { if ( is_array( $o->get_meta( '_mro_emag' ) ) ) { $r ??= $o; } else { $o->delete( true ); } } return $r;
}
/** Comenzile sterse de tine definitiv nu se mai aduc. */
function mro_emag_stearsa( int $nr ): bool { return isset( ( (array) get_option( 'mro_emag_sterse', array() ) )[ mro_emag_loc() . $nr ] ); }
function mro_emag_nu_mai_aduce( string $cheie ): void { $l = array_filter( (array) get_option( 'mro_emag_sterse', array() ), fn( $t ) => $t > time() - 120 * DAY_IN_SECONDS ); $l[ $cheie ] = time(); update_option( 'mro_emag_sterse', $l, false ); }
/** Comenzile care nu au putut intra, fiindca ceva s-a stricat in magazin: [numarul => [de ce, de cand]]. */
function mro_emag_neintrate(): array { return (array) ( get_option( 'mro_emag_neintrate' ) ?: array() ); }
/** O comanda la care ceva se strica nu le tine pe loc pe cele de dupa ea. Una noua ramane neconfirmata pe eMAG si se incearca iar la fiecare citire; la una intrata deja, scrie pe ea ce nu a mers. */
function mro_emag_cu_grija( int $nr, callable $f ): bool {
	$e = MRO_Emag::incearca( "comanda $nr", $f ); $o = null; $l = mro_emag_neintrate(); $rest = array_diff_key( $l, array( $nr => 1 ) );
	if ( '' !== $e ) { MRO_Emag::incearca( "comanda $nr", function () use ( $nr, $e, &$o ) { $o = mro_emag_gaseste( $nr ); if ( $o ) { mro_emag_semnaleaza( $o, 'Ce s-a schimbat la comandă pe ' . MRO_Emag::nume() . " nu a putut ajunge aici: $e. Compar-o cu cea din contul de vânzător." ); } } ); } // aici se sterge si ce a ramas pe jumatate
	if ( '' !== $e && ! $o ) { $rest[ $nr ] = array( $e, $l[ $nr ][1] ?? time() ); } if ( $rest !== $l ) { update_option( 'mro_emag_neintrate', $rest, false ); } return '' === $e;
}

/* ---- Ce a trimis eMAG, pe intelesul magazinului ---- */

function mro_emag_judet( string $t ): string {
	$c = fn( $x ) => trim( (string) preg_replace( array( '/\b(?:judetul|judet|jud|municipiul|municipiu|mun)\b/', '/[^a-z0-9]+/' ), array( '', ' ' ), strtolower( remove_accents( html_entity_decode( (string) $x, ENT_QUOTES, 'UTF-8' ) ) ) ) ); $t = $c( $t ); if ( '' === $t ) { return ''; } if ( str_starts_with( $t, 'bucuresti' ) || str_starts_with( $t, 'sector' ) ) { return 'B'; }
	foreach ( WC()->countries->get_states( 'RO' ) as $k => $n ) { if ( $c( $n ) === $t || strtolower( $k ) === $t ) { return $k; } } return '';
}
/** Localitatea, scrisa ca in lista curierilor, cand se intelege care e. */
function mro_emag_oras( string $judet, string $oras, string $adresa, string $cod ): string {
	if ( function_exists( 'mro_loc_cauta' ) && $judet ) { $r = mro_loc_cauta( $judet, $oras, $adresa, $cod ); if ( isset( $r['nume'] ) ) { return $r['nume']; } } $s = 'B' === $judet ? mro_sector( $oras, $cod, $adresa ) : ''; return $s ? "Sectorul $s" : $oras;
}
/** Adresa din comanda lor: de facturare („billing”) sau de livrare („shipping”). La o persoana, „code” poate fi CNP-ul: nu se citeste. */
function mro_emag_adresa( array $c, string $fel ): array {
	$ia = fn( string $k ) => mro_text_scurt( (string) ( $c[ $k ] ?? '' ), 200 ); $firma = 1 === (int) ( $c['legal_entity'] ?? 0 ); $om = $ia( 'shipping' === $fel ? 'shipping_contact' : ( $firma ? 'name' : 'billing_name' ) ) ?: $ia( 'name' ); list( $p, $n ) = explode( ' ', $om, 2 ) + array( '', '' );
	$j = mro_emag_judet( $ia( "{$fel}_suburb" ) ); $cod = preg_match( '/^\d{6}$/', $ia( "{$fel}_postal_code" ) ) ? $ia( "{$fel}_postal_code" ) : ''; $str = $ia( "{$fel}_street" );
	return array( 'first_name' => $p, 'last_name' => $n, 'company' => $firma && 'billing' === $fel ? ( $ia( 'company' ) ?: $ia( 'billing_name' ) ) : '', 'address_1' => $str, 'address_2' => '', 'city' => mro_emag_oras( $j, $ia( "{$fel}_city" ), $str, $cod ), 'state' => $j ?: $ia( "{$fel}_suburb" ), 'postcode' => $cod, 'country' => 'RO', 'phone' => $ia( "{$fel}_phone" ) ?: $ia( 'phone_1' ) );
}
function mro_emag_procent( $v ): float { $v = (float) $v; return round( $v > 0 && $v <= 1 ? 100 * $v : $v, 2 ); } // „0.2100” sau 21
/**
 * Comanda, cu randurile ei: [cheie => fel, nume, q, cota, suma in bani, cu TVA]. Pretul pe bucata se rotunjeste la ban, ca pe eMAG, deci totalul iese cel platit de
 * client. Voucherele vin de doua ori, pe comanda si impartite pe produse: conteaza impartirea, fiindca doar ea stie cota fiecaruia si scade la un retur partial.
 * La garantia SGR documentatia nu spune daca numarul e pe bucata sau pe tot randul: o arata suma incasata de ei.
 */
function mro_emag_forma( array $x ): array {
	$c = (array) ( $x['customer'] ?? array() ); $r = $v = array(); $cel_mai = 0.0; $sgr = array( 0, 0, 0, 0 ); $oferit = array();
	$voucher = function ( $l, float $cota ) use ( &$v, &$oferit ) {
		foreach ( is_array( $l ) ? $l : array() as $s ) {
			$b = is_array( $s ) ? mro_bani( (float) ( $s['value'] ?? 0 ) + (float) ( $s['vat_value'] ?? 0 ) ) : 0; if ( ! $b ) { continue; } $p = isset( $s['vat'] ) && '' !== $s['vat'] ? mro_emag_procent( $s['vat'] ) : ( abs( (float) ( $s['vat_value'] ?? 0 ) ) > 0.0001 ? $cota : 0.0 ); $k = 'v' . (int) ( $s['voucher_id'] ?? 0 ) . "|$p"; $n = mro_text_scurt( (string) ( $s['voucher_name'] ?? '' ), 120 );
			$v[ $k ] ??= array( 'fel' => 'voucher', 'nume' => '', 'q' => 1, 'cota' => $p, 'suma' => 0 ); $v[ $k ]['suma'] += $b; $v[ $k ]['nume'] = $v[ $k ]['nume'] ?: $n; if ( ! empty( $s['offered_by'] ) ) { $oferit[ (int) ( $s['voucher_id'] ?? 0 ) ] = mro_text_scurt( (string) $s['offered_by'], 60 ); }
		}
	};
	foreach ( (array) ( $x['products'] ?? array() ) as $p ) {
		$q = is_array( $p ) && 0 !== (int) ( $p['status'] ?? 1 ) ? (int) ( $p['quantity'] ?? 0 ) : 0; if ( $q < 1 ) { continue; } $cota = mro_emag_procent( $p['vat'] ?? 0 ); $cel_mai = max( $cel_mai, $cota ); $amb = 0;
		foreach ( (array) ( $p['recycle_warranties'] ?? array() ) as $w ) { if ( is_array( $w ) ) { $n = (int) ( $w['quantity'] ?? 0 ); $b = $n * mro_bani( (float) ( $w['sale_price'] ?? 0 ) * ( 1 + mro_emag_procent( $w['vat_rate'] ?? 0 ) / 100 ) ); $amb += $n; $sgr[1] += $b; $sgr[2] += $n * $q; $sgr[3] += $b * $q; $voucher( $w['recycle_warranty_voucher_split'] ?? array(), 0.0 ); } } $sgr[0] += $amb;
		$r[ 'p' . (int) ( $p['id'] ?? 0 ) ] = array( 'fel' => 'produs', 'nume' => mro_text_scurt( (string) ( $p['name'] ?? '' ) ) ?: 'Produs de pe ' . MRO_Emag::nume(), 'q' => $q, 'cota' => $cota, 'suma' => $q * mro_bani( (float) ( $p['sale_price'] ?? 0 ) * ( 1 + $cota / 100 ) ), 'oferta' => (int) ( $p['product_id'] ?? 0 ), 'cod' => trim( (string) ( $p['ext_part_number'] ?? '' ) ), 'pnk' => trim( (string) ( $p['part_number'] ?? '' ) ), 'amb' => $amb );
		$voucher( $p['product_voucher_split'] ?? array(), $cota );
	}
	$voucher( $x['shipping_tax_voucher_split'] ?? array(), $cel_mai ); $nume = array(); foreach ( (array) ( $x['vouchers'] ?? array() ) as $y ) { if ( is_array( $y ) && 0 !== (int) ( $y['status'] ?? 1 ) ) { $nume[ (int) ( $y['voucher_id'] ?? 0 ) ] = $y; } }
	if ( ! $v ) { foreach ( $nume as $id => $y ) { $voucher( array( array( 'voucher_id' => $id, 'value' => $y['sale_price'] ?? 0, 'vat_value' => $y['sale_price_vat'] ?? 0, 'vat' => $y['vat'] ?? '', 'voucher_name' => $y['voucher_name'] ?? '' ) ), $cel_mai ); } }
	$l = mro_bani( $x['shipping_tax'] ?? 0 ); $bani = mro_bani( (float) ( $x['cashed_co'] ?? 0 ) + (float) ( $x['cashed_cod'] ?? 0 ) ); $rest = $bani - $l - array_sum( array_column( $r, 'suma' ) ) - array_sum( array_column( $v, 'suma' ) );
	if ( $bani && abs( $rest - $sgr[1] ) > 5 && abs( $rest - $sgr[3] ) <= 5 ) { $sgr = array( $sgr[2], $sgr[3] ); foreach ( $r as $k => $y ) { $r[ $k ]['amb'] *= $y['q']; } } if ( $sgr[1] ) { $r['s'] = array( 'fel' => 'sgr', 'nume' => function_exists( 'mro_sgr_nume' ) ? mro_sgr_nume( $sgr[0] ) : 'Garanție SGR', 'q' => $sgr[0], 'cota' => 0.0, 'suma' => $sgr[1] ); } if ( $l > 0 ) { $r['l'] = array( 'fel' => 'livrare', 'nume' => '', 'q' => 1, 'cota' => $cel_mai, 'suma' => $l ); }
	foreach ( $v as $k => $y ) { $id = (int) substr( $k, 1 ); $r[ $k ] = array( 'nume' => $y['nume'] ?: ( mro_text_scurt( (string) ( $nume[ $id ]['voucher_name'] ?? '' ), 120 ) ?: 'Voucher ' . MRO_Emag::nume() ), 'oferit' => $oferit[ $id ] ?? '' ) + $y; }
	$d = (array) ( $x['details'] ?? array() ); $punct = 'pickup' === ( $x['delivery_mode'] ?? '' ) || ! empty( $d['locker_id'] ) ? array( (string) ( $d['locker_id'] ?? '' ), mro_text_scurt( (string) ( $d['locker_name'] ?? '' ), 150 ) ?: 'punctul ales de client' ) : array(); $fel = array( 1 => 'ramburs', 2 => 'transfer' )[ (int) ( $x['payment_mode_id'] ?? 0 ) ] ?? 'card'; $firma = 1 === (int) ( $c['legal_entity'] ?? 0 );
	$cui = $firma ? strtoupper( (string) preg_replace( '/[\s.]+/', '', (string) ( $c['code'] ?? '' ) ) ) : ''; if ( ! empty( $c['is_vat_payer'] ) && ctype_digit( $cui ) ) { $cui = "RO$cui"; }
	return array(
		'nr' => (int) ( $x['id'] ?? 0 ), 'stare' => (int) ( $x['status'] ?? 0 ), 'intreaga' => 0 !== (int) ( $x['is_complete'] ?? 1 ), 'data' => mro_emag_ora( (string) ( $x['date'] ?? '' ) ), 'randuri' => $r, 'plata' => $fel, 'incasat' => $bani, 'motiv' => (int) ( $x['reason_cancellation'] ?? 0 ),
		'platit' => isset( $x['payment_status'] ) ? 1 === (int) $x['payment_status'] : 'ramburs' !== $fel, // la transfer, eMAG nu promite cheia asta: fara ea, comanda a ajuns la noi platita
		'punct' => $punct, 'nota' => mro_text_scurt( (string) ( $x['observation'] ?? '' ), 500 ), 'fact' => mro_emag_adresa( $c, 'billing' ), 'livr' => mro_emag_adresa( $c, 'shipping' ), 'firma' => $firma, 'cui' => $cui, 'reg' => $firma ? mro_text_scurt( (string) ( $c['registration_number'] ?? '' ), 60 ) : '',
	);
}
function mro_emag_semne( array $f ): array { return array( 'randuri' => md5( (string) wp_json_encode( array_map( fn( $r ) => array( $r['q'], $r['cota'], $r['suma'] ), $f['randuri'] ) ) ), 'adresa' => md5( (string) wp_json_encode( array( $f['punct'], $f['fact'], $f['livr'], $f['cui'], $f['plata'], $f['nota'] ) ) ) ); }

/* ---- Comanda din magazin ---- */

/** Produsul din magazin al unui rand: dupa numarul ofertei, altfel dupa cod. */
function mro_emag_produsul( array $r ): ?WC_Product {
	$of = $r['oferta'] && mro_emag_are_tabel() ? mro_emag_oferta( $r['oferta'] ) : null; $ids = array( $of ? (int) $of->produs : 0, $of ? (int) $of->propus : 0, '' !== $r['cod'] ? (int) wc_get_product_id_by_sku( $r['cod'] ) : 0, preg_match( '/^P(\d+)$/', $r['cod'], $m ) ? (int) $m[1] : 0 );
	foreach ( array_filter( $ids ) as $id ) { $p = wc_get_product( $id ); if ( $p && ! $p->is_type( array( 'variable', 'grouped' ) ) ) { return $p; } } return null;
}
/** Clasa de taxe a magazinului cu cota asta si cotele ei; null cand magazinul nu o are. */
function mro_emag_taxa( float $cota ): ?array {
	if ( ! wc_tax_enabled() ) { return array( '', array() ); } if ( $cota <= 0 ) { return array( '', array() ); }
	foreach ( array_merge( array( '' ), WC_Tax::get_tax_class_slugs() ) as $c ) { $l = WC_Tax::get_base_tax_rates( $c ); if ( $l && abs( array_sum( array_column( $l, 'rate' ) ) - $cota ) < 0.01 ) { return array( $c, $l ); } } return null;
}
/** Scrie ceva de verificat pe comanda: apare in „De făcut azi” pana o inchizi tu. */
function mro_emag_semnaleaza( WC_Order $o, string $t ): void {
	$era = (string) $o->get_meta( '_mro_emag_problema' ); if ( '' === $t || str_contains( $era, $t ) ) { return; } $o->update_meta_data( '_mro_emag_problema', trim( "$era $t" ) ); $o->save(); $o->add_order_note( $t );
}

/** Adresele, livrarea si plata. */
function mro_emag_scrie_client( WC_Order $o, array $f ): void {
	$o->set_billing_address( $f['fact'] ); $o->set_shipping_address( $f['livr'] ); $o->set_customer_note( $f['nota'] ); $o->set_payment_method( 'emag' ); $o->set_payment_method_title( MRO_Emag::nume() . ', ' . $f['plata'] ); $o->update_meta_data( '_mro_emag_plata', $f['plata'] ); $o->update_meta_data( '_billing_tip', $f['firma'] ? 'pj' : 'pf' );
	foreach ( array( '_billing_cui' => $f['cui'], '_billing_reg_com' => $f['reg'], '_mro_emag_punct' => $f['punct'] ) as $k => $v ) { if ( $v ) { $o->update_meta_data( $k, $v ); } else { $o->delete_meta_data( $k ); } }
	foreach ( $o->get_shipping_methods() as $i ) { mro_emag_scrie_livrarea( $i, $f ); if ( $i->get_id() ) { $i->save(); } }
}
function mro_emag_scrie_livrarea( WC_Order_Item_Shipping $i, array $f ): void { $i->set_method_id( $f['punct'] ? 'mro_emag_punct' : 'mro_emag' ); $i->set_method_title( $f['punct'] ? $f['punct'][1] : 'Livrare prin curier' ); }
/** Randurile, in locul celor de acum. Sumele sunt cele de pe eMAG, nu cele din magazin. Da ce e de verificat. */
function mro_emag_scrie_randuri( WC_Order $o, array $f ): array {
	foreach ( $o->get_items( array( 'line_item', 'fee', 'shipping' ) ) as $id => $i ) { $o->remove_item( $id ); } $rele = $cer = array(); $n = MRO_Emag::nume(); if ( ! isset( $f['randuri']['l'] ) ) { $f['randuri']['l'] = array( 'fel' => 'livrare', 'nume' => '', 'q' => 1, 'cota' => 0.0, 'suma' => 0 ); }
	foreach ( $f['randuri'] as $k => $r ) {
		$t = mro_emag_taxa( $r['cota'] ); if ( ! $t ) { $rele[] = "Pe $n, „{$r['nume']}” are TVA " . wc_format_localized_decimal( $r['cota'] ) . '%, o cotă pe care magazinul nu o are, deci TVA-ul lui nu apare în comandă.'; $t = array( '', array() ); } list( $net, $tva ) = mro_imparte_tva( $r['suma'] / 100, $t[1] ); $taxe = array( 'total' => $tva );
		if ( 'produs' === $r['fel'] ) {
			$p = mro_emag_produsul( $r ); $i = new WC_Order_Item_Product(); if ( $p ) { $i->set_product( $p ); } $i->set_name( $p ? $p->get_name() : $r['nume'] ); $i->set_quantity( $r['q'] ); $i->set_tax_class( $t[0] ); $i->set_subtotal( $net ); $i->set_total( $net ); $i->set_taxes( $taxe + array( 'subtotal' => $tva ) );
			if ( ! $p ) { $rele[] = "„{$r['nume']}” nu e legat de niciun produs din magazin, deci stocul lui nu a scăzut."; $i->add_meta_data( '_mro_emag_cod', $r['cod'] ?: $r['pnk'], true ); } else { $b = $p->get_stock_managed_by_id(); $cer[ $b ] = array( ( $cer[ $b ][0] ?? 0 ) + $r['q'], $p ); }
			$i->add_meta_data( '_mro_sgr', intdiv( $r['amb'], $r['q'] ), true );
		} elseif ( 'livrare' === $r['fel'] ) { $i = new WC_Order_Item_Shipping(); mro_emag_scrie_livrarea( $i, $f ); $i->set_total( $net ); $i->set_taxes( $taxe ); }
		else { $i = new WC_Order_Item_Fee(); $i->set_props( array( 'name' => $r['nume'], 'tax_class' => $t[0], 'tax_status' => $tva ? 'taxable' : 'none', 'amount' => $net, 'total' => $net, 'taxes' => $taxe ) ); if ( 'sgr' === $r['fel'] ) { mro_emag_sgr( $o, $i, $r ); } }
		$i->add_meta_data( '_mro_emag_linie', $k, true ); $o->add_item( $i );
	}
	foreach ( $cer as $id => list( $q, $p ) ) { $s = $p->managing_stock() ? (int) floor( (float) $p->get_stock_quantity() ) : 0; if ( ! $p->backorders_allowed() && ( $p->managing_stock() ? $s < $q : ! $p->is_in_stock() ) ) { $rele[] = "Pe $n s-a vândut „{$p->get_name()}”, " . mro_cate( $q, 'bucată', 'bucăți' ) . ', dar ' . ( $s > 0 ? "ai doar $s." : 'nu mai e în stoc.' ); } }
	$o->save(); $o->update_taxes(); $o->calculate_totals( false ); $s = mro_emag_verifica_suma( $o, $f ); return $s ? array_merge( $rele, array( $s ) ) : $rele;
}
/** Garantia SGR poarta aceleasi semne ca in magazin, ca la un retur sa se dea inapoi pe produs, dar numai cand se imparte exact pe bucati. */
function mro_emag_sgr( WC_Order $o, WC_Order_Item_Fee $i, array $r ): void {
	$n = 0; foreach ( $o->get_items() as $x ) { $n += (int) $x->get_meta( '_mro_sgr' ) * $x->get_quantity(); } $una = $r['q'] ? $r['suma'] / $r['q'] : 0;
	if ( $n === $r['q'] && $una && floor( $una ) === (float) $una ) { $i->add_meta_data( '_mro_sgr', $n, true ); $i->add_meta_data( '_mro_sgr_pret', $una / 100, true ); return; } foreach ( $o->get_items() as $x ) { $x->update_meta_data( '_mro_sgr', 0 ); }
}
/** Cat a incasat eMAG trebuie sa fie totalul comenzii. */
function mro_emag_verifica_suma( WC_Order $o, array $f ): string {
	$are = mro_bani( $o->get_total() ) - mro_bani( $o->get_total_refunded() ); return ! $f['incasat'] || abs( $f['incasat'] - $are ) <= 5 ? '' : MRO_Emag::nume() . ' a încasat ' . mro_lei( $f['incasat'] / 100 ) . ', iar comanda din magazin are ' . mro_lei( $are / 100 ) . '. Verifică în contul de vânzător voucherele și livrarea.';
}

/** Face comanda in magazin. Pana nu e scrisa toata nu are _mro_emag, deci o oprire la mijloc nu lasa in urma o comanda ciuntita. */
function mro_emag_fa( array $f ): WC_Order {
	$o = new WC_Order(); $o->set_created_via( 'emag' ); $o->set_status( 'pending' ); $o->set_currency( 'RON' ); $o->set_prices_include_tax( true ); if ( $f['data'] && $f['data'] <= time() && $f['data'] > time() - 90 * DAY_IN_SECONDS ) { $o->set_date_created( $f['data'] ); } mro_emag_scrie_client( $o, $f );
	foreach ( array( '_mro_emag_id' => (string) $f['nr'], '_mro_emag_loc' => mro_emag_loc(), '_wc_order_attribution_source_type' => 'utm', '_wc_order_attribution_utm_source' => MRO_Emag::nume() ) as $k => $v ) { $o->update_meta_data( $k, $v ); } $rele = mro_emag_scrie_randuri( $o, $f );
	$o->update_meta_data( '_mro_emag', array( 'stare' => null, 'platit' => false ) + mro_emag_semne( $f ) ); $o->save(); $v = array(); foreach ( $f['randuri'] as $r ) { if ( 'voucher' === $r['fel'] ) { $v[] = " {$r['nume']}: " . mro_lei( -$r['suma'] / 100 ) . ( $r['oferit'] ? ", oferit de {$r['oferit']}" : '' ) . '.'; } }
	$o->add_order_note( "Comanda {$f['nr']} de pe " . MRO_Emag::nume() . ( $f['data'] ? ', plasată pe ' . wp_date( 'j M Y, H:i', $f['data'] ) : '' ) . '.' . implode( '', $v ) ); foreach ( $rele as $t ) { mro_emag_semnaleaza( $o, $t ); } return wc_get_order( $o->get_id() );
}

/** A plecat deja, are AWB, factura sau bani dati inapoi? Atunci randurile ei nu se mai scriu din nou. */
function mro_emag_inchisa( WC_Order $o ): bool { return $o->has_status( array( 'expediata', 'completed', 'refuzata', 'returnata', 'refunded' ) ) || $o->get_meta( '_mro_awb' ) || $o->get_refunds() || ( function_exists( 'mro_factura_activa' ) && mro_factura_activa( $o ) ) || mro_expediata( $o ); }
/** Ce s-a schimbat la produse sau la sume. */
function mro_emag_alte_randuri( WC_Order $o, array $f ): WC_Order {
	$n = MRO_Emag::nume(); if ( ! mro_emag_inchisa( $o ) ) {
		wc_maybe_increase_stock_levels( $o->get_id() ); $o = wc_get_order( $o->get_id() ); $rele = mro_emag_scrie_randuri( $o, $f ); $o->add_order_note( "Comanda s-a schimbat pe $n, iar produsele și sumele de aici sunt acum cele de acolo. Total: " . mro_lei( (float) $o->get_total() ) . '.' );
		foreach ( $rele as $t ) { mro_emag_semnaleaza( $o, $t ); } if ( $o->has_status( array( 'processing', 'on-hold' ) ) ) { wc_maybe_reduce_stock_levels( $o->get_id() ); } return wc_get_order( $o->get_id() );
	}
	$e = mro_emag_scade( $o, $f['randuri'], "Returnat pe $n" ); if ( $e ) { mro_emag_semnaleaza( $o, "Comanda s-a schimbat pe $n după ce ai trimis-o sau ai facturat-o: $e Compară produsele cu cele din contul de vânzător." ); } return wc_get_order( $o->get_id() );
}
/**
 * Scoate din comanda ce nu mai e pe eMAG, ca o rambursare fara bani: pe ai clientului ii da eMAG. Socoteala e pe fiecare rand: cat are acum, fara ce s-a dat deja
 * inapoi, minus cat ar trebui sa ramana. Da de ce nu se poate, cand pe eMAG e mai mult decat aici.
 */
function mro_emag_scade( WC_Order $o, array $tinta, string $motiv ): string {
	$l = array(); $suma = 0; $stiute = array();
	foreach ( $o->get_items( array( 'line_item', 'fee', 'shipping' ) ) as $id => $i ) {
		$k = (string) $i->get_meta( '_mro_emag_linie' ); if ( '' === $k && $tinta ) { continue; } $stiute[ $k ] = 1; $fel = $i->get_type(); $net = mro_bani( $i->get_total() ) - mro_bani( $o->get_total_refunded_for_item( $id, $fel ) ); $tva = array(); foreach ( $i->get_taxes()['total'] ?? array() as $t => $s ) { $tva[ $t ] = mro_bani( $s ) - mro_bani( $o->get_tax_refunded_for_item( $id, $t, $fel ) ); }
		$are = $net + array_sum( $tva ); $ramane = (int) ( $tinta[ $k ]['suma'] ?? 0 ); $dif = $are - $ramane; if ( ! $dif ) { continue; } if ( ( $ramane ?: $are ) > 0 ? $dif < 0 : $dif > 0 ) { return "„{$i->get_name()}” are acolo o sumă mai mare."; }
		if ( $ramane ) { $c = array_intersect_key( WC_Tax::get_base_tax_rates( (string) $i->get_tax_class() ), $tva ); list( $x, $y ) = mro_imparte_tva( abs( $dif ) / 100, $c ); $semn = $dif < 0 ? -1 : 1; $net = $semn * mro_bani( $x ); $tva = array_map( fn( $s ) => $semn * mro_bani( $s ), $y ); }
		$q = $i instanceof WC_Order_Item_Product ? max( 0, $i->get_quantity() + $o->get_qty_refunded_for_item( $id ) - (int) ( $tinta[ $k ]['q'] ?? 0 ) ) : 0; $l[ $id ] = array( 'qty' => $q, 'refund_total' => $net / 100, 'refund_tax' => array_map( fn( $s ) => $s / 100, $tva ) ); $suma += $dif;
	}
	$noi = array_diff_key( $tinta, $stiute ); if ( $noi ) { return '„' . ( reset( $noi )['nume'] ?: 'livrarea' ) . '” a apărut acolo.'; } if ( ! $l ) { return ''; } if ( $suma <= 0 ) { return 'voucherele sunt altele.'; }
	$r = wc_create_refund( array( 'order_id' => $o->get_id(), 'amount' => $suma / 100, 'reason' => $motiv, 'line_items' => $l, 'refund_payment' => false, 'restock_items' => (bool) mro_set( 'stari-comanda', 'stoc', 1 ) ) ); return is_wp_error( $r ) ? $r->get_error_message() . '.' : '';
}

/** De ce s-a anulat, dupa numarul lor. Cu $de_ales, doar motivele pe care le poate avea magazinul. */
function mro_emag_motive( bool $de_ales = false ): array {
	$l = array( 1 => 'nu mai e în stoc', 2 => 'anulată de client', 3 => 'clientul nu poate fi găsit', 15 => 'curierul livrează prea târziu', 16 => 'livrarea costă prea mult', 17 => 'produsul ajunge prea târziu în depozit', 18 => 'clientul a găsit o ofertă mai bună', 19 => 'nu a fost plătită', 20 => 'nelivrată, din vina curierului', 21 => 'alt motiv', 22 => 'comandă nefinalizată, anulată automat', 23 => 'clientul s-a răzgândit', 24 => 'la cererea clientului', 25 => 'livrare nereușită', 26 => 'trimisă prea târziu', 27 => 'comandă neserioasă', 28 => 'anulată de eMAG, la cererea ta', 29 => 'client de pe lista neagră', 30 => 'fără factură cu TVA', 31 => 'la cererea ta', 32 => 'livrarea estimată durează prea mult', 33 => 'nu mai ai produsul în stoc', 34 => 'alte motive', 35 => 'livrarea e prea scumpă', 36 => 'preț mai bun în altă parte', 37 => 'clientul are altă comandă cu un produs asemănător', 38 => 'clientul nu mai are nevoie de produs', 39 => 'clientul voia în rate', 41 => 'nu mai e în stoc', 42 => 'nu mai ai produsul în stoc', 43 => 'livrarea estimată durează prea mult' );
	return $de_ales ? array_intersect_key( $l, array_flip( array( 33, 24, 3, 32, 27, 19, 25, 21 ) ) ) : $l;
}

/** Aduce comanda din magazin la zi cu cea de pe eMAG: adresa, produsele, plata, starea. */
function mro_emag_aplica( WC_Order $o, array $f ): void {
	$era = (array) $o->get_meta( '_mro_emag' ) + array( 'stare' => null, 'platit' => false, 'randuri' => '', 'adresa' => '' ); $semne = mro_emag_semne( $f ); $acum = array( 'stare' => $f['stare'], 'platit' => $f['platit'] ) + $semne; if ( $acum == array_intersect_key( $era, $acum ) || $o->has_status( 'trash' ) ) { return; } // phpcs:ignore
	$n = MRO_Emag::nume(); $noua = null === $era['stare']; mro_emag_lucreaza( true );
	try {
		if ( $f['stare'] > 0 && $semne['adresa'] !== $era['adresa'] && 'yes' !== $o->get_meta( '_anonymized' ) ) { // clientul a cerut stergerea datelor: nu le mai scriem la loc
			mro_emag_scrie_client( $o, $f ); $o->save(); $o->add_order_note( "Adresa, livrarea sau plata s-a schimbat pe $n." ); if ( $o->get_meta( '_mro_awb' ) && ! $o->has_status( array( 'expediata', 'completed' ) ) ) { mro_emag_semnaleaza( $o, "Adresa sau livrarea s-a schimbat pe $n după ce ai făcut AWB-ul." ); }
		}
		if ( in_array( $f['stare'], array( 1, 2, 3, 4 ), true ) && $semne['randuri'] !== $era['randuri'] && ! $o->has_status( array( 'cancelled', 'refunded', 'returnata' ) ) ) { $o = mro_emag_alte_randuri( $o, $f ); }
		if ( $f['platit'] && ! $era['platit'] && ! $noua ) { $t = mro_emag_verifica_suma( $o, $f ); if ( $t ) { mro_emag_semnaleaza( $o, $t ); } } mro_emag_starea( $o, $f, $era ); $o = wc_get_order( $o->get_id() ); $o->update_meta_data( '_mro_emag', $acum ); $o->save();
	} finally { mro_emag_lucreaza( false ); }
}
/** Starea din magazin, dupa ce s-a schimbat pe eMAG. */
function mro_emag_starea( WC_Order $o, array $f, array $era ): void {
	$n = MRO_Emag::nume(); $cod = 'ramburs' === $f['plata']; $noua = null === $era['stare']; $s = $f['stare']; $de_trimis = array( 'pending', 'on-hold', 'processing' ); $stari = mro_activ( 'stari-comanda' ); $alta = $s !== $era['stare']; $trece = function ( string $in, string $t ) use ( &$o ) { $o->set_status( $in, $t ); $o->save(); $o = wc_get_order( $o->get_id() ); };
	if ( 0 === $s && $alta ) {
		$de_ce = "Anulată pe $n" . ( isset( mro_emag_motive()[ $f['motiv'] ] ) ? ': ' . mro_emag_motive()[ $f['motiv'] ] : '' ) . '.'; if ( $o->has_status( $de_trimis ) ) { $awb = $o->get_meta( '_mro_awb' ); $trece( 'cancelled', $de_ce ); if ( $awb ) { mro_emag_semnaleaza( $o, "$de_ce AWB-ul e făcut deja. Nu da coletul curierului." ); } return; } if ( ! $o->has_status( array( 'expediata', 'completed' ) ) ) { return; }
		if ( $stari ) { $trece( 'refuzata', "$de_ce Coletul plecase deja, deci se întoarce la tine." ); } else { mro_emag_semnaleaza( $o, "$de_ce Coletul plecase deja. Când se întoarce, anulează comanda, ca produsele să intre în stoc." ); } return;
	}
	if ( 5 === $s && $alta ) {
		if ( $o->get_date_paid() && ! $o->has_status( array( 'cancelled', 'refunded' ) ) ) { $e = (float) $o->get_remaining_refund_amount() > 0 ? mro_emag_scade( $o, array(), "Returnată pe $n" ) : ''; if ( $e ) { mro_emag_semnaleaza( $o, "Comanda e returnată pe $n, dar aici nu s-a putut rambursa: $e" ); } }
		elseif ( ! $o->has_status( array( 'cancelled', 'refunded', 'returnata' ) ) ) { $trece( $stari ? 'returnata' : 'cancelled', "Returnată pe $n." ); } return;
	}
	if ( $s < 1 || $s > 4 ) { return; } $revine = 0 === $era['stare'] && $o->has_status( 'cancelled' ); $platita = $f['platit'] && ! $era['platit'];
	if ( $platita && ! $cod && ! $o->get_date_paid() ) { $o->set_date_paid( $noua && $o->get_date_created() ? $o->get_date_created()->getTimestamp() : time() ); $o->save(); }
	if ( $noua || $revine || $platita ) {
		$in = $cod || $f['platit'] ? 'processing' : 'on-hold'; $din = $revine ? array( 'cancelled' ) : ( 'processing' === $in ? array( 'pending', 'on-hold' ) : array( 'pending' ) );
		if ( $o->has_status( $din ) ) { $trece( $in, $revine ? "Reactivată pe $n." : ( 'on-hold' === $in ? "$n nu a confirmat încă plata. Cât timp nu o confirmă, nu trimite produsele." : ( $platita && ! $cod && ! $noua ? "Plata a fost confirmată de $n." : '' ) ) ); }
	}
	if ( 4 === $s && $alta && ! $o->get_meta( '_mro_emag_awb' ) && $o->has_status( $de_trimis ) ) { $trece( $stari ? 'expediata' : 'completed', "Finalizată pe $n." ); }
	if ( $cod && $platita && $o->has_status( array( 'processing', 'on-hold', 'expediata', 'refuzata' ) ) ) { $trece( 'completed', "$n a primit banii de la curier." ); }
}

/* ---- Citirea lor ---- */

/** O comanda, cum e acum pe eMAG; gol cand nu o gaseste. */
function mro_emag_comanda_lor( int $nr ): array { foreach ( MRO_Emag::citeste( 'order/read', array( 'id' => $nr ) ) as $x ) { if ( is_array( $x ) && $nr === (int) ( $x['id'] ?? 0 ) ) { return $x; } } return array(); }
/**
 * Aduce comenzile noi si schimbarile celorlalte. Da cate au intrat acum, sau -1 cand le citeste deja altcineva. Intai lista intreaga a celor noi, fiindca fiecare confirmare le muta pe pagini; dupa
 * confirmare, comanda se citeste inca o data: pana atunci clientul o putea schimba. Fereastra de cautare merge patru ore inapoi, ca un ceas diferit la ei sa nu
 * lase nimic pe dinafara.
 */
function mro_emag_comenzi(): int {
	if ( ! mro_emag_pornit() || ! mro_set( 'emag', 'comenzi' ) ) { return 0; } if ( ! mro_zavor( 'mro_emag_comenzi', 10 * MINUTE_IN_SECONDS ) ) { mro_emag_comenzi_iar( 90 ); return -1; } $start = time(); $pana = $start + 120; $noi = 0; $iar = 0; $de_vazut = $vazute = array(); wc_set_time_limit( 600 ); add_filter( 'mro_jurnal_tacut', '__return_true' );
	$intra = function ( array $x ) use ( &$noi ): void { $f = mro_emag_forma( $x ); $o = mro_emag_gaseste( $f['nr'] ); $nou = ! $o; mro_emag_lucreaza( true ); try { $o ??= mro_emag_fa( $f ); } finally { mro_emag_lucreaza( false ); } $noi += $nou ? 1 : 0; mro_emag_aplica( $o, $f ); };
	try {
		$l = array(); foreach ( MRO_Emag::pagini( 'order/read', array( 'status' => 1 ) ) as $b ) { $l = array_merge( $l, $b ); } usort( $l, fn( $a, $b ) => array( $a['date'] ?? '', $a['id'] ) <=> array( $b['date'] ?? '', $b['id'] ) );
		foreach ( $l as $x ) {
			$nr = (int) $x['id']; if ( 1 !== (int) $x['status'] || ! (int) ( $x['is_complete'] ?? 1 ) || mro_emag_stearsa( $nr ) ) { continue; } if ( time() > $pana ) { $iar = 5; break; }
			$vazute[ $nr ] = 1; if ( ! mro_emag_cu_grija( $nr, fn() => $intra( $x ) ) ) { continue; } $de_vazut[ $nr ] = ''; try { MRO_Emag::confirma( $nr ); } catch ( MRO_Curier_Refuz $e ) { $de_vazut[ $nr ] = $e->getMessage(); } // poate a anulat-o clientul: se vede la recitire
		}
		if ( ! $iar ) {
			$de = max( $start - 29 * DAY_IN_SECONDS, ( (int) get_option( 'mro_emag_comenzi_cand' ) ?: (int) get_option( 'mro_emag_pornit' ) ) - 4 * HOUR_IN_SECONDS ); $de = ( new DateTimeImmutable( "@$de" ) )->setTimezone( new DateTimeZone( 'Europe/Bucharest' ) )->format( 'Y-m-d H:i:s' );
			foreach ( MRO_Emag::pagini( 'order/read', array( 'modifiedAfter' => $de ) ) as $b ) { foreach ( $b as $x ) { $nr = (int) $x['id']; if ( 1 === (int) $x['status'] ) { continue; } unset( $de_vazut[ $nr ] ); $vazute[ $nr ] = 1; mro_emag_cu_grija( $nr, fn() => mro_emag_schimbata( $x, $intra ) ); if ( time() > $pana ) { $iar = 5; break 2; } } }
		}
		foreach ( $de_vazut + array_fill_keys( array_keys( array_diff_key( mro_emag_neintrate(), $vazute ) ), '' ) as $nr => $refuz ) { $x = mro_emag_comanda_lor( $nr ); if ( ( $x || ! $refuz ) && 1 !== (int) ( $x['status'] ?? 0 ) ) { mro_emag_cu_grija( $nr, fn() => $x ? mro_emag_schimbata( $x, $intra ) : null ); } elseif ( $refuz ) { $o = mro_emag_gaseste( $nr ); if ( $o ) { mro_emag_semnaleaza( $o, "Comanda nu s-a putut confirma pe eMAG: $refuz Confirm-o din contul de vânzător." ); } } }
		if ( ! $iar ) { update_option( 'mro_emag_comenzi_cand', $start, false ); } MRO_Emag::bine( 'comenzi' ); if ( ! $iar ) { mro_emag_retururi(); }
	} catch ( Throwable $e ) { $iar = MRO_Emag::rau( $e, 'comenzi' ); } finally { remove_filter( 'mro_jurnal_tacut', '__return_true' ); mro_descuie( 'mro_emag_comenzi' ); }
	if ( $iar ) { mro_emag_comenzi_iar( $iar ); } return $noi;
}
function mro_emag_comenzi_iar( int $peste ): void { if ( ! is_int( as_next_scheduled_action( 'mro_emag_comenzi', array(), 'magazin-ro' ) ) ) { as_schedule_single_action( time() + $peste, 'mro_emag_comenzi', array(), 'magazin-ro' ); } }
/** O comanda schimbata pe eMAG. Una pe care magazinul nu o are intra doar daca e de dupa pornire si nu ai sters-o tu; cele mai vechi le inchei in contul lor. */
function mro_emag_schimbata( array $x, callable $intra ): void {
	$nr = (int) $x['id']; $o = mro_emag_gaseste( $nr ); if ( $o ) { mro_emag_aplica( $o, mro_emag_forma( $x ) ); return; } if ( in_array( (int) $x['status'], array( 2, 3, 4 ), true ) && mro_emag_ora( (string) ( $x['date'] ?? '' ) ) >= (int) get_option( 'mro_emag_pornit' ) && ! mro_emag_stearsa( $nr ) ) { $intra( $x ); }
}

/** Retururile cerute pe eMAG, o data pe ora. Se rezolva in contul lor; aici se vad pe comanda si in „De făcut azi”, cat sunt deschise. Daca doar ele nu se pot citi, comenzile isi vad de drum. */
function mro_emag_retururi(): void {
	if ( (int) get_option( 'mro_emag_retururi' ) > time() - HOUR_IN_SECONDS ) { return; } update_option( 'mro_emag_retururi', time(), false ); $fel = array( 1 => 'vrea același produs în loc', 2 => 'vrea alt produs în loc', 3 => 'vrea banii înapoi', 4 => 'renunță la plata în rate', 5 => 'vrea un voucher' ); $pas = array( 2 => 'de verificat', 3 => 'acceptat, produsele vin', 6 => 'ajuns la tine' ); $pe = array(); $n = MRO_Emag::nume();
	try { foreach ( MRO_Emag::pagini( 'rma/read', array( 'date_start' => wp_date( 'Y-m-d H:i:s', time() - 60 * DAY_IN_SECONDS, new DateTimeZone( 'Europe/Bucharest' ) ) ), 1, 10 ) as $l ) { foreach ( $l as $x ) { $pe[ (int) ( $x['order_id'] ?? 0 ) ][ (int) ( $x['emag_id'] ?? 0 ) ] = $x; } } MRO_Emag::bine( 'retururi' ); }
	catch ( MRO_Curier_Eroare $e ) { MRO_Emag::rau( $e->cont ? new MRO_Curier_Refuz( "$n nu lasă utilizatorul din setări să le vadă." ) : $e, 'retururi' ); return; }
	foreach ( $pe as $nr => $l ) { MRO_Emag::incearca( "retur la comanda $nr", function () use ( $nr, $l, $fel, $pas, $n ) {
		$o = $nr ? mro_emag_gaseste( $nr ) : null; if ( ! $o ) { return; } $r = array();
		foreach ( $l as $id => $x ) { $s = (int) ( $x['request_status'] ?? 0 ); if ( ! isset( $pas[ $s ] ) ) { continue; } $p = array(); foreach ( (array) ( $x['products'] ?? array() ) as $y ) { if ( is_array( $y ) ) { $p[] = max( 1, (int) ( $y['quantity'] ?? 1 ) ) . ' × ' . mro_text_scurt( (string) ( $y['product_name'] ?? 'produs' ), 100 ); } } $r[ $id ] = implode( ', ', $p ) . ': ' . $pas[ $s ] . ( isset( $fel[ (int) ( $x['return_type'] ?? 0 ) ] ) ? '. Clientul ' . $fel[ (int) $x['return_type'] ] : '' ) . '.'; }
		$era = $o->get_meta( '_mro_emag_retur' ); if ( $r == ( $era ?: array() ) ) { return; } if ( $r ) { $o->update_meta_data( '_mro_emag_retur', $r ); } else { $o->delete_meta_data( '_mro_emag_retur' ); } $o->save(); foreach ( array_diff( $r, (array) ( $era ?: array() ) ) as $t ) { $o->add_order_note( "Retur pe $n. $t" ); } // phpcs:ignore
	} ); }
}
