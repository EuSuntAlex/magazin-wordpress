<?php
/** Contul clientului si emailurile WooCommerce: ce nu tine de o functie anume. */
defined( 'ABSPATH' ) || exit;

// Meniul din cont: nume scurte, ca sa incapa pe telefon. „Descarcari” apare doar celui care are ceva de descarcat.
add_filter( 'woocommerce_account_menu_items', function ( $m ) {
	if ( isset( $m['downloads'] ) && ! wc_get_customer_available_downloads( get_current_user_id() ) ) { unset( $m['downloads'] ); }
	return array_replace( $m, array_intersect_key( array( 'dashboard' => 'Panou', 'edit-account' => 'Date cont', 'customer-logout' => 'Ieși din cont' ), $m ) );
}, 50 );

// Lista de comenzi: „Comanda 127”, nu „comandă nr.127”.
add_filter( 'woocommerce_account_orders_columns', fn( $c ) => array_replace( $c, array_intersect_key( array( 'order-number' => 'Comanda' ), $c ) ) );
add_filter( 'gettext_with_context_woocommerce', fn( $t, $o, $x ) => '#' === $o && 'hash before order number' === $x ? '' : $t, 10, 3 );

/** Comanda din emailul care se scrie acum; textele de mai jos depind de ea. */
function mro_comanda_din_email( $o = null ): ?WC_Order {
	static $c = null;
	if ( func_num_args() ) { $c = $o instanceof WC_Order ? $o : null; }
	return $c;
}
add_action( 'woocommerce_email_header', fn( $t, $e = null ) => mro_comanda_din_email( $e->object ?? null ), 1, 2 );

/** Comanda a plecat cu un curier: are AWB, scris de mana sau facut din pluginul curierului. */
function mro_expediata( ?WC_Order $o ): bool { return $o && function_exists( 'mro_awb_html' ) && mro_activ( 'awb' ) && '' !== mro_awb_html( $o ); }

// Un subiect scris de tine in WooCommerce > Setari > Emailuri ramane cum l-ai scris.
// „Finalizată” nu inseamna mereu „pe drum”: poate fi un card cadou, o ridicare personala sau o comanda deja livrata. Emailul spune ca a plecat doar cand are AWB.
foreach ( array( 'subject' => array( 'Comanda %s a plecat', 'Comanda %s e finalizată' ), 'heading' => array( 'Comanda ta a plecat', 'Comanda ta e finalizată' ) ) as $k => $x ) {
	add_filter( "woocommerce_email_{$k}_customer_completed_order", fn( $t, $o, $e = null ) => $o instanceof WC_Order && $e instanceof WC_Email && in_array( (string) $e->get_option( $k ), array( '', $e->{"get_default_$k"}() ), true ) ? sprintf( $x[ mro_expediata( $o ) ? 0 : 1 ], $o->get_order_number() ) : $t, 10, 3 );
}
add_filter( 'gettext_woocommerce', function ( $t, $o ) {
	if ( 'We have finished processing your order.' !== $o ) { return $t; }
	return mro_expediata( mro_comanda_din_email() ) ? 'Am predat coletul curierului. Îl urmărești cu linkul de mai jos.' : 'Comanda ta e finalizată. Îți mulțumim!';
}, 9, 2 );
