<?php
/**
 * Oferta acceptata sta in cos ca un intreg: preturile, cantitatile si transportul sunt cele convenite. Pe linia din cos e doar numarul ofertei; pretul se
 * citeste din oferta la fiecare pagina, deci o corectura facuta de magazin se vede imediat, iar o oferta expirata nu se mai poate comanda.
 */
defined( 'ABSPATH' ) || exit;
if ( function_exists( 'mro_oferta_in_cos' ) ) { return; }

/** Ce are oferta, fara preturi: daca magazinul schimba produsele sau bucatile, cosul trebuie refacut. */
function mro_oferta_hash( object $r ): string { return substr( md5( wp_json_encode( array_map( fn( $l ) => array( $l['p'], $l['q'] ), $r->linii ) ) ), 0, 12 ); }
/** De ce nu se mai poate comanda; gol cand e buna. Cat timp plata comenzii ei nu a reusit, clientul o incearca din nou din acelasi cos. */
function mro_oferta_de_ce_nu( ?object $r ): string {
	if ( ! $r ) { return 'Oferta nu mai există. Scrie-ne și îți facem alta.'; } $s = mro_oferta_stare( $r ); if ( 'trimisa' === $s ) { return ''; } if ( 'expirata' === $s ) { return 'Oferta a expirat. Scrie-ne dacă o mai vrei.'; }
	if ( 'comanda' === $s ) { $o = WC()->session && (int) $r->comanda === (int) WC()->session->get( 'order_awaiting_payment' ) ? wc_get_order( (int) $r->comanda ) : null; return $o && $o->has_status( array( 'pending', 'failed' ) ) ? '' : 'Ai comandat deja produsele din oferta asta.'; }
	return 'Oferta nu mai e valabilă. Scrie-ne și îți facem alta.';
}
/** Linia din oferta a unei linii din cos, daca e de acolo si oferta e neschimbata. */
function mro_oferta_linie( array $x ): ?array { $r = empty( $x['mro_oferta'] ) ? null : mro_oferta( (int) $x['mro_oferta'] ); return $r && mro_oferta_hash( $r ) === ( $x['mro_oferta_h'] ?? '' ) ? $r->linii[ $x['mro_oferta_l'] ?? -1 ] ?? null : null; }
/** Oferta din cos. $singura = doar daca nu mai e nimic pe langa ea. */
function mro_oferta_din( array $linii, bool $singura = false ): ?object { $n = array_unique( array_map( fn( $x ) => (int) ( $x['mro_oferta'] ?? 0 ), $linii ) ); $a = array_filter( $n ); return $a && ( ! $singura || 1 === count( $n ) ) ? mro_oferta( (int) reset( $a ) ) : null; }

/** Scoate oferta din cos, fara sa se poata pune la loc numai o parte din ea. */
function mro_oferta_scoate( WC_Cart $c ): void { $GLOBALS['mro_oferta_scoate'] = true; foreach ( $c->get_cart() as $k => $x ) { if ( ! empty( $x['mro_oferta'] ) ) { $c->remove_cart_item( $k ); unset( $c->removed_cart_contents[ $k ] ); } } unset( $GLOBALS['mro_oferta_scoate'] ); }
/** Pune toata oferta in cos, langa ce mai e acolo. Daca un produs nu intra, nu intra niciunul. */
function mro_oferta_in_cos( object $r ) {
	$m = mro_oferta_de_ce_nu( $r ); if ( $m ) { return new WP_Error( 'oferta', $m ); } $c = WC()->cart; mro_oferta_scoate( $c ); $inainte = wc_get_notices(); wc_clear_notices();
	foreach ( $r->linii as $i => $l ) {
		$p = wc_get_product( $l['p'] ); $v = $p && $p->is_type( 'variation' );
		if ( $p && $c->add_to_cart( $v ? $p->get_parent_id() : $p->get_id(), $l['q'], $v ? $p->get_id() : 0, $v ? $p->get_variation_attributes() : array(), array( 'mro_oferta' => (int) $r->id, 'mro_oferta_l' => $i, 'mro_oferta_h' => mro_oferta_hash( $r ) ) ) ) { continue; }
		unset( $GLOBALS['mro_oferta_acum'] ); $e = wc_get_notices( 'error' ); mro_oferta_scoate( $c ); wc_set_notices( $inainte ); return new WP_Error( 'produs', trim( wp_strip_all_tags( $e[0]['notice'] ?? '' ) ) ?: 'Un produs din ofertă nu mai e disponibil. Scrie-ne și îți facem alta.' );
	}
	wc_set_notices( $inainte ); $c->calculate_totals(); return true;
}

