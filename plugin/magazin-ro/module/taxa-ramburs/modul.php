<?php
defined( 'ABSPATH' ) || exit;
return array(
	'titlu' => 'Taxă de ramburs', 'grup' => 'comanda',
	'descriere' => 'Adaugă o taxă când clientul plătește la livrare. Se poate anula peste o valoare a coșului.',
	'setari' => array(
		'suma'      => array( 'eticheta' => 'Taxa (lei)', 'tip' => 'numar', 'implicit' => 5, 'pas' => '0.01' ),
		'gratuit'   => array( 'eticheta' => 'Fără taxă de la (lei, 0 = mereu cu taxă)', 'tip' => 'numar', 'implicit' => 0 ),
		'maxim'     => array( 'eticheta' => 'Ramburs disponibil până la (lei, 0 = fără limită)', 'tip' => 'numar', 'implicit' => 5000, 'ajutor' => 'Verifică plafonul legal de încasare în numerar și limita curierului.' ),
	),
	'porneste' => function () {
		add_action( 'woocommerce_cart_calculate_fees', function ( $c ) {
			if ( is_admin() && ! wp_doing_ajax() || 'cod' !== ( WC()->session ? WC()->session->get( 'chosen_payment_method' ) : '' ) || ! is_checkout() && ! wp_doing_ajax() && ! defined( 'WC_DOING_AJAX' ) || ! $c->needs_shipping() ) {
				return;
			}
			$t = (float) mro_set( 'taxa-ramburs', 'suma' ); $g = (float) mro_set( 'taxa-ramburs', 'gratuit' );
			if ( $t > 0 && ( ! $g || $c->get_displayed_subtotal() < $g ) ) {
				$c->add_fee( 'Taxă ramburs', $t, false );
			}
		} );
		add_filter( 'woocommerce_available_payment_gateways', function ( $g ) {
			$max = (float) mro_set( 'taxa-ramburs', 'maxim' );
			if ( $max && isset( $g['cod'] ) && ! is_admin() && WC()->cart && (float) WC()->cart->get_total( 'edit' ) > $max ) {
				unset( $g['cod'] );
			}
			return $g;
		} );
	},
);
