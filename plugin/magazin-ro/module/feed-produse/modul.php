<?php
/** Feed XML pentru Google Merchant Center si cataloagele Meta / TikTok: /feed-produse.xml. Se reface zilnic si dupa modificari. */
defined( 'ABSPATH' ) || exit;
if ( ! function_exists( 'mro_feed_scrie' ) ) {
	function mro_feed_cale(): string { return wp_upload_dir( null, false )['basedir'] . '/magazin-ro/feed-produse.xml'; }
	function mro_feed_scrie(): int { return mro_ca_vitrina( 'mro_feed_scrie_acum' ); }
	function mro_feed_scrie_acum(): int {
		$cale = mro_feed_cale(); wp_mkdir_p( dirname( $cale ) ); $n = 0;
		$x = new XMLWriter(); $x->openUri( "$cale.tmp" ); $x->startDocument( '1.0', 'UTF-8' ); $x->startElement( 'rss' ); $x->writeAttribute( 'version', '2.0' ); $x->writeAttribute( 'xmlns:g', 'http://base.google.com/ns/1.0' );
		$x->startElement( 'channel' ); $x->writeElement( 'title', get_bloginfo( 'name' ) ); $x->writeElement( 'link', home_url( '/' ) ); $x->writeElement( 'description', get_bloginfo( 'description' ) );
		$pr = fn( $v ) => number_format( (float) $v, 2, '.', '' ) . ' ' . get_woocommerce_currency(); $tx = fn( $h ) => trim( preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( strip_shortcodes( (string) $h ) ), ENT_QUOTES, 'UTF-8' ) ) );
		for ( $pag = 1; ; $pag++ ) {
			$l = wc_get_products( array( 'status' => 'publish', 'limit' => 100, 'page' => $pag, 'orderby' => 'ID', 'order' => 'ASC', 'type' => array( 'simple', 'variable' ) ) );
			foreach ( $l as $b ) {
				if ( 'yes' === $b->get_meta( '_mro_fara_feed' ) || 'hidden' === $b->get_catalog_visibility() || 'yes' === $b->get_meta( '_mro_card' ) ) { continue; }
				foreach ( $b->is_type( 'variable' ) ? array_filter( array_map( 'wc_get_product', $b->get_visible_children() ) ) : array( $b ) as $p ) {
					$img = $p->get_image_id() ?: $b->get_image_id(); $pret = wc_get_price_including_tax( $p, array( 'price' => $p->get_regular_price() ) );
					if ( ! $img || ! (float) $p->get_regular_price() ) { continue; } // Google respinge produsele fara poza sau pret
					$g = array( 'id' => $p->get_id(), 'title' => mb_substr( $tx( $p->get_name() ), 0, 150 ), 'description' => mb_substr( $tx( $p->get_description() ?: $b->get_description() ?: $b->get_short_description() ?: $p->get_name() ), 0, 5000 ), 'link' => $p->get_permalink(), 'image_link' => wp_get_attachment_image_url( $img, 'full' ), 'availability' => ! $p->is_in_stock() || mro_comenzi_oprite() ? 'out_of_stock' : ( $p->is_on_backorder() ? 'backorder' : 'in_stock' ), 'price' => $pr( $pret ), 'condition' => 'new', 'brand' => mro_feed_brand( $b ), 'gtin' => $p->get_global_unique_id(), 'mpn' => $p->get_sku(), 'google_product_category' => mro_set( 'feed-produse', 'categorie' ) );
					if ( $p->is_on_sale() && (float) $p->get_price() < (float) $p->get_regular_price() ) { $g['sale_price'] = $pr( wc_get_price_including_tax( $p ) ); }
					if ( ! $g['gtin'] && ! ( $g['mpn'] && $g['brand'] ) ) { $g['identifier_exists'] = 'no'; }
					if ( $p->is_type( 'variation' ) ) { $g['item_group_id'] = $b->get_id(); foreach ( $p->get_variation_attributes( false ) as $k => $v ) { foreach ( array( 'color' => '/culoare|color/', 'size' => '/marime|mărime|dimensiune|size/', 'material' => '/material/' ) as $c => $r ) { if ( preg_match( $r, $k ) ) { $g[ $c ] = $p->get_attribute( $k ); } } } }
					if ( $p->has_weight() ) { $g['shipping_weight'] = $p->get_weight() . ' ' . get_option( 'woocommerce_weight_unit' ); }
					$x->startElement( 'item' ); foreach ( $g as $k => $v ) { if ( '' !== (string) $v ) { $x->writeElement( "g:$k", preg_replace( '/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}]/u', '', (string) $v ) ); } }
					foreach ( array_slice( $b->get_gallery_image_ids(), 0, 10 ) as $i ) { $x->writeElement( 'g:additional_image_link', (string) wp_get_attachment_image_url( $i, 'full' ) ); }
					$cat = wc_get_product_terms( $b->get_id(), 'product_cat', array( 'orderby' => 'parent' ) ); if ( $cat ) { $u = end( $cat ); $x->writeElement( 'g:product_type', $tx( implode( ' > ', array_merge( array_map( fn( $i ) => get_term( $i )->name, array_reverse( get_ancestors( $u->term_id, 'product_cat' ) ) ), array( $u->name ) ) ) ) ); }
					$x->endElement(); $n++;
				}
			}
			$x->flush(); if ( count( $l ) < 100 ) { break; }
		}
		$x->endElement(); $x->endElement(); $x->endDocument(); $x->flush(); rename( "$cale.tmp", $cale ); // phpcs:ignore
		update_option( 'mro_feed', array( 'nr' => $n, 'cand' => current_time( 'mysql' ) ), false ); return $n;
	}
	function mro_feed_brand( $p ): string { $t = taxonomy_exists( 'product_brand' ) ? wc_get_product_terms( $p->get_id(), 'product_brand', array( 'fields' => 'names' ) ) : array(); return (string) ( $t[0] ?? mro_set( 'feed-produse', 'brand' ) ); }
}
return array(
	'titlu' => 'Feed Google, Meta și TikTok', 'grup' => 'marketing', 'descriere' => 'Fișier XML cu toate produsele și variantele, la /feed-produse.xml. Se pune în Merchant Center, Meta Commerce Manager sau TikTok.',
	'setari' => array( 'brand' => array( 'eticheta' => 'Brand, dacă produsul nu are', 'tip' => 'text', 'implicit' => '' ), 'categorie' => array( 'eticheta' => 'Categoria Google (cod)', 'tip' => 'text', 'implicit' => '', 'ajutor' => 'De exemplu 696 pentru decorațiuni. Opțional.' ) ),
	'porneste' => function () {
		mro_cron( 'mro_feed', 'daily' ); add_action( 'mro_feed', 'mro_feed_scrie' );
		foreach ( array( 'woocommerce_update_product', 'woocommerce_variation_set_stock_status', 'woocommerce_product_set_stock_status' ) as $h ) { add_action( $h, fn() => wp_next_scheduled( 'mro_feed_curand' ) ?: wp_schedule_single_event( time() + 600, 'mro_feed_curand' ) ); }
		add_action( 'mro_feed_curand', 'mro_feed_scrie' ); add_action( 'mro_vacanta_prag', 'mro_feed_scrie' );
		add_action( 'parse_request', function ( $w ) { if ( 'feed-produse.xml' !== trim( (string) wp_parse_url( $_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH ), '/' ) && ! str_ends_with( (string) wp_parse_url( $_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH ), '/feed-produse.xml' ) ) { return; } if ( ! is_file( mro_feed_cale() ) ) { mro_feed_scrie(); } header( 'Content-Type: application/xml; charset=utf-8' ); header( 'X-Robots-Tag: noindex' ); readfile( mro_feed_cale() ); exit; } ); // phpcs:ignore
		add_action( 'woocommerce_product_options_advanced', fn() => woocommerce_wp_checkbox( array( 'id' => '_mro_fara_feed', 'label' => 'Scoate din feed', 'description' => 'Nu apare în Google Shopping și în cataloagele Meta / TikTok' ) ) );
		add_action( 'woocommerce_admin_process_product_object', fn( $p ) => isset( $_POST['product-type'] ) ? $p->update_meta_data( '_mro_fara_feed', isset( $_POST['_mro_fara_feed'] ) ? 'yes' : '' ) : null ); // phpcs:ignore
	},
);