function mro_oferta_porneste_cosul(): void {
	$are = fn( $x ) => is_array( $x ) && ! empty( $x['mro_oferta'] );
	// Orice drum pana in cos trece pe aici: butonul din oferta sau cosul refacut din email. O oferta care nu mai e buna se opreste cu mesajul ei.
	add_filter( 'woocommerce_add_cart_item_data', function ( $d ) use ( $are ) { unset( $GLOBALS['mro_oferta_acum'] ); if ( $are( $d ) ) { $m = mro_oferta_linie( $d ) ? mro_oferta_de_ce_nu( mro_oferta( (int) $d['mro_oferta'] ) ) : 'Oferta s-a schimbat între timp. Deschide din nou linkul din email.'; if ( $m ) { throw new Exception( esc_html( $m ) ); } $GLOBALS['mro_oferta_acum'] = true; } return $d; }, 1 );
	add_action( 'woocommerce_add_to_cart', function () { unset( $GLOBALS['mro_oferta_acum'] ); }, 1 );
	$pune = function ( $x ) use ( $are ) { $l = $are( $x ) ? mro_oferta_linie( $x ) : null; if ( $l && ( $x['data'] ?? null ) instanceof WC_Product ) { mro_pret_linie( $x['data'], array( 'fix' => (float) $l['pret'] ) ); $x['quantity'] = $l['q']; } return $x; };
	foreach ( array( 'woocommerce_add_cart_item', 'woocommerce_get_cart_item_from_session' ) as $h ) { add_filter( $h, $pune ); }
	// Oferta expirata, comandata sau schimbata iese din cos cu totul, iar clientul afla de ce.
	add_filter( 'woocommerce_pre_remove_cart_item_from_session', function ( $da, $k, $x ) use ( $are ) {
		static $spus = false; if ( $da || ! $are( $x ) ) { return $da; } $m = mro_oferta_de_ce_nu( mro_oferta( (int) $x['mro_oferta'] ) ) ?: ( mro_oferta_linie( $x ) ? '' : 'Oferta s-a schimbat între timp. Deschide din nou linkul din email.' );
		if ( $m && ! $spus ) { $spus = true; wc_add_notice( "$m Am scos produsele ei din coș.", 'notice' ); } return (bool) $m;
	}, 10, 3 );
	add_filter( 'woocommerce_cart_item_is_purchasable', fn( $da, $k, $x, $p ) => $are( $x ) ? 'publish' === $p->get_status() : $da, 10, 4 );

	// Magazinul a promis cantitatea, deci stocul de acum nu mai opreste oferta; in panou i se spune cat are. La comanda platita mai tarziu, la fel.
	$promis = fn( $p ) => ! empty( $GLOBALS['mro_oferta_acum'] ) || isset( mro_pret_linie( $p )['fix'] ) || in_array( $p->get_id(), $GLOBALS['mro_oferta_rezerva'] ?? array(), true );
	add_filter( 'woocommerce_product_is_in_stock', fn( $da, $p ) => $da || $promis( $p ), 20, 2 ); add_filter( 'woocommerce_product_backorders_allowed', fn( $da, $id, $p ) => $da || $promis( $p ), 20, 3 );
	add_action( 'woocommerce_checkout_order_created', function ( $o ) { $GLOBALS['mro_oferta_rezerva'] = array(); foreach ( $o->get_items() as $i ) { if ( $i->get_meta( '_mro_oferta' ) ) { $GLOBALS['mro_oferta_rezerva'][] = $i->get_variation_id() ?: $i->get_product_id(); } } }, 1 ); add_action( 'woocommerce_checkout_order_created', function () { unset( $GLOBALS['mro_oferta_rezerva'] ); }, 99 );
	foreach ( array( 'woocommerce_pay_order_product_in_stock', 'woocommerce_pay_order_product_has_enough_stock' ) as $h ) { add_filter( $h, fn( $da, $p, $o ) => $da || (bool) $o->get_meta( '_mro_oferta_nr' ), 10, 3 ); }

	// Cantitatile raman cele convenite, iar un produs scos ia cu el toata oferta: pretul a fost dat pentru toate.
	add_filter( 'mro_cantitate_blocata', fn( $da, $x ) => $da || $are( $x ), 10, 2 ); add_filter( 'woocommerce_cart_item_quantity', fn( $h, $k, $x ) => $are( $x ) ? '<span class="mro-oferta-buc">' . (int) $x['quantity'] . ' buc.</span>' : $h, 20, 3 );
	add_filter( 'woocommerce_update_cart_validation', fn( $ok, $k, $x, $q ) => $ok && ( ! $are( $x ) || ! $q || (int) $q === (int) $x['quantity'] ), 10, 4 );
	add_action( 'woocommerce_cart_item_removed', function ( $k, $c ) use ( $are ) { if ( ! isset( $GLOBALS['mro_oferta_scoate'] ) && $are( $c->removed_cart_contents[ $k ] ?? null ) && mro_oferta_din( $c->get_cart() ) ) { mro_oferta_scoate( $c ); wc_add_notice( 'Prețurile din ofertă sunt pentru toate produsele ei, deci am scos-o cu totul. O găsești oricând în linkul din email.', 'notice' ); } }, 10, 2 );
	add_action( 'woocommerce_cart_item_restored', function ( $k, $c ) use ( $are ) { $x = $c->get_cart_item( $k ); $r = $are( $x ) ? mro_oferta( (int) $x['mro_oferta'] ) : null; if ( $r ) { mro_oferta_in_cos( $r ); } }, 10, 2 );
	add_filter( 'woocommerce_get_item_data', function ( $l, $x ) use ( $are ) { $r = $are( $x ) ? mro_oferta( (int) $x['mro_oferta'] ) : null; if ( $r ) { $l[] = array( 'key' => 'Preț din ofertă', 'value' => 'până pe ' . mro_oferta_pana( $r ) ); } return $l; }, 10, 2 );

	// Reducerile magazinului nu se pun peste pretul convenit.
	add_filter( 'woocommerce_coupon_is_valid_for_product', fn( $v, $p, $c, $x ) => $v && ! $are( $x ), 22, 4 );
	add_filter( 'woocommerce_coupon_error', fn( $m, $cod ) => WC_Coupon::E_WC_COUPON_NOT_APPLICABLE === (int) $cod && WC()->cart && mro_oferta_din( WC()->cart->get_cart(), true ) ? 'Cuponul nu se aplică la prețurile din ofertă.' : $m, 11, 2 );
	// Transportul convenit, cat timp in cos e doar oferta. Ridicarea personala ramane cum e.
	add_filter( 'woocommerce_cart_shipping_packages', function ( $l ) { foreach ( $l as &$x ) { $r = mro_oferta_din( $x['contents'] ?? array(), true ); if ( $r && null !== $r->transport ) { $x['mro_oferta'] = "$r->id|$r->transport"; } } return $l; } );
	add_filter( 'woocommerce_package_rates', function ( $l, $colet ) {
		if ( empty( $colet['mro_oferta'] ) ) { return $l; } $s = (float) explode( '|', $colet['mro_oferta'] )[1]; list( $net, $tva ) = mro_imparte_tva( $s, WC_Tax::get_shipping_tax_rates() ); $curier = array_filter( $l, fn( $x ) => ! in_array( $x->get_method_id(), array( 'local_pickup', 'free_shipping' ), true ) );
		foreach ( $curier as $x ) { $x->set_cost( $net ); $x->set_taxes( $s > 0 ? $tva : array() ); } return $curier ? array_filter( $l, fn( $x ) => 'free_shipping' !== $x->get_method_id() ) : $l;
	}, 60, 2 );
	add_action( 'woocommerce_check_cart_items', function () { $c = WC()->cart->get_cart(); $r = mro_oferta_din( $c ); if ( $r && null !== $r->transport && ! mro_oferta_din( $c, true ) && ( is_cart() || is_checkout() ) && ! wp_doing_ajax() && empty( $_POST ) ) { wc_add_notice( 'Transportul din ofertă e doar pentru produsele ei. Cu altele în coș, se calculează ca de obicei.', 'notice' ); } } ); // phpcs:ignore

	// Comanda: tine minte oferta, iar oferta se inchide. O comanda anulata o redeschide.
	add_filter( 'woocommerce_checkout_get_value', function ( $v, $camp ) {
		if ( null !== $v || ! str_starts_with( $camp, 'billing_' ) ) { return $v; } $r = WC()->cart ? mro_oferta_din( WC()->cart->get_cart() ) : null; if ( ! $r ) { return $v; } $k = substr( $camp, 8 ); $are = is_callable( array( WC()->customer, "get_$camp" ) ) ? WC()->customer->{"get_$camp"}() : ''; $n = explode( ' ', trim( $r->nume ), 2 );
		return $are ?: ( array( 'first_name' => $n[0], 'last_name' => $n[1] ?? '', 'email' => $r->email, 'phone' => $r->telefon, 'company' => $r->firma, 'cui' => $r->cui, 'tip' => $r->firma && $r->cui ? 'pj' : null )[ $k ] ?? '' ) ?: $v;
	}, 10, 2 );
	add_action( 'woocommerce_after_checkout_validation', function ( $d, $e ) { $r = mro_oferta_din( WC()->cart->get_cart() ); $m = $r ? mro_oferta_de_ce_nu( mro_oferta( (int) $r->id, true ) ) : ''; if ( $m ) { $e->add( 'mro_oferta', $m ); } }, 10, 2 );
	add_action( 'woocommerce_checkout_create_order_line_item', function ( $i, $k, $x ) use ( $are ) { if ( $are( $x ) ) { $i->update_meta_data( '_mro_oferta', (int) $x['mro_oferta'] ); } }, 10, 3 );
	add_action( 'woocommerce_checkout_create_order', function ( $o ) { $r = mro_oferta_din( WC()->cart->get_cart() ); if ( $r ) { $o->update_meta_data( '_mro_oferta_nr', (int) $r->id ); } else { $o->delete_meta_data( '_mro_oferta_nr' ); } } );
	add_action( 'woocommerce_checkout_order_created', function ( $o ) {
		$r = mro_oferta( (int) $o->get_meta( '_mro_oferta_nr' ) ); if ( ! $r || $o->get_id() === (int) $r->comanda ) { return; }
		if ( ! mro_oferta_ia( (int) $r->id, $o->get_id(), (int) $r->comanda ) ) { mro_opreste_comanda( $o, "din oferta #$r->id tocmai se făcuse altă comandă.", 'Ai comandat deja produsele din oferta asta.' ); } $o->add_order_note( "Din oferta #$r->id." );
	} );
	add_action( 'woocommerce_order_status_cancelled', function ( $id, $o ) { $r = mro_oferta( (int) $o->get_meta( '_mro_oferta_nr' ), true ); if ( $r && 'comanda' === $r->stare && (int) $id === (int) $r->comanda ) { mro_oferta_scrie( (int) $r->id, array( 'stare' => $r->trimis ? 'trimisa' : 'noua', 'comanda' => 0 ) ); } }, 10, 2 );
	add_filter( 'woocommerce_hidden_order_itemmeta', fn( $l ) => array_merge( $l, array( '_mro_oferta' ) ) );
	add_action( 'woocommerce_admin_order_data_after_order_details', function ( $o ) { $n = (int) $o->get_meta( '_mro_oferta_nr' ); if ( $n ) { echo '<p class="form-field form-field-wide" style="clear:both"><a href="' . esc_url( mro_oferta_panou( $n ) ) . "\">Din oferta #$n</a></p>"; } } ); // phpcs:ignore
	mro_ajax( 'oferta_accept', function () { $r = mro_oferta_din_link( mro_cere( 'oferta' ) ); if ( ! $r ) { return new WP_Error( 'link', 'Linkul nu mai e bun. Scrie-ne și îți trimitem altul.' ); } $x = mro_oferta_in_cos( $r ); return is_wp_error( $x ) ? $x : array( 'url' => wc_get_checkout_url() ); } );
}
