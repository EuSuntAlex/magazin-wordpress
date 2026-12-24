<?php
defined( 'ABSPATH' ) || exit;
return array(
	'titlu' => 'Preț orientativ în euro', 'grup' => 'produs', 'implicit' => false, 'descriere' => 'Sub prețul în lei apare echivalentul în euro, la cursul BNR al zilei. Plata rămâne în lei.',
	'porneste' => function () {
		mro_cron( 'mro_bnr', 'twicedaily' );
		$ia = function () {
			$r = wp_remote_get( 'https://www.bnr.ro/nbrfxrates.xml', array( 'timeout' => 8 ) );
			if ( ! is_wp_error( $r ) && preg_match( '/<Rate currency="EUR">([\d.]+)</', wp_remote_retrieve_body( $r ), $m ) && $m[1] > 1 ) { update_option( 'mro_bnr', array( (float) $m[1], wp_date( 'j M' ) ), false ); }
		};
		add_action( 'mro_bnr', $ia );
		add_action( 'mro_zona_produs-pret', function ( $p ) {
			$c = get_option( 'mro_bnr' );
			if ( $p && $c && $p->get_price() ) { echo '<p class="mro-euro">≈ ' . esc_html( number_format( wc_get_price_to_display( $p ) / $c[0], 2, ',', '.' ) ) . ' €, curs BNR ' . esc_html( $c[1] ) . '</p>'; }
		}, 5 );
	},
	'activare' => function () { if ( ! get_option( 'mro_bnr' ) ) { wp_schedule_single_event( time() + 5, 'mro_bnr' ); } },
);
