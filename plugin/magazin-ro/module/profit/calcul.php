<?php
/**
 * Profitul pe luni: ce s-a vandut minus cat a costat marfa. Costul unei bucati se tine minte pe randul comenzii, in ziua vanzarii (_mro_cost, in lei): un pret de
 * achizitie schimbat mai tarziu sau un retur nu rescriu lunile trecute. Sumele sunt in bani, fara TVA, si pornesc din aceleasi documente ca raportul contabil.
 */
defined( 'ABSPATH' ) || exit;
if ( function_exists( 'mro_profit_luna' ) ) { return; }

/** Angajatul nu vede cat costa marfa. Inainte de „init” nu se stie cine e. */
function mro_profit_ascuns(): bool { return did_action( 'init' ) && function_exists( 'mro_e_angajat' ) && mro_e_angajat() && ! current_user_can( 'manage_woocommerce' ); }

/** Costul tinut minte la vanzare, pe bucata. Un rand intors il are pe al celui vandut. */
function mro_profit_tinut( WC_Order_Item $i ): ?float { $id = (int) $i->get_meta( '_refunded_item_id' ) ?: $i->get_id(); $c = $id ? get_metadata( 'order_item', $id, '_mro_cost', true ) : ''; return '' === (string) $c ? null : (float) $c; }
/** La salvarea randului: daca nu are inca un cost si produsul are, ramane cel de acum. */
function mro_profit_tine( $i ): void {
	if ( ! $i instanceof WC_Order_Item_Product || $i->get_meta( '_refunded_item_id' ) || null !== mro_profit_tinut( $i ) ) { return; }
	$p = $i->get_product(); $c = $p ? mro_cost( $p ) : 0; if ( $c > 0 ) { $i->update_meta_data( '_mro_cost', wc_format_decimal( $c ) ); }
}
/** Costul tuturor bucatilor de pe un rand, in lei; null daca nu se stie. La un retur e cu minus. */
function mro_profit_rand( WC_Order_Item $i ): ?float { $c = mro_profit_tinut( $i ); return null === $c ? null : $c * $i->get_quantity(); }

/**
 * Ce se intampla cu fiecare rand al comenzii, pe documente: [id-ul rambursarii, 0 la vanzare => [randurile: id => [bucati ramase inainte, bucati ramase dupa, bani],
 * transport si alte taxe]]. Ce s-a platit cu un card cadou se pune la loc in vanzare: banii au venit cand s-a vandut cardul.
 */
function mro_profit_miscari( WC_Order $o ): array {
	$l = $o->get_items(); $r = $red = $net = $buc = $rest = array(); $card = $sold = $transport = 0; $p = mro_vanzare_procente( $o );
	foreach ( $o->get_items( 'coupon' ) as $c ) { $k = new WC_Coupon( $c->get_code() ); if ( $k->get_id() && '' !== $k->get_meta( '_mro_sold' ) ) { $card += mro_bani( $c->get_discount() ); } }
	foreach ( $l as $id => $i ) { $net[ $id ] = max( 0, (float) $i->get_total() ); $red[ $id ] = max( 0, (float) $i->get_subtotal() - (float) $i->get_total() ); } $card = $card ? mro_imparte( $card, $red ) : array(); $toate = array_map( fn( $i ) => $i->get_quantity(), $l );
	foreach ( mro_vanzare_documente( $o ) as list( $fel, $rid, , $cote ) ) {
		$baza = array_sum( array_column( $cote, 0 ) ); $sold += array_sum( mro_cote_brut( $cote ) ); $x = array(); $alte = 0;
		if ( 'vanzare' === $fel ) {
			foreach ( $o->get_items( array( 'shipping', 'fee' ) ) as $i ) { $alte += max( 0, mro_bani( $i->get_total() ) ); } $bani = mro_imparte( $baza - $alte, $net ); // o taxa cu minus e o reducere: ramane la produse
			foreach ( $toate as $id => $n ) { $rest[ $id ] = ( $bani[ $id ] ?? 0 ) + ( $card[ $id ] ?? 0 ); $buc[ $id ] = $n; $x[ $id ] = array( 0, $n, $rest[ $id ] ); } $transport = $alte;
		} elseif ( $cote && ! $sold ) { // s-au dat inapoi toti banii: se intorc si marfa, si transportul
			foreach ( $buc as $id => $n ) { $x[ $id ] = array( $n, 0, -$rest[ $id ] ); $buc[ $id ] = $rest[ $id ] = 0; } $alte = -$transport; $transport = 0;
		} else {
			$doc = wc_get_order( $rid ); $pond = $inapoi = array(); foreach ( $doc->get_items( array( 'shipping', 'fee' ) ) as $i ) { $alte += min( 0, mro_vanzare_rand_intors( $i, $o, $p )[1] ); }
			foreach ( $doc->get_items() as $i ) { $id = (int) $i->get_meta( '_refunded_item_id' ); if ( isset( $buc[ $id ] ) ) { $inapoi[ $id ] = min( $buc[ $id ], abs( $i->get_quantity() ) ); $pond[ $id ] = abs( (float) $i->get_total() ); } }
			if ( ! array_sum( $pond ) ) { $pond = array_map( fn( $v ) => max( 0, $v ), $rest ); } if ( ! array_sum( $pond ) ) { $pond = $toate; } $bani = mro_imparte( $baza - $alte, $pond ); // fara un produs ales, banii se scad de la toate
			foreach ( $inapoi + $bani as $id => $nimic ) { $n = $inapoi[ $id ] ?? 0; $s = ( $bani[ $id ] ?? 0 ) - (int) round( ( $card[ $id ] ?? 0 ) * $n / max( 1, $toate[ $id ] ) ); $x[ $id ] = array( $buc[ $id ], $buc[ $id ] - $n, $s ); $buc[ $id ] -= $n; $rest[ $id ] += $s; } $transport += $alte;
		}
		$r[ $rid ] = array( $x, $alte );
	}
	return $r;
}

