<?php
/**
 * Doua comenzi in acelasi colet. Una e platita deja, deci nu se mai pot uni: raman separate, fiecare cu plata si factura ei, dar pleaca impreuna. AWB-ul se
 * face dintr-una singura, cea cu ramburs daca exista, ca banii sa fie cei buni. Cealalta tine _mro_colet_cu (unde e AWB-ul), prima tine _mro_colet_are.
 */
defined( 'ABSPATH' ) || exit;
if ( function_exists( 'mro_colet_leaga' ) ) { return; }

function mro_colet_are( WC_Order $o ): array { return array_values( array_filter( array_map( 'intval', (array) ( $o->get_meta( '_mro_colet_are' ) ?: array() ) ) ) ); }
/** Celelalte comenzi din coletul ei. */
function mro_colet_frati( WC_Order $o ): array { $c = (int) $o->get_meta( '_mro_colet_cu' ); $m = $c ? wc_get_order( $c ) : $o; return $m instanceof WC_Order ? array_values( array_filter( array_map( 'wc_get_order', array_diff( array_merge( array( $m->get_id() ), mro_colet_are( $m ) ), array( $o->get_id() ) ) ) ) ) : array(); }

/** De ce nu se pot pune in acelasi colet. Gol = se pot. */
function mro_colet_nu( WC_Order $o, WC_Order $x ): string {
	foreach ( array( $o, $x ) as $c ) { if ( ! $c->has_status( 'processing' ) ) { return 'Comanda #' . $c->get_order_number() . ' își așteaptă încă plata. După ce vine, le poți pune în același colet.'; } if ( 'yes' === $c->get_meta( '_order_withdrawal_requested' ) || $c->get_meta( '_mro_retururi' ) ) { return 'Comanda #' . $c->get_order_number() . ' are un retur.'; } }
	if ( mro_e_ridicare( $o ) !== mro_e_ridicare( $x ) ) { return 'Una se ridică de la magazin, cealaltă pleacă prin curier.'; }
	$cap = mro_colet_cap( $o, $x ); $alta = $cap->get_id() === $o->get_id() ? $x : $o; return mro_colet_are( $alta ) ? 'Comanda #' . $alta->get_order_number() . ' are deja AWB-ul pentru alt colet pus împreună. Apasă întâi acolo „Trimite-le separat”.' : '';
}
/** Comanda din care se face AWB-ul: cea cu ramburs, altfel cea deschisa. */
function mro_colet_cap( WC_Order $o, WC_Order $x ): WC_Order { return ! mro_uneste_platita( $x ) && mro_uneste_platita( $o ) ? $x : $o; }

