<?php
/** SEO de baza. Daca exista Yoast, Rank Math, SEOPress sau AIOSEO, modulul se da la o parte singur. */
defined( 'ABSPATH' ) || exit;
return array(
	'titlu' => 'SEO', 'grup' => 'marketing', 'descriere' => 'Titlu și descriere pentru fiecare pagină, produs și categorie, imagine pentru rețele sociale, date structurate despre firmă. Se oprește singur dacă instalezi Yoast sau Rank Math.',
	'setari' => array( 'imagine' => array( 'eticheta' => 'Imagine pentru distribuire (adresă)', 'tip' => 'url', 'implicit' => '' ), 'descriere' => array( 'public' => 1, 'eticheta' => 'Descrierea magazinului', 'tip' => 'zona', 'implicit' => '' ), 'gsc' => array( 'eticheta' => 'Cod Google Search Console', 'tip' => 'text', 'implicit' => '' ) ),
	'porneste' => function () {
		if ( defined( 'WPSEO_VERSION' ) || defined( 'RANK_MATH_VERSION' ) || defined( 'SEOPRESS_VERSION' ) || defined( 'AIOSEO_VERSION' ) ) { return; }
		$meta = fn( $k ) => is_singular() || is_shop() ? get_post_meta( is_shop() ? wc_get_page_id( 'shop' ) : get_queried_object_id(), $k, true ) : ( is_tax() || is_category() || is_tag() ? get_term_meta( get_queried_object_id(), $k, true ) : '' );
		$desc = function () use ( $meta ): string {
			$d = $meta( '_mro_descriere' );
			if ( ! $d ) { if ( is_front_page() ) { $d = mro_set( 'seo', 'descriere' ) ?: get_bloginfo( 'description' ); } elseif ( is_singular() ) { $p = get_post(); $d = $p->post_excerpt ?: ( 'page' === $p->post_type && str_contains( $p->post_content, '[' ) ? '' : $p->post_content ); } elseif ( is_tax() || is_category() ) { $d = term_description(); } }
			$d = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( strip_shortcodes( excerpt_remove_blocks( mro_tradu_html( (string) $d ) ) ) ) ) ); return mb_strlen( $d ) > 160 ? preg_replace( '/\s+\S*$/u', '', mb_substr( $d, 0, 158 ) ) . '…' : $d;
		};
		add_filter( 'pre_get_document_title', fn( $t ) => $meta( '_mro_titlu' ) ?: $t, 20 );
		add_filter( 'document_title_separator', fn() => '|' );
		add_action( 'wp_head', function () use ( $desc ) {
			$d = $desc(); $t = wp_get_document_title(); $img = is_singular() && has_post_thumbnail() ? get_the_post_thumbnail_url( null, 'large' ) : ''; if ( ! $img && is_tax( 'product_cat' ) ) { $img = wp_get_attachment_image_url( (int) get_term_meta( get_queried_object_id(), 'thumbnail_id', true ), 'large' ); } $img = $img ?: mro_set( 'seo', 'imagine' );
			$u = is_singular() ? get_permalink() : ( is_tax() || is_category() ? get_term_link( get_queried_object() ) : ( is_shop() ? wc_get_page_permalink( 'shop' ) : home_url( '/' ) ) );
			if ( $d ) { echo '<meta name="description" content="' . esc_attr( $d ) . "\">\n"; }
			if ( ! is_singular() && ! is_search() && ! is_404() && ! is_paged() && ! is_wp_error( $u ) ) { echo '<link rel="canonical" href="' . esc_url( $u ) . "\">\n"; }
			foreach ( array( 'og:site_name' => get_bloginfo( 'name' ), 'og:locale' => get_locale(), 'og:type' => is_product() ? 'product' : ( is_single() ? 'article' : 'website' ), 'og:title' => $t, 'og:description' => $d, 'og:url' => is_wp_error( $u ) ? '' : $u, 'og:image' => $img ) as $k => $v ) { if ( $v ) { echo '<meta property="' . esc_attr( $k ) . '" content="' . esc_attr( $v ) . "\">\n"; } }
			echo '<meta name="twitter:card" content="' . ( $img ? 'summary_large_image' : 'summary' ) . "\">\n"; if ( mro_set( 'seo', 'gsc' ) ) { echo '<meta name="google-site-verification" content="' . esc_attr( mro_set( 'seo', 'gsc' ) ) . "\">\n"; }
			if ( is_front_page() ) { $o = array_filter( array( '@type' => 'OnlineStore', '@id' => home_url( '/#firma' ), 'name' => get_bloginfo( 'name' ), 'legalName' => mro_firma( 'denumire' ), 'taxID' => mro_firma( 'cui' ), 'url' => home_url( '/' ), 'logo' => get_site_icon_url() ?: null, 'email' => mro_firma( 'email' ), 'telephone' => mro_firma( 'telefon' ), 'address' => mro_firma( 'sediu' ), 'sameAs' => array_values( array_filter( array( mro_firma( 'facebook' ), mro_firma( 'instagram' ), mro_firma( 'tiktok' ) ) ) ) ) ); echo '<script type="application/ld+json">' . wp_json_encode( array( '@context' => 'https://schema.org', '@graph' => array( $o, array( '@type' => 'WebSite', 'url' => home_url( '/' ), 'name' => get_bloginfo( 'name' ), 'publisher' => array( '@id' => home_url( '/#firma' ) ) ) ) ), JSON_HEX_TAG | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) . "</script>\n"; }
		}, 2 );
		add_filter( 'wp_robots', function ( $r ) { if ( is_cart() || is_checkout() || is_account_page() || is_search() || is_page( (int) ( get_option( 'mro_pagini' )['favorite'] ?? -1 ) ) || array_intersect( array_keys( $_GET ), array( 'orderby', 'min_price', 'max_price', 'filter_stock_status', 'add-to-cart' ) ) ) { $r['noindex'] = true; $r['follow'] = true; } return $r; } ); // phpcs:ignore
		add_filter( 'wp_sitemaps_add_provider', fn( $p, $n ) => 'users' === $n ? false : $p, 10, 2 );
		$camp = fn( $t, $d ) => '<p><label><strong>Titlu în Google</strong><br><input type="text" class="widefat" name="mro_titlu" value="' . esc_attr( $t ) . '" maxlength="70"></label></p><p><label><strong>Descriere în Google</strong><br><textarea class="widefat" name="mro_descriere" rows="3" maxlength="170">' . esc_textarea( $d ) . '</textarea></label></p><p class="description">Goale = se completează singure din conținut.</p>';
		add_action( 'add_meta_boxes', fn() => add_meta_box( 'mro-seo', 'SEO', function ( $p ) use ( $camp ) { wp_nonce_field( 'mro_seo', 'mro_seo' ); echo $camp( get_post_meta( $p->ID, '_mro_titlu', true ), get_post_meta( $p->ID, '_mro_descriere', true ) ); }, array( 'post', 'page', 'product' ), 'normal', 'low' ) ); // phpcs:ignore
		add_action( 'save_post', function ( $id ) { if ( isset( $_POST['mro_seo'] ) && wp_verify_nonce( sanitize_key( $_POST['mro_seo'] ), 'mro_seo' ) && current_user_can( 'edit_post', $id ) ) { update_post_meta( $id, '_mro_titlu', mro_cere( 'mro_titlu' ) ); update_post_meta( $id, '_mro_descriere', mro_cere( 'mro_descriere' ) ); } } );
		add_action( 'product_cat_edit_form_fields', fn( $t ) => print '<tr class="form-field"><th>SEO</th><td>' . $camp( get_term_meta( $t->term_id, '_mro_titlu', true ), get_term_meta( $t->term_id, '_mro_descriere', true ) ) . '</td></tr>' );
		add_action( 'edited_product_cat', function ( $id ) { if ( isset( $_POST['mro_titlu'] ) && current_user_can( 'manage_product_terms' ) ) { update_term_meta( $id, '_mro_titlu', mro_cere( 'mro_titlu' ) ); update_term_meta( $id, '_mro_descriere', mro_cere( 'mro_descriere' ) ); } } ); // phpcs:ignore
	},
);
