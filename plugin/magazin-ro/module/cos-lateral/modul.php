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
		$arata = function (): array {
			$c = WC()->cart; $c->calculate_totals(); $n = array();
			foreach ( wc_get_notices() as $tip => $l ) { foreach ( $l as $m ) { if ( 'success' !== $tip ) { $n[] = wp_kses_post( $m['notice'] ); } } }
			wc_clear_notices();
			return array( 'html' => mro_sablon( 'cos-lateral', 'cos', array( 'mesaje' => $n ) ), 'nr' => $c->get_cart_contents_count() );
		};
		mro_ajax( 'cos', function () use ( $arata ) {
			$c = WC()->cart; $k = mro_cere( 'cheie' );
			if ( $k && $c->get_cart_item( $k ) && isset( $_REQUEST['cant'] ) ) { // phpcs:ignore
				$x = $c->get_cart_item( $k ); $q = max( 0, (int) mro_cere( 'cant' ) );
				$stoc = $x['data']->get_max_purchase_quantity();
				if ( $stoc > 0 && $q > $stoc ) { $q = $stoc; wc_add_notice( 'Mai avem ' . mro_cate( (int) $stoc, 'bucată', 'bucăți' ) . '.', 'notice' ); }
				if ( apply_filters( 'woocommerce_update_cart_validation', true, $k, $x, $q ) ) { $c->set_quantity( $k, $q ); }
			}
			return $arata();
		} );
		// „Adauga in cos” de pe pagina produsului primeste cosul in acelasi raspuns. Cerut separat, putea veni gol: serverul il salveaza abia dupa ce trimite pagina.
		// Mesajul „nu mai avem atatea” ajunge si el la client. Daca alt plugin a trimis clientul in alta parte, scriptul cere cosul ca inainte.
		add_action( 'wp_loaded', fn() => isset( $_POST['mro_lateral'], $_POST['add-to-cart'] ) ? wp_send_json_success( $arata() + array( 'adaugat' => (bool) did_action( 'woocommerce_add_to_cart' ) ) ) : null, 30 ); // phpcs:ignore
	},
);
