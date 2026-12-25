<?php
/** Culorile in catalog: mostrele din filtru si, cand cineva filtreaza dupa o culoare, poza si linkul variantei cu acea culoare. */
defined( 'ABSPATH' ) || exit;
if ( function_exists( 'mro_mostre_filtrate' ) ) { return; }

/** Atributele dupa care e filtrata pagina: pa_culoare => [rosu, alb], in ordinea alegerii. Si pagina unui atribut (/culoare/rosu/) e un filtru. */
function mro_mostre_filtrate(): array {
	static $r = null; if ( null !== $r || ! did_action( 'wp' ) ) { return $r ?? array(); } $r = array();
	foreach ( $_GET as $k => $v ) { // phpcs:ignore
		$t = is_string( $v ) && str_starts_with( (string) $k, 'filter_' ) ? wc_attribute_taxonomy_name( substr( (string) $k, 7 ) ) : ''; $l = $t && taxonomy_exists( $t ) ? array_filter( array_map( 'sanitize_title', array_slice( explode( ',', wp_unslash( $v ) ), 0, 20 ) ) ) : array(); if ( $l ) { $r[ $t ] = array_values( $l ); }
	}
	$x = is_tax() ? get_queried_object() : null; if ( $x instanceof WP_Term && taxonomy_is_product_attribute( $x->taxonomy ) ) { $r[ $x->taxonomy ] ??= array( $x->slug ); }
	return $r;
}
/** Varianta care se potriveste cu filtrul: [poza ei sau 0, atributele pentru link]. Null daca produsul nu are variante dupa atributele filtrate. */
function mro_mostre_varianta( WC_Product $p ): ?array {
	static $m = array(); $f = mro_mostre_filtrate(); $id = $p->get_id(); if ( ! $f || ! $p->is_type( 'variable' ) || ! $id ) { return null; } if ( array_key_exists( $id, $m ) ) { return $m[ $id ]; }
	global $wpdb; $ch = array_map( fn( $t ) => 'attribute_' . $t, array_keys( $f ) ); $semn = implode( ',', array_fill( 0, count( $ch ) + 2, '%s' ) );
	$q = $wpdb->get_results( $wpdb->prepare( "SELECT v.ID, m.meta_key, m.meta_value FROM {$wpdb->posts} v JOIN {$wpdb->postmeta} m ON m.post_id=v.ID AND m.meta_key IN ($semn) WHERE v.post_parent=%d AND v.post_type='product_variation' AND v.post_status='publish' ORDER BY v.menu_order, v.ID", ...array_merge( $ch, array( '_thumbnail_id', '_stock_status', $id ) ) ) ); // phpcs:ignore
	$v = array(); foreach ( $q as $x ) { $v[ $x->ID ][ $x->meta_key ] = (string) $x->meta_value; } $bun = null; $nota = -1;
	foreach ( $v as $x ) {
		$a = array(); $n = 0; foreach ( $f as $t => $l ) { $z = $x[ "attribute_$t" ] ?? ''; if ( '' === $z ) { continue; } $poz = array_search( $z, $l, true ); if ( false === $poz ) { continue 2; } $a[ "attribute_$t" ] = $z; $n += 1000 - 10 * $poz; } if ( ! $a ) { continue; }
		$n += ( 'outofstock' === ( $x['_stock_status'] ?? '' ) ? 0 : 4 ) + ( (int) ( $x['_thumbnail_id'] ?? 0 ) ? 2 : 0 ); if ( $n > $nota ) { $nota = $n; $bun = array( (int) ( $x['_thumbnail_id'] ?? 0 ), $a ); } // intai culoarea aleasa prima, apoi cea in stoc, apoi cea cu poza
	}
	return $m[ $id ] = $bun;
}

