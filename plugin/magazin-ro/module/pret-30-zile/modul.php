<?php
/**
 * Istoricul preturilor. La reduceri arata cel mai mic pret din cele 30 de zile dinaintea reducerii (Directiva Omnibus, preluata in legea romana).
 * Pretul se noteaza la fiecare salvare si o data pe zi, ca sa prinda si reducerile programate sau promotiile.
 */
defined( 'ABSPATH' ) || exit;
if ( ! function_exists( 'mro_pret_noteaza' ) ) {
	function mro_pret_noteaza( WC_Product $p, ?int $acum = null ): void {
		global $wpdb; $t = $wpdb->prefix . 'mro_preturi';
		if ( $p->is_type( array( 'variable', 'grouped' ) ) || '' === $p->get_price() ) { return; }
		$pret = round( (float) $p->get_price(), 2 ); $u = $wpdb->get_var( $wpdb->prepare( "SELECT pret FROM $t WHERE produs=%d ORDER BY id DESC LIMIT 1", $p->get_id() ) );
		if ( null === $u || abs( (float) $u - $pret ) > 0.004 ) { $wpdb->insert( $t, array( 'produs' => $p->get_id(), 'pret' => $pret, 'de_la' => gmdate( 'Y-m-d H:i:s', $acum ?? time() ) ) ); }
	}
	/** Cel mai mic pret din cele 30 de zile dinaintea pretului de acum; null daca nu exista istoric. */
	function mro_pret_minim( WC_Product $p ): ?float {
		global $wpdb; $r = $wpdb->get_results( $wpdb->prepare( "SELECT pret, de_la FROM {$wpdb->prefix}mro_preturi WHERE produs=%d ORDER BY id DESC LIMIT 200", $p->get_id() ) );
		if ( $r && abs( (float) $r[0]->pret - (float) $p->get_price() ) < 0.005 ) { $start = strtotime( $r[0]->de_la . ' UTC' ); array_shift( $r ); } else { $start = time(); }
		$m = null;
		foreach ( $r as $x ) { $m = null === $m ? (float) $x->pret : min( $m, (float) $x->pret ); if ( strtotime( $x->de_la . ' UTC' ) <= $start - 30 * DAY_IN_SECONDS ) { break; } }
		return $m;
	}
}
return array(
	'titlu' => 'Cel mai mic preț din 30 de zile', 'grup' => 'legal', 'descriere' => 'Ține istoricul prețurilor și scrie la produsele reduse care a fost cel mai mic preț din cele 30 de zile dinaintea reducerii.',
	'activare' => function () { mro_tabel( 'preturi', "id bigint unsigned NOT NULL AUTO_INCREMENT,\nprodus bigint unsigned NOT NULL,\npret decimal(12,2) NOT NULL,\nde_la datetime NOT NULL,\nPRIMARY KEY  (id),\nKEY produs (produs,id)" ); },
	'porneste' => function () {
		mro_cron( 'mro_preturi', 'daily' );
		add_action( 'mro_preturi', function () {
			$pag = 1;
			do { $l = wc_get_products( array( 'type' => array( 'simple', 'variation', 'external' ), 'status' => 'publish', 'limit' => 200, 'page' => $pag++, 'orderby' => 'ID', 'order' => 'ASC' ) ); array_map( 'mro_pret_noteaza', $l ); } while ( $l );
		} );
		add_action( 'woocommerce_after_product_object_save', fn( $p ) => 'publish' === $p->get_status() ? mro_pret_noteaza( wc_get_product( $p->get_id() ) ?: $p ) : null );
		add_action( 'before_delete_post', function ( $id ) { global $wpdb; if ( in_array( get_post_type( $id ), array( 'product', 'product_variation' ), true ) ) { $wpdb->delete( $wpdb->prefix . 'mro_preturi', array( 'produs' => $id ) ); } } );
		$text = function ( $p ): string {
			if ( ! $p || $p->is_type( 'variable' ) || ! $p->is_on_sale() ) { return ''; }
			$m = mro_pret_minim( $p ) ?? (float) $p->get_regular_price();
			return $m > 0 ? '<p class="mro-pret-30">Cel mai mic preț din ultimele 30 de zile: ' . wc_price( wc_get_price_to_display( $p, array( 'price' => $m ) ) ) . '</p>' : '';
		};
		add_action( 'mro_zona_produs-pret', fn( $p ) => print $text( $p ), 2 ); // phpcs:ignore
		add_filter( 'woocommerce_available_variation', function ( $d, $p, $v ) use ( $text ) { $d['price_html'] .= $text( $v ); return $d; }, 20, 3 );
	},
);