/** Costul marfii care a ramas la client, in lei. */
function mro_profit_comanda( WC_Order $o ): float {
	$are = array(); foreach ( mro_profit_miscari( $o ) as list( $x ) ) { foreach ( $x as $id => $m ) { $are[ $id ] = $m[1]; } } $s = 0; foreach ( $are as $id => $n ) { $s += $n * (float) mro_profit_tinut( $o->get_item( $id, false ) ); } return $s;
}

/** Luna („2026-11”): [totalurile, produsele cu pret de achizitie, cele fara, comenzile]. */
function mro_profit_luna( string $luna ): array {
	$t = array_fill_keys( array( 'comenzi', 'retururi', 'vanzari', 'returnat', 'cost', 'fara', 'alte', 'carduri', 'acum' ), 0 ); $cu = $fara = $com = $m = $preturi = array(); $ultima = 0;
	foreach ( mro_vanzari_luna( $luna ) as list( $o, $fel, $rid, $zi ) ) {
		if ( $ultima !== $o->get_id() ) { $ultima = $o->get_id(); $m = mro_profit_miscari( $o ); } list( $randuri, $alte ) = $m[ $rid ]; $t['alte'] += $alte; ++$t[ 'vanzare' === $fel ? 'comenzi' : 'retururi' ]; $v = $c = 0;
		foreach ( $randuri as $id => list( $avea, $are, $bani ) ) {
			$i = $o->get_item( $id, false ); if ( ( $avea === $are && ! $bani ) || ! $i ) { continue; } if ( $i->get_meta( '_mro_card' ) ) { $t['carduri'] += $bani; continue; }
			$k = $i->get_variation_id() ?: ( $i->get_product_id() ?: $i->get_name() ); if ( ! isset( $preturi[ $k ] ) ) { $p = $i->get_product(); $preturi[ $k ] = $p ? array( mro_cost( $p ), $p->get_sku(), $p->get_parent_id() ?: $p->get_id() ) : array( 0, '', 0 ); }
			$u = mro_profit_tinut( $i ); if ( null === $u ) { $u = $preturi[ $k ][0]; if ( $u > 0 ) { ++$t['acum']; } } $lista = $u > 0 ? 'cu' : 'fara'; $$lista += array( $k => array( 'nume' => $i->get_name(), 'cod' => $preturi[ $k ][1], 'id' => $preturi[ $k ][2], 'bucati' => 0, 'vanzari' => 0, 'cost' => 0 ) ); // phpcs:ignore
			$$lista[ $k ]['bucati'] += $are - $avea; $$lista[ $k ]['vanzari'] += $bani; if ( 'fara' === $lista ) { $t['fara'] += $bani; continue; }
			$x = (int) round( 100 * $u * $are ) - (int) round( 100 * $u * $avea ); $cu[ $k ]['cost'] += $x; $v += $bani; $c += $x; $t['cost'] += $x; $t[ 'vanzare' === $fel ? 'vanzari' : 'returnat' ] += $bani;
		}
		if ( $v || $c ) { $com[] = array( 'zi' => $zi, 'id' => $o->get_id(), 'nr' => $o->get_order_number(), 'fel' => 'vanzare' === $fel ? 'Vânzare' : 'Retur', 'vanzari' => $v, 'cost' => $c ); }
	}
	$pr = fn( $x ) => $x['vanzari'] - $x['cost']; uasort( $cu, fn( $a, $b ) => $pr( $b ) <=> $pr( $a ) ); uasort( $fara, fn( $a, $b ) => $b['vanzari'] <=> $a['vanzari'] ); usort( $com, fn( $a, $b ) => array( $a['zi'], $a['id'], $a['fel'] ) <=> array( $b['zi'], $b['id'], $b['fel'] ) ); return array( $t, $cu, $fara, $com );
}
/** Cat la suta din vanzari e profit. Null cand nu s-a vandut nimic. */
function mro_profit_marja( int $vanzari, int $cost ): ?float { return $vanzari > 0 ? round( 100 * ( $vanzari - $cost ) / $vanzari, 1 ) : null; }

