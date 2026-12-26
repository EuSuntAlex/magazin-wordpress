<?php
/**
 * Comanda cu produsele noi. Se face cand accepti schimbul, ca sa le puna deoparte din stoc, si asteapta „în așteptare” pana ajung cele vechi. Atunci randul
 * schimbat iese din comanda veche ca o rambursare fara bani, iar comanda noua, de aceeasi valoare, intra in lucru: totalul, TVA-ul si facturile raman drepte.
 * Pe comanda noua: _mro_schimb_din e comanda veche, _mro_schimb_gata e ziua in care au ajuns produsele vechi. Pe retur: schimb, noua, trimite.
 */
defined( 'ABSPATH' ) || exit;
if ( function_exists( 'mro_schimb_noua' ) ) { return; }

function mro_schimb_noua( array $r ): ?WC_Order { $n = empty( $r['noua'] ) ? null : wc_get_order( (int) $r['noua'] ); return $n instanceof WC_Order && ! $n->has_status( 'trash' ) ? $n : null; }
/** Comanda din care vine schimbul. */
function mro_schimb_veche( WC_Order $n ): ?WC_Order { $o = mro_e_schimb( $n ) ? wc_get_order( (int) $n->get_meta( '_mro_schimb_din' ) ) : null; return $o instanceof WC_Order ? $o : null; }
/** Produsele noi au plecat deja spre client? Atunci comanda lor nu se mai anuleaza si nu se mai schimba. */
function mro_schimb_plecata( WC_Order $n ): bool { return $n->has_status( array( 'expediata', 'completed', 'refuzata', 'returnata' ) ) || mro_expediata( $n ); }
/** Asteapta produsele vechi? */
function mro_schimb_asteapta( WC_Order $n ): bool { return mro_schimb_neincheiat( $n ) && $n->has_status( 'on-hold' ); }
/** Cat face fiecare rand schimbat, pe net si TVA, ca intr-o rambursare. Aceleasi sume ies din comanda veche si intra in cea noua. */
function mro_schimb_randuri( WC_Order $o, array $q ): array { if ( ! function_exists( 'mro_retur_socoteala' ) ) { return array(); } $s = array( 'sgr' => array() ) + mro_retur_socoteala( $o, $q ); return mro_retur_randuri( $o, $q, $s, false, min( mro_retur_bani( $o->get_remaining_refund_amount() ), array_sum( $s['produse'] ) ) ); }

/** Randul din comanda noua primeste cantitatea si sumele astea. */
function mro_schimb_scrie_rand( WC_Order_Item_Product $i, array $x ): void { $i->set_quantity( $x['qty'] ); $i->set_subtotal( $x['refund_total'] ); $i->set_total( $x['refund_total'] ); $i->set_taxes( array( 'total' => $x['refund_tax'], 'subtotal' => $x['refund_tax'] ) ); }
function mro_schimb_total( WC_Order $n ): void { $n->update_taxes(); $n->calculate_totals( false ); }

/** Face comanda: aceeasi adresa, aceeasi livrare, fara cost, produsele noi la pretul platit pentru cele vechi. */
function mro_schimb_fa( WC_Order $o, array $r ): WC_Order {
	$n = new WC_Order(); $n->set_created_via( 'schimb' ); $n->set_status( 'pending' ); $n->set_customer_id( $o->get_customer_id() ); $n->set_currency( $o->get_currency() ); $n->set_prices_include_tax( $o->get_prices_include_tax() ); $n->set_billing_address( $o->get_address( 'billing' ) ); $n->set_shipping_address( $o->get_address( 'shipping' ) );
	$n->set_customer_note( $o->get_customer_note() ); $n->set_payment_method( 'other' ); $n->set_payment_method_title( 'Schimb' ); $n->update_meta_data( '_mro_schimb_din', $o->get_id() );
	foreach ( array_merge( array( '_billing_tip', '_billing_cui', '_billing_reg_com', '_mro_limba', '_sameday_shipping_locker_id', '_sameday_shipping_hd_address' ), mro_curier_al( $o )?->mete ?? array() ) as $k ) { if ( $o->get_meta( $k ) ) { $n->update_meta_data( $k, $o->get_meta( $k ) ); } }
	foreach ( mro_schimb_randuri( $o, array_intersect_key( $r['acc'], $r['schimb'] ) ) as $id => $x ) {
		$i = new WC_Order_Item_Product(); $i->set_product( wc_get_product( $r['schimb'][ $id ] ) ); $i->set_tax_class( $o->get_item( $id )->get_tax_class() ); mro_schimb_scrie_rand( $i, $x ); $i->add_meta_data( '_mro_in_locul', $id, true ); $n->add_item( $i );
	}
	foreach ( $o->get_shipping_methods() as $s ) { $c = clone $s; $c->set_id( 0 ); $c->set_total( 0 ); $c->set_taxes( array( 'total' => array() ) ); foreach ( array( 'Items', __( 'Items', 'woocommerce' ) ) as $k ) { $c->delete_meta_data( $k ); } $n->add_item( $c ); }
	$n->save(); mro_schimb_total( $n ); return $n;
}

