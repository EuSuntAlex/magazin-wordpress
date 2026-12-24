<?php
/** Promotii pe categorii, programate. Se afiseaza ca pret redus obisnuit, cu pretul vechi taiat. */
defined( 'ABSPATH' ) || exit;
return array(
	'titlu' => 'Promoții pe categorii', 'grup' => 'vanzare', 'descriere' => 'Reducere procentuală pe o categorie sau pe tot magazinul, cu dată de început și de sfârșit. Dacă produsul are deja un preț redus, rămâne cel mai mic.',
	'setari' => array( 'reguli' => array( 'eticheta' => 'Promoții, una pe rând', 'tip' => 'zona', 'implicit' => '', 'ajutor' => 'categorie | procent | început | sfârșit. Exemplu: vaze | 20 | 2026-11-27 | 2026-11-30. Pentru tot magazinul scrie „toate”. Dacă produsul a costat la fel sau mai puțin în ultimele 30 de zile, promoția îi scade prețul, dar nu apare ca reducere.' ) ),
	'porneste' => function () {
		$active = function (): array {
			static $r = null; if ( null !== $r ) { return $r; } $r = array(); $azi = current_time( 'Y-m-d' );
			foreach ( preg_split( '/\R/', (string) mro_set( 'promotii', 'reguli' ) ) as $l ) {
				$x = array_map( 'trim', explode( '|', $l ) ); if ( count( $x ) < 2 || (float) $x[1] <= 0 ) { continue; }
				if ( ( ! empty( $x[2] ) && $azi < $x[2] ) || ( ! empty( $x[3] ) && $azi > $x[3] ) ) { continue; }
				$t = 'toate' === mb_strtolower( $x[0] ) ? 0 : get_term_by( 'slug', sanitize_title( $x[0] ), 'product_cat' );
				if ( false !== $t ) { $r[] = array( $t ? array_merge( array( $t->term_id ), get_term_children( $t->term_id, 'product_cat' ) ) : array(), min( 90, (float) $x[1] ) ); }
			}
			return $r;
		};
		// In panou raman preturile scrise de magazin.
		$aici = fn(): bool => ! is_admin() || wp_doing_ajax() || mro_vitrina();
		$proc = function ( $p ) use ( $active, $aici ): float {
			static $c = array(); if ( ! $aici() ) { return 0; } $id = $p->is_type( 'variation' ) ? $p->get_parent_id() : $p->get_id(); if ( isset( $c[ $id ] ) ) { return $c[ $id ]; }
			$m = 0; if ( $active() ) { $t = wc_get_product_term_ids( $id, 'product_cat' ); foreach ( $active() as $r ) { if ( ! $r[0] || array_intersect( $r[0], $t ) ) { $m = max( $m, $r[1] ); } } } return $c[ $id ] = $m;
		};
		$pret = function ( $v, $p ) use ( $proc ) { $x = $proc( $p ); $n = (float) $p->get_regular_price( 'edit' ); if ( ! $x || ! $n ) { return $v; } $r = round( $n * ( 1 - $x / 100 ), wc_get_price_decimals() ); return '' === $v || null === $v || $r < (float) $v ? (string) $r : $v; };
		foreach ( array( 'woocommerce_product_get_price', 'woocommerce_product_get_sale_price', 'woocommerce_product_variation_get_price', 'woocommerce_product_variation_get_sale_price' ) as $h ) { add_filter( $h, $pret, 20, 2 ); }
		foreach ( array( 'woocommerce_variation_prices_price', 'woocommerce_variation_prices_sale_price' ) as $h ) { add_filter( $h, fn( $v, $p ) => $pret( $v, $p ), 20, 2 ); }
		add_filter( 'woocommerce_product_is_on_sale', fn( $d, $p ) => $d || ( $proc( $p ) > 0 && ! $p->is_type( array( 'grouped', 'external', 'variable' ) ) && (float) $p->get_price() < (float) $p->get_regular_price() ), 20, 2 );
		add_filter( 'woocommerce_get_variation_prices_hash', function ( $h ) use ( $active, $aici ) { $h[] = md5( wp_json_encode( $aici() ? $active() : array() ) ); return $h; } );
		// Promotia este deja in pret; linia de cos nu mai trebuie sa plece de la pretul intreg.
	},
);
