<?php
/** Moneda in care vede clientul preturile: ce a ales sau cea a limbii, schimbul la curs si sumele in lei scrise langa cele de plata. */
defined( 'ABSPATH' ) || exit;

/** Ce monede stie functia: [cod => [nume, semn, zecimale]]. Leva nu mai e: din 2026, Bulgaria are euro. */
function mro_monede_toate(): array {
	return array( 'EUR' => array( 'Euro', '€', 2 ), 'USD' => array( 'Dolar american', '$', 2 ), 'GBP' => array( 'Liră sterlină', '£', 2 ), 'HUF' => array( 'Forint maghiar', 'Ft', 0 ), 'PLN' => array( 'Zlot polonez', 'zł', 2 ), 'CHF' => array( 'Franc elvețian', 'CHF', 2 ), 'MDL' => array( 'Leu moldovenesc', 'MDL', 2 ) );
}
/** Cele pornite din setari, care au si curs. Un magazin tinut in alta moneda decat leul nu are ce schimba. */
function mro_monede_active(): array {
	if ( ! mro_activ( 'monede' ) || 'RON' !== get_option( 'woocommerce_currency' ) ) { return array(); }
	return array_filter( mro_monede_toate(), fn( $c ) => mro_set( 'monede', strtolower( $c ) ) && mro_curs( $c ) > 0, ARRAY_FILTER_USE_KEY );
}

/** Cererea asta scrie comanda sau vine de la banca? Atunci totul e in lei, ca notele si emailurile sa nu depinda de ce privea clientul. */
function mro_monede_de_platit(): bool {
	return isset( $_GET['wc-api'] ) || 'checkout' === ( $_GET['wc-ajax'] ?? '' ) || isset( $_POST['woocommerce_checkout_place_order'] ) || isset( $_POST['woocommerce_pay'] ); // phpcs:ignore
}
/** Moneda paginii de acum: ce a ales clientul, altfel cea a limbii. Gol inseamna lei. */
function mro_monede_aleasa(): string {
	static $m = array(); $l = mro_limba(); if ( ! mro_vitrina() ) { return ''; } if ( isset( $m[ $l ] ) ) { return $m[ $l ]; }
	$a = mro_monede_active(); $c = strtoupper( sanitize_key( $_COOKIE['mro_moneda'] ?? '' ) ); // phpcs:ignore
	if ( ! $a || mro_monede_de_platit() || 'RON' === $c ) { return $m[ $l ] = ''; } if ( isset( $a[ $c ] ) ) { return $m[ $l ] = $c; }
	$c = 'ro' === $l || ! mro_set( 'monede', 'limba' ) ? '' : ( array( 'hu' => 'HUF', 'pl' => 'PLN' )[ $l ] ?? 'EUR' ); return $m[ $l ] = isset( $a[ $c ] ) ? $c : ( $c && isset( $a['EUR'] ) ? 'EUR' : '' );
}

/** Cat plateste clientul pe un produs, in lei: „117 lei” sau „117 lei – 150 lei”. Gol cand pretul nu se vede. */
function mro_monede_pret_lei( WC_Product $p ): string {
	$x = str_contains( $p->get_price_html(), 'amount' ) ? mro_pret_capete( $p ) : array(); return $x ? mro_in_lei( fn() => mro_lei( $x[0] ) . ( $x[1] > $x[0] ? ' – ' . mro_lei( $x[1] ) : '' ) ) : '';
}

