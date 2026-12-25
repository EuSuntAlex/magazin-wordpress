<?php
/** Feeduri XML cu produsele: /feed-produse.xml pentru Google Merchant Center si cataloagele Meta / TikTok, /feed-compari.xml pentru Compari. Se refac zilnic, dupa modificari si cand se schimba livrarea sau promotiile. */
defined( 'ABSPATH' ) || exit;
require_once __DIR__ . '/scrie.php';
return array(
	'titlu' => 'Feed Google, Meta, TikTok și Compari', 'grup' => 'marketing', 'descriere' => 'Fișier XML cu toate produsele și variantele, la /feed-produse.xml. Se pune în Merchant Center, Meta Commerce Manager sau TikTok. Pentru Compari pornești mai jos un fișier separat.',
	'setari' => array(
		'brand' => array( 'eticheta' => 'Brand, dacă produsul nu are', 'tip' => 'text', 'implicit' => '' ), 'categorie' => array( 'eticheta' => 'Categoria Google (cod)', 'tip' => 'text', 'implicit' => '', 'ajutor' => 'De exemplu 696 pentru decorațiuni. Opțional.' ),
		'transport' => array( 'eticheta' => 'Pune în feed și cât costă livrarea', 'tip' => 'da_nu', 'implicit' => 0, 'ajutor' => 'Google îl arată lângă preț. Vine din setările de livrare ale magazinului, cu pragul de transport gratuit. Un preț scris ca formulă nu apare. Dacă l-ai pus și în Merchant Center, contează cel din feed.' ),
		'compari' => array( 'eticheta' => 'Feed pentru Compari', 'tip' => 'da_nu', 'implicit' => 0, 'ajutor' => 'La /feed-compari.xml. Adresa o pui în contul tău de la Compari. Produsele terminate nu intră, fiindcă acolo plătești fiecare clic.' ),
	),
	'porneste' => function () {
		mro_cron( 'mro_feed', 'daily' ); add_action( 'mro_feed', 'mro_feed_scrie' );
		foreach ( array( 'woocommerce_update_product', 'woocommerce_variation_set_stock_status', 'woocommerce_product_set_stock_status' ) as $h ) { add_action( $h, fn() => wp_next_scheduled( 'mro_feed_curand' ) ?: wp_schedule_single_event( time() + 600, 'mro_feed_curand' ) ); }
		add_action( 'mro_feed_curand', 'mro_feed_scrie' ); add_action( 'mro_vacanta_prag', 'mro_feed_scrie' );
		add_action( 'parse_request', function () { $u = (string) wp_parse_url( $_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH ); if ( preg_match( '#/feed-(\w+)\.xml$#', $u, $m ) && isset( mro_feeduri()[ $m[1] ] ) ) { mro_feed_trimite( $m[1] ); } } ); // phpcs:ignore
		add_action( 'woocommerce_product_options_advanced', fn() => woocommerce_wp_checkbox( array( 'id' => '_mro_fara_feed', 'label' => 'Scoate din feed', 'description' => 'Nu apare în Google Shopping, în Compari și în cataloagele Meta / TikTok' ) ) );
		add_action( 'woocommerce_admin_process_product_object', fn( $p ) => isset( $_POST['product-type'] ) ? $p->update_meta_data( '_mro_fara_feed', isset( $_POST['_mro_fara_feed'] ) ? 'yes' : '' ) : null ); // phpcs:ignore
	},
);
