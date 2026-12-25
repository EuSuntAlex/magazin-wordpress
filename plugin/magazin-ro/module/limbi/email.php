<?php
/** Emailurile si comenzile clientilor straini: comanda isi tine minte limba, emailurile ei pleaca in limba aceea, iar cele catre magazin raman in romana. */
defined( 'ABSPATH' ) || exit;

/**
 * Comanda (sau alerta de stoc) despre care e emailul care tocmai porneste. WooCommerce alege limba inainte sa spuna emailului ce comanda are, deci o aflam din
 * cererea in care ne aflam: trigger( numarul comenzii sau comanda, … ). Merge la fel pentru emailul plecat singur, retrimis din panou sau al altui plugin.
 */
function mro_limbi_comanda_emailului( WC_Email $e ): ?WC_Data {
	foreach ( debug_backtrace( DEBUG_BACKTRACE_PROVIDE_OBJECT, 12 ) as $x ) { // phpcs:ignore
		if ( ( $x['object'] ?? null ) !== $e || in_array( $x['function'], array( 'setup_locale', 'restore_locale' ), true ) ) { continue; }
		foreach ( $x['args'] ?? array() as $a ) { if ( $a instanceof \Automattic\WooCommerce\Internal\StockNotifications\Notification ) { return $a; } $a = is_array( $a ) ? ( $a['order_id'] ?? $a['order'] ?? 0 ) : $a; $o = $a instanceof WC_Abstract_Order ? $a : ( is_numeric( $a ) && $a > 0 && is_callable( array( $e, 'trigger' ) ) && ! str_contains( $e->id, 'account' ) && ! str_contains( $e->id, 'password' ) ? wc_get_order( (int) $a ) : null ); if ( $o instanceof WC_Order_Refund ) { $o = wc_get_order( $o->get_parent_id() ); } if ( $o instanceof WC_Order ) { return $o; } }
	}
	return $e->object instanceof WC_Order ? $e->object : null;
}

/** Adresele pe care scrie magazinul sieși: ce ajunge acolo e in romana, oricine ar fi pornit emailul. */
function mro_limbi_e_al_magazinului( string $catre ): bool {
	static $l = null; $l ??= array_map( 'strtolower', array_filter( array( get_option( 'admin_email' ), get_option( 'woocommerce_stock_email_recipient' ), mro_firma( 'email' ), get_option( 'woocommerce_email_from_address' ), (string) mro_set( 'raport-email', 'email' ) ) ) ); return in_array( strtolower( trim( $catre ) ), $l, true );
}