/** Scrie in comenzile vandute in luna aceea pretul de achizitie de acum. Intoarce cate randuri s-au schimbat. */
function mro_profit_pune_acum( string $luna ): int {
	$n = 0; foreach ( mro_vanzari_luna( $luna ) as list( $o, $fel ) ) { if ( 'vanzare' !== $fel ) { continue; } foreach ( $o->get_items() as $id => $i ) { $p = $i->get_product(); $c = $p ? mro_cost( $p ) : 0; if ( $c > 0 && $c !== mro_profit_tinut( $i ) ) { wc_update_order_item_meta( $id, '_mro_cost', wc_format_decimal( $c ) ); ++$n; } } } return $n;
}

/** Foile fisierului Excel: sumele lunii, produsele, cele fara pret de achizitie, comenzile. */
function mro_profit_foi( string $nume, array $t, array $cu, array $fara, array $com ): array {
	$l = fn( int $b ) => round( $b / 100, 2 ); $v = $t['vanzari'] + $t['returnat']; $foi = array( 'Profit' => array( array( $nume, wc_tax_enabled() ? 'Lei, fără TVA' : 'Lei' ), array( 'Vânzări', $l( $t['vanzari'] ) ), array( 'Returnat', $l( $t['returnat'] ) ), array( 'Preț de achiziție', $l( -$t['cost'] ) ), array( 'Profit', $l( $v - $t['cost'] ) ), array( 'Marjă, %', mro_profit_marja( $v, $t['cost'] ) ), array( 'Vânzări fără preț de achiziție', $l( $t['fara'] ) ), array( 'Transport și alte taxe încasate', $l( $t['alte'] ) ), array( 'Carduri cadou vândute', $l( $t['carduri'] ) ) ) );
	$foi['Produse'] = array( array( 'Cod', 'Produs', 'Bucăți', 'Vânzări', 'Preț de achiziție', 'Profit', 'Marjă, %' ) ); foreach ( $cu as $x ) { $foi['Produse'][] = array( $x['cod'], $x['nume'], $x['bucati'], $l( $x['vanzari'] ), $l( $x['cost'] ), $l( $x['vanzari'] - $x['cost'] ), mro_profit_marja( $x['vanzari'], $x['cost'] ) ); }
	if ( $fara ) { $foi['Fără preț de achiziție'] = array( array( 'Cod', 'Produs', 'Bucăți', 'Vânzări' ) ); foreach ( $fara as $x ) { $foi['Fără preț de achiziție'][] = array( $x['cod'], $x['nume'], $x['bucati'], $l( $x['vanzari'] ) ); } }
	$foi['Comenzi'] = array( array( 'Data', 'Comanda', 'Document', 'Vânzări', 'Preț de achiziție', 'Profit' ) ); foreach ( $com as $x ) { $foi['Comenzi'][] = array( new DateTimeImmutable( $x['zi'] ), $x['nr'], $x['fel'], $l( $x['vanzari'] ), $l( $x['cost'] ), $l( $x['vanzari'] - $x['cost'] ) ); } return $foi;
}
