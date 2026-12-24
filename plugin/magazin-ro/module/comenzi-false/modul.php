<?php
/** Opreste robotii si comenzile trimise in serie. Numara pe telefon si email, iar pe adresa de internet mai larg: pe telefoanele mobile, multi clienti au aceeasi adresa. */
defined( 'ABSPATH' ) || exit;
return array(
	'titlu' => 'Protecție la comenzi false', 'grup' => 'comanda', 'descriere' => 'Oprește comenzile trimise de roboți și prea multe comenzi la rând de la aceeași persoană. Ceilalți clienți nu văd nimic.',
	'setari' => array(
		'persoana' => array( 'eticheta' => 'Comenzi pe oră cu același telefon sau email', 'tip' => 'numar', 'implicit' => 5, 'pas' => 1, 'ajutor' => 'Se numără și încercările de plată eșuate. 0 = fără limită.' ),
		'adresa'   => array( 'eticheta' => 'Comenzi pe oră de la aceeași adresă de internet', 'tip' => 'numar', 'implicit' => 15, 'pas' => 1, 'ajutor' => '0 = fără limită.' ),
		'api'      => array( 'eticheta' => 'Permite comenzi prin API', 'tip' => 'da_nu', 'implicit' => 0, 'ajutor' => 'Pe aici intră mulți roboți. Pornește-l doar dacă folosești butoanele Apple Pay sau Google Pay ale procesatorului de plăți.' ),
	),
	'activare' => fn() => update_option( 'woocommerce_feature_rate_limit_checkout_enabled', 'yes' ), // limita WooCommerce, pentru comenzile prin API
	'porneste' => function () {
		$chei = function ( array $d ): array {
			$p = (int) mro_set( 'comenzi-false', 'persoana' ); $a = (int) mro_set( 'comenzi-false', 'adresa' ); $t = substr( (string) preg_replace( '/\D/', '', $d['billing_phone'] ?? '' ), -9 ); $e = mb_strtolower( trim( $d['billing_email'] ?? '' ) ); $k = fn( $x ) => 'mro_cf_' . substr( wp_hash( $x ), 0, 24 );
			return ( $p && $t ? array( $k( "t$t" ) => $p ) : array() ) + ( $p && $e ? array( $k( "e$e" ) => $p ) : array() ) + ( $a ? array( $k( 'a' . mro_ip_cheie() ) => $a ) : array() );
		};
		add_action( 'woocommerce_checkout_after_customer_details', fn() => print '<input class="mro-capcana" name="mro_site" tabindex="-1" autocomplete="off" aria-hidden="true">' );
		add_action( 'woocommerce_after_checkout_validation', function ( $d, $e ) use ( $chei ) {
			if ( current_user_can( 'manage_woocommerce' ) ) { return; }
			if ( mro_cere( 'mro_site' ) ) { $e->add( 'mro_robot', 'Comanda nu a fost trimisă. Reîncarcă pagina și încearcă din nou.' ); return; }
			if ( array_filter( $chei( $d ), fn( $m, $k ) => (int) get_transient( $k ) >= $m, ARRAY_FILTER_USE_BOTH ) ) { $c = array_filter( array( mro_firma( 'telefon' ) ? 'sună-ne la ' . mro_firma( 'telefon' ) : '', mro_firma( 'email' ) ? 'scrie-ne la ' . mro_firma( 'email' ) : '' ) ); $e->add( 'mro_des', 'Am primit deja mai multe comenzi de la tine în ultima oră. Dacă mai vrei ceva, ' . esc_html( implode( ' sau ', $c ) ?: 'încearcă mai târziu' ) . '.' ); }
		}, 20, 2 );
		// Se numara fiecare trimitere ajunsa la plata, deci si cardurile incercate unul dupa altul pe aceeasi comanda.
		add_action( 'woocommerce_checkout_order_processed', function ( $id, $d ) use ( $chei ) { if ( ! current_user_can( 'manage_woocommerce' ) ) { foreach ( array_keys( $chei( (array) $d ) ) as $k ) { set_transient( $k, (int) get_transient( $k ) + 1, HOUR_IN_SECONDS ); } } }, 10, 2 );
		// Magazinul foloseste pagina clasica de comanda. Ruta /wc/store/checkout ar primi comenzi pe langa toate verificarile de aici.
		if ( ! mro_set( 'comenzi-false', 'api' ) ) { add_filter( 'rest_endpoints', fn( $e ) => array_filter( $e, fn( $r ) => ! preg_match( '#^/wc/store(/v\d+)?/checkout#', $r ), ARRAY_FILTER_USE_KEY ) ); }
		add_filter( 'woocommerce_store_api_rate_limit_id', fn( $id ) => is_user_logged_in() ? $id : md5( mro_ip_cheie() ) );
	},
);
