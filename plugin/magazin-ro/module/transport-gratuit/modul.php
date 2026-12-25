<?php
/** Pragul se citeste din metoda „Livrare gratuita” (WooCommerce > Livrare), ca sa fie setat intr-un singur loc. */
defined( 'ABSPATH' ) || exit;
if ( ! function_exists( 'mro_prag_transport' ) ) {
	function mro_prag_transport(): float {
		static $p = null;
		if ( null === $p ) {
			$p = 0.0;
			$z = WC()->customer && WC()->cart ? WC_Shipping_Zones::get_zone_matching_package( WC()->cart->get_shipping_packages()[0] ?? array( 'destination' => array( 'country' => 'RO', 'state' => '', 'postcode' => '' ) ) ) : WC_Shipping_Zones::get_zone( 0 );
			foreach ( $z ? $z->get_shipping_methods( true ) : array() as $m ) {
				if ( 'free_shipping' === $m->id && in_array( $m->requires, array( 'min_amount', 'either' ), true ) ) {
					$p = (float) $m->min_amount;
				}
			}
		}
		return $p;
	}
	function mro_bara_transport(): string {
		$p = mro_prag_transport(); $c = WC()->cart;
		if ( ! $p || ! $c || $c->is_empty() || ! $c->needs_shipping() ) {
			return '';
		}
		$t = (float) $c->get_displayed_subtotal() - (float) $c->get_discount_total() - ( $c->display_prices_including_tax() ? (float) $c->get_discount_tax() : 0 );
		$r = max( 0, $p - $t );
		$x = $r > 0 ? sprintf( 'Mai adaugă %s pentru transport gratuit', wc_price( $r ) ) : 'Ai transport gratuit';
		return '<div class="mro-transport"><p>' . $x . '</p><progress max="100" value="' . (int) min( 100, $t / $p * 100 ) . '" aria-label="Până la transport gratuit"></progress></div>';
	}
}
return array(
	'titlu' => 'Bară transport gratuit', 'grup' => 'comanda',
	'descriere' => '„Mai adaugă X lei pentru transport gratuit”, în coș, în coșul lateral și la comandă. Pragul vine din metoda de livrare gratuită.',
	'porneste' => function () {
		$b = function () { echo mro_bara_transport(); }; // phpcs:ignore
		add_action( 'woocommerce_before_cart_totals', $b );
		add_action( 'mro_cos_lateral_sus', $b );
		// La comanda, pragul e al zonei in care se livreaza: se schimba odata cu judetul, ca preturile.
		$c = fn() => '<div id="mro-transport-comanda">' . mro_bara_transport() . '</div>';
		add_action( 'woocommerce_review_order_before_payment', function () use ( $c ) { echo $c(); } ); // phpcs:ignore
		add_filter( 'woocommerce_update_order_review_fragments', fn( $f ) => $f + array( '#mro-transport-comanda' => $c() ) );
		// Cand transportul e gratuit, nu mai arata si varianta platita de acelasi fel.
		add_filter( 'woocommerce_package_rates', function ( $r ) {
			$g = array_filter( $r, fn( $x ) => 'free_shipping' === $x->get_method_id() );
			return $g ? array_filter( $r, fn( $x ) => 'flat_rate' !== $x->get_method_id() ) : $r;
		}, 50 );
	},
);
