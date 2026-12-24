<?php
defined( 'ABSPATH' ) || exit;
return array(
	'titlu' => 'Numărătoare la promoții', 'grup' => 'vanzare', 'descriere' => 'Arată cât mai ține reducerea, din data reală de sfârșit pusă pe produs. Fără dată de sfârșit, nu apare.',
	'setari' => array( 'zile' => array( 'eticheta' => 'Apare în ultimele (zile)', 'tip' => 'numar', 'implicit' => 7 ) ),
	'porneste' => fn() => add_action( 'mro_zona_produs-pret', function ( $p ) {
		if ( ! $p || ! $p->is_on_sale() ) { return; }
		$t = 0; foreach ( $p->is_type( 'variable' ) ? array_map( 'wc_get_product', $p->get_visible_children() ) : array( $p ) as $q ) { if ( $q && $q->is_on_sale() && $q->get_date_on_sale_to() ) { $x = $q->get_date_on_sale_to()->getTimestamp(); $t = $t ? min( $t, $x ) : $x; } }
		if ( $t > time() && $t < time() + (int) mro_set( 'numaratoare', 'zile' ) * DAY_IN_SECONDS ) { echo '<p class="mro-ceas" data-pana="' . (int) $t . '">' . mro_icon( 'ceas' ) . '<span>Reducerea ține până ' . esc_html( wp_date( 'j F, H:i', $t ) ) . '</span></p>'; } // phpcs:ignore
	}, 15 ),
);