/** Optiunile unui filtru, cu mostrele culorilor puse la Produse > Atribute. Un atribut fara nicio culoare ramane doar cu text. */
function mro_mostre_optiuni( array $l ): array {
	static $m = array(); $t = (string) ( $l[0]['type'] ?? '' ); if ( ! str_starts_with( $t, 'attribute/' ) || isset( $l[0]['visual'] ) ) { return $l; }
	if ( ! isset( $m[ $t ] ) ) { $x = get_terms( array( 'taxonomy' => wc_attribute_taxonomy_name( substr( $t, 10 ) ), 'hide_empty' => false ) ); $m[ $t ] = array(); foreach ( is_array( $x ) ? $x : array() as $y ) { $m[ $t ][ $y->slug ] = sanitize_hex_color( (string) get_term_meta( $y->term_id, '_mro_culoare', true ) ); } $m[ $t ] = array_filter( $m[ $t ] ); }
	return $m[ $t ] ? array_map( fn( $i ) => $i + array( 'visual' => isset( $m[ $t ][ $i['value'] ] ) ? array( 'type' => 'color', 'value' => $m[ $t ][ $i['value'] ] ) : array( 'type' => 'none', 'value' => '' ) ), $l ) : $l;
}

function mro_mostre_catalog(): void {
	// Lista din filtru stie sa deseneze mostre, daca primeste culorile. I le dam si cand o face serverul, si in datele din care se redeseneaza in pagina.
	add_filter( 'register_block_type_args', function ( $a, $n ) {
		if ( ! in_array( $n, array( 'woocommerce/product-filter-checkbox-list', 'woocommerce/product-filter-chips' ), true ) || ! is_callable( $a['render_callback'] ?? null ) ) { return $a; } $f = $a['render_callback'];
		return array( 'render_callback' => function ( $x, $c, $b ) use ( $f ) { if ( ! empty( $b->context['woocommerce/selectableItems']['items'] ) ) { $b->context['woocommerce/selectableItems']['items'] = mro_mostre_optiuni( $b->context['woocommerce/selectableItems']['items'] ); } return $f( $x, $c, $b ); } ) + $a;
	}, 10, 2 );
	add_filter( 'render_block_woocommerce/product-filter-attribute', function ( $h ) {
		$t = new WP_HTML_Tag_Processor( (string) $h ); $x = $t->next_tag( array( 'class_name' => 'wp-block-woocommerce-product-filter-attribute' ) ) ? json_decode( (string) $t->get_attribute( 'data-wp-context' ), true ) : null; if ( empty( $x['items'] ) ) { return $h; }
		$x['items'] = mro_mostre_optiuni( $x['items'] ); $t->set_attribute( 'data-wp-context', (string) wp_json_encode( $x, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP ) ); return $t->get_updated_html();
	} );
	add_filter( 'woocommerce_product_get_image_id', fn( $i, $p ) => is_admin() || ! ( $v = mro_mostre_varianta( $p ) ) ? $i : ( $v[0] ?: $i ), 10, 2 );
	$link = function ( $h, $b, $inst ) {
		$p = $h && mro_mostre_filtrate() && ! empty( $inst->context['postId'] ) ? wc_get_product( $inst->context['postId'] ) : null; $v = $p ? mro_mostre_varianta( $p ) : null; if ( ! $v ) { return $h; }
		$u = $p->get_permalink(); $t = new WP_HTML_Tag_Processor( $h ); while ( $t->next_tag( 'a' ) ) { if ( $u === html_entity_decode( (string) $t->get_attribute( 'href' ) ) ) { $t->set_attribute( 'href', add_query_arg( $v[1], $u ) ); } } return $t->get_updated_html();
	};
	add_filter( 'render_block_woocommerce/product-image', $link, 5, 3 ); add_filter( 'render_block_core/post-title', $link, 5, 3 );
	add_filter( 'woocommerce_loop_product_link', fn( $u, $p ) => $p instanceof WC_Product && ( $v = mro_mostre_varianta( $p ) ) ? add_query_arg( $v[1], $u ) : $u, 10, 2 );
}
