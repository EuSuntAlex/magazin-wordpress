<?php
defined( 'ABSPATH' ) || exit;
return array(
	'titlu' => 'Numărătoare la promoții', 'grup' => 'vanzare', 'descriere' => 'Arată cât mai ține reducerea, din data reală de sfârșit pusă pe produs. Fără dată de sfârșit, nu apare.',
	'setari' => array( 'zile' => array( 'eticheta' => 'Apare în ultimele (zile)', 'tip' => 'numar', 'implicit' => 7 ) ),
	'porneste' => function () {
		$pana = function ( $q ): int { $t = $q && $q->is_on_sale() && $q->get_date_on_sale_to() ? $q->get_date_on_sale_to()->getTimestamp() : 0; return $t > time() && $t < time() + (int) mro_set( 'numaratoare', 'zile' ) * DAY_IN_SECONDS ? $t : 0; };
		add_action( 'mro_zona_produs-pret', function ( $p ) use ( $pana ) {
			$l = $p && $p->is_on_sale() ? array_filter( array_map( $pana, $p->is_type( 'variable' ) ? array_map( 'wc_get_product', $p->get_visible_children() ) : array( $p ) ) ) : array();
			if ( $l ) { echo '<p class="mro-ceas" data-pana="' . (int) min( $l ) . '">' . mro_icon( 'ceas' ) . '<span>Reducerea ține până ' . esc_html( wp_date( 'j F, H:i', min( $l ) ) ) . '</span></p>'; } // phpcs:ignore
		}, 15 );
		add_filter( 'woocommerce_available_variation', function ( $d, $p, $v ) use ( $pana ) { $d['mro_pana'] = $pana( $v ); return $d; }, 10, 3 );
	},
);
