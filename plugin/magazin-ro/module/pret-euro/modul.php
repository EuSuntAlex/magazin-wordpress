<?php
defined( 'ABSPATH' ) || exit;
return array(
	'titlu' => 'Preț orientativ în euro', 'grup' => 'produs', 'implicit' => false, 'descriere' => 'Sub prețul în lei apare echivalentul în euro, la cursul BNR al zilei. Plata rămâne în lei.',
	'porneste' => function () {
		mro_curs_porneste();
		// Cand clientul a ales alta moneda, sub pret sta suma in lei, scrisa de functia „Prețuri și în alte monede”.
		add_action( 'mro_zona_produs-pret', function ( $p ) {
			$c = mro_curs( 'EUR' ); $x = $p && $c && ! mro_valuta() && str_contains( $p->get_price_html(), 'amount' ) ? array_unique( array_map( fn( $v ) => number_format( $v / $c, 2, ',', '.' ), mro_pret_capete( $p ) ) ) : array();
			if ( $x ) { echo '<p class="mro-euro">≈ ' . esc_html( implode( ' – ', $x ) ) . ' €, curs BNR ' . esc_html( mro_curs_zi() ) . '</p>'; }
		}, 5 );
	},
	'activare' => fn() => mro_curs_la_nevoie(),
);