function mro_limbi_porneste_emailurile(): void {
	// Comanda se scrie in romana, ca pentru magazin: datele, detaliile de pe randuri, taxele. Mesajele catre client raman in limba lui.
	$ro = false; $gata = function () use ( &$ro ) { if ( $ro ) { $ro = false; restore_previous_locale(); } };
	add_filter( 'woocommerce_create_order', function ( $x ) use ( &$ro ) { $ro = $ro || ( 'ro' !== mro_limba() && switch_to_locale( mro_limbi_locale( 'ro' ) ) ); return $x; }, 0 );
	add_action( 'woocommerce_checkout_create_order', function ( $o ) { if ( 'ro' !== mro_limba() ) { $o->update_meta_data( '_mro_limba', mro_limba() ); } } );
	add_action( 'woocommerce_checkout_create_order', $gata, 9999 ); add_action( 'woocommerce_checkout_order_exception', $gata, 0 );
	add_action( 'woocommerce_admin_order_data_after_billing_address', function ( $o ) { $l = mro_limba_comenzii( $o ); if ( 'ro' !== $l ) { echo '<p><strong>Limba clientului:</strong> ' . esc_html( mb_strtolower( mro_limbi_toate()[ $l ][1] ) ) . '. Emailurile despre comandă îi vin așa.</p>'; } } );

	// Alerta de stoc isi tine minte limba: emailul „a revenit” pleaca peste zile, dintr-o sarcina programata.
	add_action( 'woocommerce_customer_stock_notifications_signup', function ( $n ) { if ( $n instanceof WC_Data && $n->get_id() && ( 'ro' !== mro_limba() || $n->get_meta( '_mro_limba' ) ) ) { $n->update_meta_data( '_mro_limba', mro_limba() ); $n->save(); } }, 1 );


	$pus = new SplObjectStorage();
	add_filter( 'woocommerce_allow_switching_email_locale', function ( $da, $e ) use ( $pus ) {
		if ( ! $e instanceof WC_Email ) { return $da; } $acum = mro_limba(); $o = $e->is_customer_email() ? mro_limbi_comanda_emailului( $e ) : null; $l = $e->is_customer_email() ? ( $o ? mro_limba_comenzii( $o ) : $acum ) : 'ro';
		if ( $l === $acum ) { return $da; }
		// WooCommerce tine minte in obiectul emailului subiectul si titlul de la ultima trimitere. Daca acelasi proces scrie intai unui client roman, apoi unuia strain
		// (douazeci de comenzi finalizate odata, alertele de stoc), al doilea ar primi titlul in romana. Se porneste de la ce e salvat, iar dupa trimitere se pune la loc.
		$vechi = $e->settings; $e->init_settings(); $text = $e->settings['additional_content'] ?? null; $al_lor = array( null, $e->get_default_additional_content(), $e->form_fields['additional_content']['default'] ?? null );
		$pus[ $e ] = array( $acum, switch_to_locale( mro_limbi_locale( $l ) ), $vechi ); $GLOBALS['mro_limba'] = $l;
		// Incheierea („Thanks for shopping with us”) se citeste la pornire, in limba de atunci. Daca magazinul nu a rescris-o, se ia cea din limba clientului.
		if ( in_array( $text, $al_lor, true ) ) { $e->settings['additional_content'] = $e->get_default_additional_content(); } return false;
	}, 20, 2 );
	add_filter( 'woocommerce_allow_restoring_email_locale', function ( $da, $e ) use ( $pus ) {
		if ( ! $e instanceof WC_Email || ! isset( $pus[ $e ] ) ) { return $da; } list( $v, $schimbat, $vechi ) = $pus[ $e ]; unset( $pus[ $e ] ); $e->settings = $vechi; $GLOBALS['mro_limba'] = $v; $schimbat && restore_previous_locale(); return false;
	}, 20, 2 );
	// Ultimul pas inainte de trimitere: subiectul si tot continutul, cu numele produselor cu tot.
	add_filter( 'woocommerce_mail_callback_params', function ( $p ) { if ( 'ro' !== mro_limba() && isset( $p[2] ) ) { $p[1] = mro_tradu( (string) $p[1] ); $p[2] = str_contains( (string) $p[2], '<' ) ? mro_tradu_html( (string) $p[2] ) : mro_tradu( (string) $p[2] ); } return $p; } );
	// Stocul scazut se anunta din comanda clientului, fara sa treaca pe la alegerea limbii.
	foreach ( array( 'woocommerce_low_stock_notification', 'woocommerce_no_stock_notification', 'woocommerce_product_on_backorder_notification' ) as $k ) {
		$v = array(); add_action( $k, function () use ( &$v ) { $l = mro_limba(); $v[] = array( $l, 'ro' !== $l && switch_to_locale( mro_limbi_locale( 'ro' ) ) ); $GLOBALS['mro_limba'] = 'ro'; }, 0 ); add_action( $k, function () use ( &$v ) { $x = array_pop( $v ); if ( $x ) { $GLOBALS['mro_limba'] = $x[0]; $x[1] && restore_previous_locale(); } }, 9999 );
	}

	// Notele de pe comanda sunt pentru magazin. Cele scrise de WooCommerce cat clientul e pe pagina in engleza ar iesi in engleza.
	add_filter( 'woocommerce_new_order_note_data', function ( $d, $a ) {
		if ( 'ro' === mro_limba() || ! empty( $a['is_customer_note'] ) ) { return $d; }
		$l = array( 'Payment to be made upon delivery.', 'Awaiting BACS payment', 'Awaiting check payment', 'Order status changed from %1$s to %2$s.', 'Order status set to %s.', 'Stock levels reduced:', 'Stock levels increased:', 'Stock hold of %1$s minutes applied to: %2$s', 'Coupon applied: "%s".', 'Email "%s" sent.', 'Email "%s" failed to send.' );
		$zi = fn( $x ) => str_starts_with( $x, 'Stock hold' ) ? _x( $x, 'held stock note', 'woocommerce' ) : __( $x, 'woocommerce' ); $aici = array_map( $zi, $l ); $st = wc_get_order_statuses(); // phpcs:ignore
		// Ce sta in mijlocul notei (starea comenzii, numele emailului) se traduce la fel; din engleza se poate direct, fiind limba in care e scris WooCommerce.
		list( $acolo, $ro ) = mro_in_limba( 'ro', fn() => array( array_map( $zi, $l ), wc_get_order_statuses() ) ); $en = 'en_US' === mro_limbi_locale( mro_limba() );
		$mijloc = fn( $x ) => false !== ( $k = array_search( $x, $st, true ) ) ? ( $ro[ $k ] ?? $x ) : ( $en ? mro_in_limba( 'ro', fn() => __( $x, 'woocommerce' ) ) : $x ); // phpcs:ignore
		foreach ( $aici as $j => $x ) {
			$loc = array(); $tipar = preg_replace_callback( '/%(?:(\d)\\\\\$)?s/', function ( $m ) use ( &$loc ) { $loc[] = '%' . ( isset( $m[1] ) ? $m[1] . '$' : '' ) . 's'; return '(.+?)'; }, preg_quote( $x, '~' ) );
			$d['comment_content'] = (string) preg_replace_callback( "~$tipar(?=\\s|$)~u", function ( $m ) use ( $acolo, $j, $loc, $mijloc ) { $la = array(); foreach ( $loc as $i => $y ) { $la[ $y ] = $mijloc( $m[ $i + 1 ] ); } return strtr( $acolo[ $j ], $la ); }, $d['comment_content'] );
		}
		return $d;
	}, 10, 2 );
}