function mro_colet_leaga( WC_Order $o, WC_Order $x, bool $fara ) {
	if ( ! mro_dubla_libera( $o ) || ! mro_dubla_libera( $x ) || $o->get_id() === $x->get_id() ) { return new WP_Error( 'colet', 'Una dintre comenzi s-a schimbat între timp. Reîncarcă pagina.' ); } $nu = mro_uneste_nu( $o, $x ) ? mro_colet_nu( $o, $x ) : 'Niciuna nu e plătită încă: unește-le într-o singură comandă.'; if ( $nu ) { return new WP_Error( 'colet', $nu ); }
	$cap = mro_colet_cap( $o, $x ); $alta = $cap->get_id() === $o->get_id() ? $x : $o; $semn = (string) $o->get_meta( '_mro_dubla' ); $mai = '';
	// Livrarea e platita la cealalta comanda. La ramburs inca se poate scoate; ce s-a platit deja se da inapoi din butonul WooCommerce.
	if ( $fara && ! mro_uneste_platita( $cap ) && mro_uneste_bani( $cap->get_shipping_methods() ) > 0 ) { foreach ( $cap->get_shipping_methods() as $s ) { $s->set_total( 0 ); $s->set_taxes( array( 'total' => array() ) ); $s->save(); } $cap->update_taxes(); $cap->calculate_totals( false ); $mai = ' Am scos livrarea de aici: e plătită la cealaltă.'; }
	$cap->update_meta_data( '_mro_colet_are', array_values( array_unique( array_merge( mro_colet_are( $cap ), array( $alta->get_id() ) ) ) ) ); $cap->save(); $alta->update_meta_data( '_mro_colet_cu', $cap->get_id() ); $alta->delete_meta_data( '_mro_dubla' ); $alta->save();
	$cap->add_order_note( "În același colet pleacă și comanda #{$alta->get_order_number()}. AWB-ul se face de aici.$mai", 0, true ); $alta->add_order_note( "Pleacă în același colet cu comanda #{$cap->get_order_number()}. AWB-ul se face acolo.", 0, true );
	mro_dubla_curata( $semn ); $cap = wc_get_order( $cap->get_id() ); mro_uneste_email( $cap, $alta, 'colet' ); if ( ! mro_dubla_ale( $cap ) ) { mro_dubla_porneste_awb( $cap ); }
	if ( $mai && function_exists( 'mro_factura_activa' ) && mro_activ( 'facturi' ) && mro_facturi_merg() && mro_factura_activa( $cap ) ) { mro_factura_acum( $cap, array( 'refa', 'ceruta' ) ); } return true;
}
/** Fiecare cu AWB-ul ei. $ramane = comanda care nu mai pleaca nicaieri si nu are nevoie de AWB. */
function mro_colet_desface( WC_Order $o, string $nota, int $ramane = 0 ): void {
	$l = array_merge( array( $o ), mro_colet_frati( $o ) ); foreach ( $l as $x ) { if ( $x->get_meta( '_mro_colet_are' ) || $x->get_meta( '_mro_colet_cu' ) ) { $x->delete_meta_data( '_mro_colet_are' ); $x->delete_meta_data( '_mro_colet_cu' ); $x->save(); } if ( $x->get_id() !== $ramane ) { $x->add_order_note( $nota ); mro_dubla_porneste_awb( $x ); } }
}

function mro_colet_porneste(): void {
	add_filter( 'mro_awb', function ( $a, $o ) { $c = $a ? 0 : (int) $o->get_meta( '_mro_colet_cu' ); $m = $c ? wc_get_order( $c ) : null; $n = $m instanceof WC_Order && function_exists( 'mro_awb_al' ) ? mro_awb_al( $m ) : array( '', '' ); return $n[0] ? $n : $a; }, 20, 2 );
	add_filter( 'mro_colet', function ( $v, $o ) { $c = $v ? 0 : (int) $o->get_meta( '_mro_colet_cu' ); $m = $c ? wc_get_order( $c ) : null; return $m instanceof WC_Order ? $m->get_meta( '_mro_colet' ) : $v; }, 10, 2 );
	add_filter( 'mro_pregatire_note', function ( $l, $o ) { $n = implode( ', ', array_map( fn( $x ) => $x->get_order_number(), mro_colet_frati( $o ) ) ); return $n ? array_merge( $l, array( "Același colet cu comanda $n." ) ) : $l; }, 10, 2 );
	add_action( 'woocommerce_order_status_changed', function ( $id, $din, $in, $o ) {
		if ( in_array( $in, array( 'cancelled', 'refunded', 'failed' ), true ) ) {
			if ( mro_colet_are( $o ) ) { mro_colet_desface( $o, "Comanda #{$o->get_order_number()}, cu care era în același colet, nu mai pleacă. Asta rămâne cu coletul ei.", $id ); }
			elseif ( $m = wc_get_order( (int) $o->get_meta( '_mro_colet_cu' ) ) ) { $m->update_meta_data( '_mro_colet_are', array_values( array_diff( mro_colet_are( $m ), array( $id ) ) ) ); $m->save(); $m->add_order_note( "Comanda #{$o->get_order_number()} nu mai pleacă în coletul ăsta." ); $o->delete_meta_data( '_mro_colet_cu' ); $o->save(); } return;
		}
		// Un singur colet, deci aceeasi soarta: plecat, livrat, refuzat, intors.
		if ( in_array( $in, array( 'expediata', 'completed', 'refuzata', 'returnata' ), true ) ) { foreach ( array_filter( array_map( 'wc_get_order', mro_colet_are( $o ) ) ) as $x ) { if ( ! $x->has_status( array( $in, 'cancelled', 'refunded' ) ) ) { $x->update_status( $in, "Ca la comanda #{$o->get_order_number()}, cu care e în același colet." ); } } }
	}, 60, 4 );
}
