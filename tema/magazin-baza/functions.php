<?php
defined( 'ABSPATH' ) || exit;

add_action( 'after_setup_theme', function () {
	add_theme_support( 'magazin-ro-zone' ); // tema aseaza singura zonele pluginului
	add_theme_support( 'wc-product-gallery-zoom' );
	add_theme_support( 'wc-product-gallery-lightbox' );
	add_theme_support( 'wc-product-gallery-slider' );
	add_theme_support( 'woocommerce', array( 'thumbnail_image_width' => 640, 'single_image_width' => 1100, 'product_grid' => array( 'default_columns' => 4 ) ) );
	add_theme_support( 'editor-styles' );
	add_editor_style( is_child_theme() ? array( '../magazin-baza/style.css', 'style.css' ) : 'style.css' );
} );

add_action( 'wp_enqueue_scripts', function () {
	wp_enqueue_style( 'magazin-baza', get_template_directory_uri() . '/style.css', array(), (string) filemtime( get_template_directory() . '/style.css' ) );
	if ( is_child_theme() ) { wp_enqueue_style( 'magazin-client', get_stylesheet_uri(), array( 'magazin-baza' ), (string) filemtime( get_stylesheet_directory() . '/style.css' ) ); } // tema clientului
}, 20 );

// Fonturile se incarca primele, ca textul sa nu sara.
add_action( 'wp_head', function () {
	echo '<link rel="preload" href="' . esc_url( get_theme_file_uri( 'assets/fonturi/instrument-sans-latin-wdth-normal.woff2' ) ) . '" as="font" type="font/woff2" crossorigin>' . "\n";
}, 1 );

add_action( 'init', function () {
	register_block_pattern_category( 'magazin-baza', array( 'label' => 'Magazin' ) );
}, 5 );

// Pozele de produs se taie la 5:6, ca in grila.
add_filter( 'woocommerce_get_image_size_thumbnail', fn() => array( 'width' => 640, 'height' => 768, 'crop' => 1 ) );
add_filter( 'loop_shop_per_page', fn() => 24 );
add_filter( 'woocommerce_output_related_products_args', fn( $a ) => array( 'posts_per_page' => 4, 'columns' => 4 ) + $a );
add_filter( 'woocommerce_product_tabs', function ( $t ) {
	if ( isset( $t['additional_information'] ) ) {
		$t['additional_information']['title'] = 'Detalii';
	}
	return $t;
} );

// La finalizarea comenzii, poza langa fiecare produs.
add_filter( 'woocommerce_cart_item_name', fn( $n, $x ) => is_checkout() ? $x['data']->get_image( 'woocommerce_gallery_thumbnail', array( 'alt' => '', 'class' => 'comanda__poza' ) ) . $n : $n, 10, 2 );

/** Linkul unei pagini create de sablon sau al unei pagini WooCommerce. */
function magazin_baza_link( string $cheie ): string {
	$wc = array( 'magazin' => 'shop', 'cont' => 'myaccount', 'cos' => 'cart' );
	if ( isset( $wc[ $cheie ] ) && function_exists( 'wc_get_page_permalink' ) ) {
		return wc_get_page_permalink( $wc[ $cheie ] );
	}
	return ( function_exists( 'mro_pagina_url' ) ? mro_pagina_url( $cheie ) : '' ) ?: home_url( "/$cheie/" );
}
add_shortcode( 'link_cont', fn() => '<a class="antet__cont" href="' . esc_url( magazin_baza_link( 'cont' ) ) . '">Cont</a>' );

// WooCommerce adauga singur in meniu iconite pentru cont si cos; tema le are deja in antet.
add_filter( 'hooked_block_types', fn( $b ) => array_diff( $b, array( 'woocommerce/customer-account', 'woocommerce/mini-cart' ) ), 99 );

/** Filtrele din adresa paginii: culoare, pret, categorie. */
function magazin_baza_filtre(): array {
	return preg_grep( '/^(min_price|max_price|rating_filter|filter_|query_type_|categories|tags|brands)/', array_map( 'strval', array_keys( $_GET ) ) ); // phpcs:ignore
}
// O cautare cu un singur rezultat deschide direct produsul. Dupa un filtru nu: clientul nu l-ar mai putea scoate.
add_filter( 'woocommerce_redirect_single_search_result', fn( $da ) => $da && ! magazin_baza_filtre() );

// Cand nu e niciun produs, catalogul are butoane care scot filtrele sau arata tot.
add_filter( 'render_block_woocommerce/product-collection-no-results', function ( $h ) {
	if ( '' === trim( (string) $h ) ) {
		return $h;
	}
	$f = magazin_baza_filtre();
	$u = preg_replace( '#/page/\d+/#', '/', remove_query_arg( $f ) ); $m = magazin_baza_link( 'magazin' );
	$b = fn( $u, $t, $x = '' ) => '<a class="wp-block-button__link wp-element-button' . $x . '" href="' . esc_url( $u ) . '">' . $t . '</a>';
	return $h . ( is_search() && ! $f ? '<p>Încearcă un cuvânt mai scurt sau doar numele produsului.</p>' : '' ) . '<p class="catalog__gol">' . ( $f ? $b( $u, 'Scoate filtrele' ) : '' ) . ( $f && wp_make_link_relative( $m ) === $u ? '' : $b( $m, 'Vezi toate produsele', $f ? ' contur' : '' ) ) . '</p>';
} );

// Completeaza ultimul rand din catalog cu un indemn, ca sa nu ramana un produs singur.
add_filter( 'render_block_woocommerce/product-template', function ( $h, $b, $i ) {
	if ( empty( $i->context['query']['inherit'] ) || ! ( $n = preg_match_all( '/<li[\s>]/', $h ) ) ) {
		return $h;
	}
	$l = ( 3 - $n % 3 ) % 3; $m = $n % 2; $p = strrpos( $h, '</ul>' );
	return $l + $m && false !== $p ? substr( $h, 0, $p ) . '<li class="umplutura l' . $l . ' m' . $m . '"><p class="t">Nu găsești ce cauți?</p><p><a href="' . esc_url( magazin_baza_link( 'contact' ) ) . '">Scrie-ne și te ajutăm să alegi</a></p></li>' . substr( $h, $p ) : $h;
}, 10, 3 );
