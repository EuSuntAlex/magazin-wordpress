<?php
/** Cos lateral: se deschide cand adaugi un produs, fara reincarcarea paginii. */
defined( 'ABSPATH' ) || exit;
return array(
	'titlu' => 'Coș lateral', 'grup' => 'comanda',
	'descriere' => 'Coșul se deschide în lateral când adaugi un produs. Cantitățile se schimbă pe loc.',
	'porneste' => function () {
		add_filter( 'mro_date_js', fn( $d ) => $d + array( 'lateral' => 1 ) );
		add_action( 'wp_footer', function () {
			if ( ! is_cart() && ! is_checkout() ) {
				echo '<dialog class="mro-lateral" aria-label="Coșul tău"><div class="mro-lateral__corp" aria-live="polite"></div></dialog>';
			}
		} );
		mro_ajax( 'cos', function () {
			$c = WC()->cart; $k = mro_cere( 'cheie' );
			if ( $k && $c->get_cart_item( $k ) && isset( $_REQUEST['cant'] ) ) { // phpcs:ignore
				$x = $c->get_cart_item( $k ); $q = max( 0, (int) mro_cere( 'cant' ) );
				$stoc = $x['data']->get_max_purchase_quantity();
				if ( $stoc > 0 && $q > $stoc ) { $q = $stoc; wc_add_notice( "Mai avem $stoc bucăți.", 'notice' ); }
				if ( apply_filters( 'woocommerce_update_cart_validation', true, $k, $x, $q ) ) { $c->set_quantity( $k, $q ); }
			}
			$c->calculate_totals();
			$n = array();
			foreach ( wc_get_notices() as $tip => $l ) { foreach ( $l as $m ) { if ( 'success' !== $tip ) { $n[] = wp_kses_post( $m['notice'] ); } } }
			wc_clear_notices();
			return array( 'html' => mro_sablon( 'cos-lateral', 'cos', array( 'mesaje' => $n ) ), 'nr' => $c->get_cart_contents_count() );
		} );
	},
);
