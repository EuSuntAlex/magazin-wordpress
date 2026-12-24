<?php
/**
 * Reduceri pe linie de cos. Modulele raspund cu un procent la filtrul mro_reducere_linie; se aplica cel mai mare, nu se aduna.
 * Pretul de pornire se retine separat, ca recalcularea cosului sa nu aplice reducerea de doua ori.
 */
defined( 'ABSPATH' ) || exit;
add_action( 'woocommerce_before_calculate_totals', function ( $cos ) {
	static $baza = null, $redus = null;
	$baza  = $baza ?? new WeakMap();
	$redus = $redus ?? new WeakMap();
	if ( ! has_filter( 'mro_reducere_linie' ) ) {
		return;
	}
	foreach ( $cos->get_cart() as $k => $x ) {
		$p = $x['data'];
		if ( ! isset( $baza[ $p ] ) ) {
			$baza[ $p ] = (float) $p->get_price( 'edit' ) ?: (float) $p->get_price();
		}
		$proc = min( 95, max( 0, (float) apply_filters( 'mro_reducere_linie', 0, $x, $cos ) ) );
		if ( $proc > 0 ) {
			$p->set_price( round( $baza[ $p ] * ( 1 - $proc / 100 ), wc_get_price_decimals() ) );
			$redus[ $p ] = true;
		} elseif ( isset( $redus[ $p ] ) ) {
			$p->set_price( $baza[ $p ] );
			unset( $redus[ $p ] );
		}
	}
}, 20 );
