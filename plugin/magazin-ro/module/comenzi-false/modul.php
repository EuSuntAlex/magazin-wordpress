<?php
/** Opreste robotii si comenzile trimise in serie. Numara pe telefon si email, iar pe adresa de internet mai larg: pe telefoanele mobile, multi clienti au aceeasi adresa. */
defined( 'ABSPATH' ) || exit;
return array(
	'titlu' => 'Protecție la comenzi false', 'grup' => 'comanda', 'descriere' => 'Oprește comenzile trimise de roboți și prea multe comenzi la rând de la aceeași persoană. Ceilalți clienți nu văd nimic.',
	'setari' => array(
		'persoana' => array( 'eticheta' => 'Comenzi pe oră cu același telefon sau email', 'tip' => 'numar', 'implicit' => 5, 'pas' => 1, 'ajutor' => 'Se numără și încercările de plată eșuate. 0 = fără limită.' ),
		'adresa'   => array( 'eticheta' => 'Comenzi pe oră de la aceeași adresă de internet', 'tip' => 'numar', 'implicit' => 15, 'pas' => 1, 'ajutor' => '0 = fără limită.' ),
		'api'      => array( 'eticheta' => 'Permite comenzi prin API', 'tip' => 'da_nu', 'implicit' => 0, 'ajutor' => 'Pe aici intră mulți roboți. Pornește-l doar dacă folosești butoanele Apple Pay sau Google Pay ale procesatorului de plăți. Cât e oprit, un asistent AI poate căuta produse și face un coș, dar comanda o termină clientul, în magazin.' ),
	),
	'activare' => fn() => update_option( 'woocommerce_feature_rate_limit_checkout_enabled', 'yes' ), // limita WooCommerce, pentru comenzile prin API
	'porneste' => function () {
		$chei = function ( array $d ): array {
			$p = (int) mro_set( 'comenzi-false', 'persoana' ); $a = (int) mro_set( 'comenzi-false', 'adresa' ); $t = substr( (string) preg_replace( '/\D/', '', $d['billing_phone'] ?? '' ), -9 ); $e = mb_strtolower( trim( $d['billing_email'] ?? '' ) ); $k = fn( $x ) => 'mro_cf_' . substr( wp_hash( $x ), 0, 24 );
			return ( $p && $t ? array( $k( "t$t" ) => $p ) : array() ) + ( $p && $e ? array( $k( "e$e" ) => $p ) : array() ) + ( $a ? array( $k( 'a' . mro_ip_cheie() ) => $a ) : array() );
		};
		$plin = fn( array $d ): bool => (bool) array_filter( $chei( $d ), fn( $m, $k ) => (int) get_transient( $k ) >= $m, ARRAY_FILTER_USE_BOTH );
		$numara = function ( array $d ) use ( $chei ): void { foreach ( array_keys( $chei( $d ) ) as $k ) { set_transient( $k, (int) get_transient( $k ) + 1, HOUR_IN_SECONDS ); } };
		$contact = fn( string $altfel ): string => esc_html( implode( ' sau ', array_filter( array( mro_firma( 'telefon' ) ? 'sună-ne la ' . mro_firma( 'telefon' ) : '', mro_firma( 'email' ) ? 'scrie-ne la ' . mro_firma( 'email' ) : '' ) ) ) ?: $altfel );
		add_action( 'woocommerce_checkout_after_customer_details', fn() => print '<input class="mro-capcana" name="mro_site" tabindex="-1" autocomplete="off" aria-hidden="true">' );
		add_action( 'woocommerce_after_checkout_validation', function ( $d, $e ) use ( $plin, $contact ) {
			if ( current_user_can( 'manage_woocommerce' ) ) { return; }
			if ( mro_cere( 'mro_site' ) ) { $e->add( 'mro_robot', 'Comanda nu a fost trimisă. Reîncarcă pagina și încearcă din nou.' ); return; }
			if ( $plin( $d ) ) { $e->add( 'mro_des', 'Am primit deja mai multe comenzi de la tine în ultima oră. Dacă mai vrei ceva, ' . $contact( 'încearcă mai târziu' ) . '.' ); }
		}, 20, 2 );
		// Se numara fiecare trimitere ajunsa la plata, deci si cardurile incercate unul dupa altul pe aceeasi comanda.
		add_action( 'woocommerce_checkout_order_processed', fn( $id, $d ) => current_user_can( 'manage_woocommerce' ) ? null : $numara( (array) $d ), 10, 2 );
		// La fel pe pagina de plata a unei comenzi deja facute. Trecerea pe ramburs sau transfer nu incearca niciun card, deci nu se opreste.
		add_action( 'woocommerce_before_pay_action', function ( $o ) use ( $plin, $numara, $contact ) {
			if ( current_user_can( 'manage_woocommerce' ) || in_array( mro_cere( 'payment_method' ), array( 'cod', 'bacs', 'cheque' ), true ) ) { return; }
			$d = array( 'billing_phone' => $o->get_billing_phone(), 'billing_email' => $o->get_billing_email() );
			$plin( $d ) ? wc_add_notice( 'Ai încercat plata de prea multe ori în ultima oră. Alege altă metodă, ' . $contact( 'sau încearcă mai târziu' ) . '.', 'error' ) : $numara( $d );
		} );
		// Magazinul foloseste pagina clasica de comanda. Ruta /wc/store/checkout ar primi comenzi pe langa toate verificarile de aici.
		// La fel comanda directa a asistentilor AI (UCP), pe care WooCommerce o porneste singur in magazinele noi. Ei cauta mai departe produse si fac cosul, iar omul il termina in magazin, din formular.
		if ( ! mro_set( 'comenzi-false', 'api' ) ) {
			add_filter( 'rest_endpoints', fn( $e ) => array_filter( $e, fn( $r ) => ! preg_match( '#^/wc/(store(/v\d+)?/checkout|ucp/v\d+/checkout-sessions)#', $r ), ARRAY_FILTER_USE_KEY ) );
			// Sa nu li se spuna ca pot comanda: WooCommerce scoate comanda din ce le arata doar cand cumparatorul are nevoie de cont. Raspunsul e pentru adresele lor; formularul merge fara cont, ca inainte.
			add_filter( 'woocommerce_checkout_registration_required', fn( $da ) => $da || preg_match( '#/(\.well-known/ucp|llms\.txt)/?$|/wc/ucp/v\d#', (string) wp_parse_url( $_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH ) ) ); // phpcs:ignore
			// Pagina „Sanatate cumparaturi cu AI” din WooCommerce ar da vina pe alt modul si ar cere sa il dezactivezi: clientul l-ar opri tocmai pe acesta.
			$ai = array(
				'Let AI assistants send shoppers to your checkout' => 'Comanda făcută direct de un asistent AI e închisă',
				'Another plugin has replaced your store’s connection with one that doesn’t support checkout. AI assistants can still find your products, but shoppers who build a cart with them can’t reach your checkout.' => 'Așa e setat magazinul. Asistentul găsește produsele și face coșul, iar clientul termină comanda aici, din formular. Nu ai nimic de reparat.',
				'In the other plugin, turn off any setting for AI shopping, UCP, or agentic commerce. Or deactivate the plugin.' => 'Dacă vrei totuși să o deschizi: Magazin > Funcții > Protecție la comenzi false > Permite comenzi prin API. Nu dezactiva niciun modul pentru asta.',
			);
			add_filter( 'gettext_woocommerce', fn( $t, $o ) => $ai[ $o ] ?? $t, 10, 2 );
		}
		add_filter( 'woocommerce_store_api_rate_limit_id', fn( $id ) => is_user_logged_in() ? $id : md5( mro_ip_cheie() ) );
	},
);
