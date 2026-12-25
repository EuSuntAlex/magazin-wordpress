<?php
/**
 * Filtrul de pret din magazin, in moneda aleasa. Capetele lui si adresa paginii (?min_price=5) sunt in euro, iar cautarea se face in lei. WooCommerce citeste
 * ce arata in filtru din adresa, iar ce cauta din variabilele cererii si din $_GET; de asta se pot schimba doar ultimele doua.
 */
defined( 'ABSPATH' ) || exit;

/** Limitele, din moneda aleasa in lei. Un pret aratat ca 5,00 € intra la „de la 5 €” si cand, fara rotunjire, e 4,996. */
function mro_monede_limite( array $q ): array {
	$v = mro_valuta(); if ( ! $v ) { return $q; } $r = 0.5 / 10 ** mro_monede_toate()[ $v ][2];
	foreach ( array( 'min_price' => -1, 'max_price' => 1 ) as $k => $s ) { if ( isset( $q[ $k ] ) && is_numeric( $q[ $k ] ) ) { $q[ $k ] = (string) round( max( 0, ( (float) $q[ $k ] + $s * $r ) * mro_curs( $v ) ), 4 ); } } return $q;
}

function mro_monede_porneste_filtrul(): void {
	add_filter( 'request', fn( $q ) => is_array( $q ) ? mro_monede_limite( $q ) : $q );
	// Cat isi face WooCommerce conditiile din baza de date, $_GET are limitele in lei; formularul de sortare, care il copiaza, il gaseste neschimbat.
	add_filter( 'posts_clauses', function ( $c, $q ) { if ( $q->is_main_query() && mro_valuta() && ( isset( $_GET['min_price'] ) || isset( $_GET['max_price'] ) ) ) { $GLOBALS['mro_monede_get'] = $_GET; $_GET = mro_monede_limite( $_GET ); } return $c; }, 9, 2 ); // phpcs:ignore
	add_filter( 'posts_clauses', function ( $c ) { if ( isset( $GLOBALS['mro_monede_get'] ) ) { $_GET = $GLOBALS['mro_monede_get']; unset( $GLOBALS['mro_monede_get'] ); } return $c; }, 11 );

	// Capetele. WooCommerce le tine minte pentru toti vizitatorii, deci se schimba dupa ce le-a citit, nu inainte sa le salveze.
	add_filter( 'woocommerce_pre_product_filter_data', function ( $r, $fel, $q ) {
		static $acum = false; $v = mro_valuta(); if ( null !== $r || 'price' !== $fel || $acum || ! $v ) { return $r; } $acum = true;
		try { $c = wc_get_container(); $x = $c->get( \Automattic\WooCommerce\Internal\ProductFilters\FilterDataProvider::class )->with( $c->get( \Automattic\WooCommerce\Internal\ProductFilters\QueryClauses::class ) )->get_filtered_price( $q ); } finally { $acum = false; }
		foreach ( array( 'min_price', 'max_price' ) as $k ) { if ( isset( $x[ $k ] ) ) { $x[ $k ] = round( (float) $x[ $k ] / mro_curs( $v ), mro_monede_toate()[ $v ][2] ); } } return $x;
	}, 10, 3 );
	// Blocul scrie singur sumele din el, din capetele si din limitele de mai sus: acolo se pune doar semnul monedei.
	add_filter( 'pre_render_block', function ( $h, $b ) { if ( null === $h && 'woocommerce/product-filters' === ( $b['blockName'] ?? '' ) ) { $GLOBALS['mro_monede_gata'] = true; } return $h; }, 999, 2 );
	add_filter( 'render_block_woocommerce/product-filters', function ( $h ) {
		unset( $GLOBALS['mro_monede_gata'] ); $v = mro_valuta(); if ( $v ) { add_action( 'wp_footer', function () use ( $v ) { $x = wp_interactivity_config( 'woocommerce' )['currency'] ?? array(); if ( $x ) { wp_interactivity_config( 'woocommerce', array( 'currency' => array( 'code' => $v, 'symbol' => mro_monede_toate()[ $v ][1], 'precision' => mro_monede_toate()[ $v ][2] ) + $x ) ); } }, 1 ); } return $h;
	} );
	// Filtrul clasic, folosit de temele fara blocuri.
	add_filter( 'woocommerce_price_filter_widget_step', fn( $x ) => mro_valuta() && mro_curs( mro_valuta() ) > 1 ? 1 : $x );
	add_filter( 'woocommerce_price_filter_widget_min_amount', fn( $x ) => mro_valuta() ? floor( $x / mro_curs( mro_valuta() ) ) : $x ); add_filter( 'woocommerce_price_filter_widget_max_amount', fn( $x ) => mro_valuta() ? ceil( $x / mro_curs( mro_valuta() ) ) : $x );
	add_action( 'wp_enqueue_scripts', fn() => mro_valuta() && wp_script_is( 'wc-price-slider', 'registered' ) ? wp_add_inline_script( 'wc-price-slider', 'window.woocommerce_price_slider_params&&(woocommerce_price_slider_params.currency_format_symbol=' . wp_json_encode( mro_monede_toate()[ mro_valuta() ][1] ) . ')', 'before' ) : null, 99 );
}
