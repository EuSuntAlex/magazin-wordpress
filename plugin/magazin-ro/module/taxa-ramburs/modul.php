<?php
defined( 'ABSPATH' ) || exit;
if ( ! function_exists( 'mro_ramburs_taxa' ) ) {
	/** Taxa pentru cosul dat, in lei cu TVA. $livrare e metoda aleasa: cine ridica personal plateste la magazin, deci curierul nu ia nimic. */
	function mro_ramburs_taxa( WC_Cart $c, string $livrare = '' ): float {
		$t = (float) mro_set( 'taxa-ramburs', 'suma' ); $g = (float) mro_set( 'taxa-ramburs', 'gratuit' );
		return ! str_starts_with( $livrare, 'local_pickup' ) && $c->needs_shipping() && ( ! $g || $c->get_displayed_subtotal() < $g ) ? max( 0, $t ) : 0;
	}
	/** Livrarea aleasa in cos. */
	function mro_ramburs_livrare(): string { $m = WC()->session ? (array) WC()->session->get( 'chosen_shipping_methods', array() ) : array(); return (string) reset( $m ); }
	function mro_ramburs_se_poate( float $total ): bool { $max = (float) mro_set( 'taxa-ramburs', 'maxim' ); return ! $max || $total <= $max; }
}
return array(
	'titlu' => 'Taxă de ramburs', 'grup' => 'comanda',
	'descriere' => 'Adaugă o taxă când clientul plătește la livrare, cu TVA-ul ei în comandă. Se poate anula peste o valoare a coșului.',
	'setari' => array(
		'suma'      => array( 'eticheta' => 'Taxa (lei, cu TVA)', 'tip' => 'numar', 'implicit' => 5, 'pas' => '0.01', 'ajutor' => 'Nu poate depăși ce te costă pe tine rambursul: verifică tariful curierului (OUG 34/2014, art. 19¹).' ),
		'gratuit'   => array( 'eticheta' => 'Fără taxă de la (lei, 0 = mereu cu taxă)', 'tip' => 'numar', 'implicit' => 0 ),
		'maxim'     => array( 'eticheta' => 'Ramburs disponibil până la (lei, 0 = fără limită)', 'tip' => 'numar', 'implicit' => 5000, 'ajutor' => 'Verifică plafonul legal de încasare în numerar și limita curierului.' ),
	),
	'porneste' => function () {
		$taxa = fn( WC_Cart $c ): float => mro_ramburs_taxa( $c, mro_ramburs_livrare() );
		add_action( 'woocommerce_cart_calculate_fees', function ( $c ) use ( $taxa ) {
			if ( is_admin() && ! wp_doing_ajax() || 'cod' !== ( WC()->session ? WC()->session->get( 'chosen_payment_method' ) : '' ) || ! is_checkout() && ! wp_doing_ajax() && ! defined( 'WC_DOING_AJAX' ) || ! $taxa( $c ) ) {
				return;
			}
			mro_taxa( $c, 'Taxă ramburs', $taxa( $c ) );
		} );
		// Taxa se vede langa metoda, inainte sa fie aleasa. Nu in titlu: titlul se salveaza in comanda.
		add_filter( 'woocommerce_gateway_icon', fn( $i, $id ) => 'cod' === $id && is_checkout() && ! is_checkout_pay_page() && WC()->cart && $taxa( WC()->cart ) ? $i . '<span class="mro-taxa">+ ' . wc_price( $taxa( WC()->cart ) ) . '</span>' : $i, 10, 2 );
		add_filter( 'woocommerce_available_payment_gateways', function ( $g ) {
			if ( ! isset( $g['cod'] ) || is_admin() ) { return $g; }
			// Pe pagina de plata a unei comenzi deja facute conteaza totalul ei, nu cosul.
			$o = is_checkout_pay_page() ? wc_get_order( absint( get_query_var( 'order-pay' ) ) ) : null; $t = $o ? (float) $o->get_total() : ( WC()->cart ? (float) WC()->cart->get_total( 'edit' ) : 0 );
			if ( ! mro_ramburs_se_poate( $t ) ) { unset( $g['cod'] ); }
			return $g;
		} );
	},
);