/** Inainte sa accepti: produsele cerute mai sunt in stoc? Pe retur raman schimburile asa cum le-ai lasat in caseta. */
function mro_schimb_verifica_acceptarea( $r, WC_Order $o, array $x ) {
	if ( is_wp_error( $r ) ) { return $r; } $s = is_array( $x['schimb'] ?? null ) ? $x['schimb'] + ( $r['schimb'] ?? array() ) : ( $r['schimb'] ?? array() ); $s = mro_schimb_verifica( $o, $r['acc'], $s, true ); if ( is_wp_error( $s ) ) { return $s; }
	$r['schimb'] = $s; $c = $x['trimite'] ?? mro_set( 'schimb-produs', 'cand' ); $r['trimite'] = $s && 'acum' === $c && $o->get_date_paid() ? 'acum' : 'dupa'; return $r; // cat timp comanda veche nu e incasata, produsele noi nu pleaca
}
/** Schimbul e acceptat: comanda noua pune produsele deoparte sau, daca ai ales asa, porneste imediat. */
function mro_schimb_la_acceptare( $r, WC_Order $o ) {
	if ( is_wp_error( $r ) || empty( $r['schimb'] ) ) { return $r; } $n = mro_schimb_fa( $o, $r ); $r['noua'] = $n->get_id(); $nr = $o->get_order_number();
	$n->update_status( 'acum' === $r['trimite'] ? 'processing' : 'on-hold', "Produsele noi pentru schimbul din comanda #$nr. " . ( 'acum' === $r['trimite'] ? 'Pleacă acum, fără să aștepte produsele vechi.' : 'Așteaptă produsele vechi.' ) ); return $r;
}

/** Randurile schimbate ies din comanda veche: o rambursare de aceeasi valoare, fara ca banii sa plece undeva. */
function mro_schimb_scade( WC_Order $o, WC_Order $n, array $randuri ) {
	$suma = array_sum( array_map( fn( $x ) => mro_retur_bani( $x['refund_total'] ) + array_sum( array_map( 'mro_retur_bani', $x['refund_tax'] ) ), $randuri ) ) / 100; $semn = function ( $f ) use ( $n ) { $f->update_meta_data( '_mro_schimb', $n->get_id() ); }; $partial = fn( $p, $id ) => $id === $o->get_id() ? true : $p;
	add_action( 'woocommerce_create_refund', $semn ); add_filter( 'woocommerce_order_is_partially_refunded', $partial, 10, 2 ); mro_retur_lucreaza( true ); // comanda isi pastreaza starea si cand iese tot din ea
	try { $f = wc_create_refund( array( 'order_id' => $o->get_id(), 'amount' => $suma, 'reason' => 'Schimb cu comanda ' . $n->get_order_number(), 'line_items' => $randuri, 'refund_payment' => false, 'restock_items' => false ) ); }
	finally { mro_retur_lucreaza( false ); remove_action( 'woocommerce_create_refund', $semn ); remove_filter( 'woocommerce_order_is_partially_refunded', $partial, 10 ); }
	return is_wp_error( $f ) ? new WP_Error( 'schimb', 'Schimbul nu s-a putut trece în comandă: ' . $f->get_error_message() ) : true;
}

/** Comanda noua ramane cu bucatile care au un produs vechi ajuns la tine; restul se intorc in stoc. */
function mro_schimb_potriveste( WC_Order $n, array $randuri ): void {
	foreach ( $n->get_items() as $id => $i ) {
		$x = $randuri[ (int) $i->get_meta( '_mro_in_locul' ) ] ?? null; $minus = $i->get_quantity() - ( $x['qty'] ?? 0 ); if ( $minus > 0 ) { mro_retur_stoc( $n, array( $id => $minus ) ); }
		if ( ! $x ) { $n->remove_item( $id ); continue; } $i = $n->get_item( $id, false ); mro_schimb_scrie_rand( $i, $x ); $i->save();
	}
	$n->save(); mro_schimb_total( $n );
}