function mro_monede_porneste(): void {
	// Sumele carora li s-a spus moneda (o comanda, o factura) raman cum sunt. Primul filtru stie moneda, al doilea are suma.
	add_filter( 'wc_price_args', function ( $a ) {
		$GLOBALS['mro_monede_curs'] = 0; $v = empty( $a['currency'] ) ? mro_valuta() : ''; if ( ! $v ) { return $a; } $a['currency'] = $v; if ( ! empty( $GLOBALS['mro_monede_gata'] ) ) { return $a; } // in filtrul de pret, sumele sunt deja schimbate
		$a['decimals'] = mro_monede_toate()[ $v ][2]; $GLOBALS['mro_monede_curs'] = mro_curs( $v ); return $a;
	}, 999 );
	add_filter( 'raw_woocommerce_price', function ( $x ) { $c = $GLOBALS['mro_monede_curs'] ?? 0; $GLOBALS['mro_monede_curs'] = 0; return $c ? $x / $c : $x; }, 999 );

	add_filter( 'mro_alege', function ( $l ) {
		$a = mro_monede_active(); if ( ! $a ) { return $l; } $a = array( 'RON' => array( 'Leu', 'lei', 2 ) ) + $a; $v = mro_valuta() ?: 'RON'; $r = array();
		foreach ( $a as $c => $x ) { $r[] = array( 'text' => $c === $x[1] ? $c : "$c, $x[1]", 'scurt' => $x[1], 'url' => add_query_arg( 'moneda', $c, mro_aici() ), 'acum' => $c === $v, 'atribute' => ' rel="nofollow"' ); }
		return $l + array( 'moneda' => array( 'titlu' => mro_tradu( 'Moneda' ), 'scurt' => $a[ $v ][1], 'antet' => (bool) mro_set( 'monede', 'antet' ), 'linkuri' => $r ) );
	}, 20 );
	add_action( 'template_redirect', function () {
		if ( ! isset( $_GET['moneda'] ) ) { return; } $c = strtoupper( sanitize_key( $_GET['moneda'] ) ); // phpcs:ignore
		if ( 'RON' === $c || isset( mro_monede_active()[ $c ] ) ) { wc_setcookie( 'mro_moneda', $c, time() + 30 * DAY_IN_SECONDS, is_ssl(), true ); } nocache_headers(); wp_safe_redirect( mro_aici() ); exit;
	}, 0 );

	// Cookie-ul apare si pe pagina de cookies; un magazin pornit mai demult nu are codul scurt in ea, iar Verificarea spune.
	add_shortcode( 'cookie_moneda', fn() => '<p>mro_moneda: ține minte moneda aleasă, până la 30 de zile.</p>' );
	add_filter( 'mro_verificare', function ( $r ) { $p = get_post( (int) ( get_option( 'mro_pagini', array() )['cookies'] ?? 0 ) ); $r[] = mro_rand( 'Moneda aleasă, în pagina de cookies', array( $p && ! preg_match( '/cookie_moneda|mro_moneda/', $p->post_content ) ? 'Pagina de cookies nu pomenește cookie-ul mro_moneda. Scrie în ea, la cele necesare, [cookie_moneda].' : '' ), 'E pomenită.', 'lansare', $p ? get_edit_post_link( $p, 'raw' ) ?? '' : '' ); return $r; } );

	// Suma in lei, langa pretul produsului, al variantei alese si dupa totalul cosului.
	add_action( 'mro_zona_produs-pret', function ( $p ) { $x = $p && mro_valuta() ? mro_monede_pret_lei( $p ) : ''; if ( $x ) { echo '<p class="mro-in-lei">Plătești în lei: ' . esc_html( $x ) . '. Curs BNR din ' . esc_html( mro_curs_zi() ) . '.</p>'; } }, 5 );
	add_filter( 'woocommerce_available_variation', function ( $d, $p, $v ) { $x = mro_valuta() && ! empty( $d['price_html'] ) ? mro_monede_pret_lei( $v ) : ''; if ( $x ) { $d['price_html'] .= '<p class="mro-in-lei">Plătești în lei: ' . esc_html( $x ) . '</p>'; } return $d; }, 20, 3 );
	$rand = function () {
		$v = mro_valuta(); if ( ! $v || ! WC()->cart ) { return; } $t = 'Plătești în lei';
		echo '<tr class="mro-in-lei"><th>' . $t . '</th><td data-title="' . $t . '"><strong>' . wc_price( (float) WC()->cart->get_total( 'edit' ), array( 'currency' => 'RON' ) ) . '</strong> <small>Sumele în ' . esc_html( $v ) . ' sunt orientative, la cursul BNR din ' . esc_html( mro_curs_zi() ) . '.</small></td></tr>'; // phpcs:ignore
	};
	add_action( 'woocommerce_cart_totals_after_order_total', $rand ); add_action( 'woocommerce_review_order_after_order_total', $rand );
	// Cosul mic sta in browser; fara moneda in nume, cel in lei ar aparea si dupa ce clientul a ales euro.
	add_filter( 'woocommerce_get_script_data', function ( $p, $n ) { $v = mro_valuta(); if ( $v && 'wc-cart-fragments' === $n && is_array( $p ) ) { foreach ( array( 'fragment_name', 'cart_hash_key' ) as $k ) { if ( isset( $p[ $k ] ) ) { $p[ $k ] .= "_$v"; } } } return $p; }, 20, 2 );
}
