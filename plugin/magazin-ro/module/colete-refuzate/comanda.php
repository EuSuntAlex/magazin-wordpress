<?php
/** La comanda: rambursul dispare pentru numerele oprite. Se vede cum scrii telefonul, iar la trimitere se verifica din nou. */
defined( 'ABSPATH' ) || exit;
if ( function_exists( 'mro_refuz_tel_acum' ) ) { return; }

/** Telefonul celui care comanda acum: din comanda de platit, din formularul trimis, din cel in lucru sau, la prima deschidere a paginii, cel stiut. */
function mro_refuz_tel_acum(): string {
	$o = is_checkout_pay_page() ? wc_get_order( absint( get_query_var( 'order-pay' ) ) ) : null; if ( $o instanceof WC_Order ) { return mro_refuz_tel( $o->get_billing_phone() ); }
	if ( isset( $_POST['billing_phone'] ) ) { return mro_refuz_tel( mro_cere( 'billing_phone' ) ); } // phpcs:ignore
	if ( isset( $_POST['post_data'] ) && is_string( $_POST['post_data'] ) ) { wp_parse_str( wp_unslash( $_POST['post_data'] ), $x ); return mro_refuz_tel( is_string( $x['billing_phone'] ?? null ) ? $x['billing_phone'] : '' ); } // phpcs:ignore
	return mro_refuz_tel( WC()->customer ? (string) WC()->customer->get_billing_phone() : '' );
}

/** Comanda se trimite chiar acum? Pagina aratata dupa o trimitere gresita, fara JavaScript, nu mai e o trimitere. */
function mro_refuz_se_trimite(): bool { return did_action( 'woocommerce_before_checkout_process' ) && ( wp_doing_ajax() || doing_action( 'wp_loaded' ) ); }

/** Rambursul e oprit pentru comanda de acum? Cine ridica de la magazin poate plati acolo: niciun curier nu face drumul degeaba. */
function mro_refuz_oprit(): bool {
	static $stiu = array(); $acum = mro_refuz_se_trimite(); $o = is_checkout_pay_page() ? wc_get_order( absint( get_query_var( 'order-pay' ) ) ) : null;
	if ( ! mro_refuz_sunt() || ( $o instanceof WC_Order ? mro_e_ridicare( $o ) : str_starts_with( mro_livrare_aleasa(), 'local_pickup' ) ) ) { return false; } $t = mro_refuz_tel_acum(); $k = $t . ( $acum ? '!' : '' ); if ( '' === $t || isset( $stiu[ $k ] ) ) { return $stiu[ $k ] ?? false; }
	// Pagina raspunde la orice numar scris in ea sau ramas in sesiune. Ca sa nu se poata afla ale cui colete s-au intors, dupa 20 de numere diferite pe ora nu mai spune nimic; la trimitere, comanda tot se opreste.
	if ( ! $acum && ! $o instanceof WC_Order && WC()->session && WC()->session->get( 'mro_refuz_tel' ) !== $t ) { if ( mro_prea_des( 'refuz', 20, HOUR_IN_SECONDS ) ) { return $stiu[ $k ] = false; } WC()->session->set( 'mro_refuz_tel', $t ); }
	return $stiu[ $k ] = mro_refuz_pana( $t ) > 0;
}
function mro_refuz_mesaj(): string { $t = mro_firma( 'telefon' ); return $t ? "Plata la livrare nu e disponibilă pentru acest număr de telefon. Alege altă plată sau sună-ne la $t." : 'Plata la livrare nu e disponibilă pentru acest număr de telefon. Alege altă plată.'; }

function mro_refuz_porneste_comanda(): void {
	$cod = fn() => 'yes' === ( WC()->payment_gateways()->payment_gateways()['cod']->enabled ?? 'no' );
	add_filter( 'woocommerce_available_payment_gateways', function ( $g ) { if ( isset( $g['cod'] ) && ! is_admin() && mro_refuz_oprit() ) { unset( $g['cod'] ); } return $g; }, 20 );
	add_filter( 'mro_ramburs_oprit', fn( $x ) => $x || mro_refuz_oprit() ); // taxa pleaca odata cu el
	// Clasa pe care o asculta WooCommerce: cand telefonul se schimba, reface platile si totalul. Fara niciun refuz in magazin, nu e nevoie.
	add_filter( 'woocommerce_billing_fields', function ( $f ) { if ( isset( $f['billing_phone'] ) && mro_refuz_sunt() ) { $f['billing_phone']['class'] = array_merge( (array) ( $f['billing_phone']['class'] ?? array() ), array( 'update_totals_on_change' ) ); } return $f; }, 40 );
	add_action( 'woocommerce_checkout_before_terms_and_conditions', fn() => $cod() && mro_refuz_oprit() ? print '<p class="mro-refuz" role="status">' . esc_html( mro_refuz_mesaj() ) . '</p>' : null, 5 );
	// Ultimul, dupa verificarile celorlalte functii. Cat formularul are alta greseala, de plata nu se spune nimic, la niciun numar: altfel s-ar putea incerca oricate, fara sa se faca vreo comanda.
	add_action( 'woocommerce_after_checkout_validation', function ( $d, $e ) {
		if ( 'cod' !== ( $d['payment_method'] ?? '' ) || ! $e->get_error_messages( 'payment' ) ) { return; }
		$alta = count( $e->get_error_codes() ) > 1 || wc_notice_count( 'error' ) || ! empty( $d['woocommerce_checkout_update_totals'] ); if ( ! $alta && ! mro_refuz_oprit() ) { return; } $e->remove( 'payment' ); if ( ! $alta ) { $e->add( 'payment', mro_refuz_mesaj() ); }
	}, 999, 2 );
}