/** Schimbul e facut: randurile vechi ies din comanda lor, iar cea noua intra in lucru, cu bucatile care au un produs vechi ajuns la tine. */
function mro_schimb_incheie( WC_Order $o, WC_Order $n, array $q ) {
	$l = mro_schimb_randuri( $o, $q ); $e = mro_schimb_scade( $o, $n, $l ); if ( is_wp_error( $e ) ) { return $e; } if ( ! mro_schimb_plecata( $n ) ) { mro_schimb_potriveste( $n, $l ); $n = wc_get_order( $n->get_id() ); }
	$n->update_meta_data( '_mro_schimb_gata', time() ); if ( $n->get_date_paid() ) { $n->set_date_paid( time() ); } $n->save(); // aceeasi zi ca rambursarea din comanda veche, ca luna sa iasa zero
	if ( $n->has_status( 'on-hold' ) ) { $n->update_status( 'processing', 'Au ajuns produsele vechi din comanda #' . $o->get_order_number() . '.' ); } return true;
}

/** Au ajuns produsele vechi. Intoarce returul cu schimburile facute sau WP_Error, caz in care nu s-a miscat nimic. */
function mro_schimb_primeste( WC_Order $o, array $r, array $x ) {
	$n = mro_schimb_noua( $r ); $bani = array_filter( is_array( $x['schimb'] ?? null ) ? array_intersect_key( $x['schimb'], $r['schimb'] ) : array(), fn( $v ) => ! $v ); $nr = $o->get_order_number();
	if ( $bani && $n && mro_schimb_plecata( $n ) ) { return new WP_Error( 'schimb', 'Produsele noi au plecat deja, în comanda #' . $n->get_order_number() . ', deci rândul rămâne pe schimb. Banii îi poți da după ce se întorc ele.' ); }
	$r['schimb'] = array_diff_key( $r['schimb'], $bani ); $q = array_intersect_key( $r['pri'], $r['schimb'] );
	// Comanda noua anulata de tine intre timp, produse trecute pe bani sau care nu au ajuns: nu mai e nimic de trimis.
	if ( ! $n || $n->has_status( array( 'cancelled', 'failed' ) ) || ! $q ) { if ( $n ) { mro_schimb_anuleaza( $n, 'Produsele vechi nu au ajuns sau clientul primește banii înapoi.' ); } $r['schimb'] = array(); return $r; }
	if ( ! $o->get_date_paid() ) { return new WP_Error( 'schimb', "Comanda #$nr nu e încasată încă, deci produsele noi nu pot pleca. Treci-o în „Finalizată” după ce ai banii de la curier, apoi apasă din nou." ); }
	$e = mro_schimb_incheie( $o, $n, $q ); if ( is_wp_error( $e ) ) { return $e; } $r['schimb'] = array_intersect_key( $r['schimb'], $q ); return $r;
}

/** Comanda veche s-a intors sau s-a anulat cu totul, deci schimbul cade: comanda noua se anuleaza, iar returul ramane pe bani. Daca produsele noi au plecat deja, schimbul e facut. */
function mro_schimb_renunta( WC_Order $o, array $r, string $de_ce ): array {
	$n = mro_schimb_noua( $r ); $ram = mro_retur_ramase( $o ); $q = array(); foreach ( array_intersect_key( $r['acc'], $r['schimb'], $ram ) as $id => $c ) { $q[ $id ] = min( $c, $ram[ $id ] ); }
	if ( $n && $q && mro_schimb_neincheiat( $n ) && mro_schimb_plecata( $n ) ) { if ( $o->get_date_paid() ) { mro_schimb_incheie( $o, $n, $q ); } } elseif ( $n ) { mro_schimb_anuleaza( $n, $de_ce ); }
	$r['schimb'] = array(); return $r;
}
function mro_schimb_anuleaza( WC_Order $n, string $de_ce ): void { if ( mro_schimb_neincheiat( $n ) && ! mro_schimb_plecata( $n ) && ! $n->has_status( array( 'cancelled', 'refunded' ) ) ) { $n->update_status( 'cancelled', "Schimbul nu mai are loc. $de_ce" ); } }

/** Returul s-a inchis altfel decat prin schimb (refuzat, renuntat, bani dati din butonul WooCommerce): produsele noi se intorc in stoc. */
function mro_schimb_dupa_inchidere( WC_Order $o, array $r ): void {
	if ( ! empty( $r['noua'] ) && ! in_array( $r['pas'], array( 'cerut', 'acceptat', 'primit', 'schimbat' ), true ) && $n = mro_schimb_noua( $r ) ) { mro_schimb_anuleaza( $n, 'refuzat' === $r['pas'] ? 'L-ai refuzat.' : ( 'renuntat' === $r['pas'] ? 'Clientul a renunțat.' : 'Clientul a primit banii înapoi.' ) ); }
}
