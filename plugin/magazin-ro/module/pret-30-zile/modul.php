<?php
/**
 * Istoricul preturilor. O reducere se anunta fata de cel mai mic pret din cele 30 de zile dinaintea ei: pretul taiat, procentul, fluxul pentru Google
 * si datele structurate pornesc toate de aici (HG 947/2000, art. 4^1; CJUE C-330/23 pentru procent). Pretul scris de magazin nu se atinge.
 * Pretul se noteaza la fiecare salvare si o data pe zi, ca sa prinda si reducerile programate sau promotiile.
 */
defined( 'ABSPATH' ) || exit;
if ( ! function_exists( 'mro_pret_noteaza' ) ) {
	function mro_pret_noteaza( WC_Product $p, ?int $acum = null ): void {
		global $wpdb; $t = $wpdb->prefix . 'mro_preturi';
		// Pretul vazut de cumparator, cu promotiile pe categorii, si cand produsul se salveaza din panou.
		$pret = $p->is_type( array( 'variable', 'grouped' ) ) ? '' : mro_ca_vitrina( fn() => $p->get_price() ); if ( '' === $pret ) { return; }
		$pret = round( (float) $pret, 2 ); $u = $wpdb->get_var( $wpdb->prepare( "SELECT pret FROM $t WHERE produs=%d ORDER BY id DESC LIMIT 1", $p->get_id() ) );
		if ( null === $u || abs( (float) $u - $pret ) > 0.004 ) { $wpdb->insert( $t, array( 'produs' => $p->get_id(), 'pret' => $pret, 'de_la' => gmdate( 'Y-m-d H:i:s', $acum ?? time() ) ) ); update_option( 'mro_preturi_nr', (int) get_option( 'mro_preturi_nr' ) + 1 ); }
	}
	/** Cel mai mic pret din cele 30 de zile dinaintea pretului de acum; null daca nu exista istoric. */
	function mro_pret_minim( WC_Product $p ): ?float {
		global $wpdb; $r = $wpdb->get_results( $wpdb->prepare( "SELECT pret, de_la FROM {$wpdb->prefix}mro_preturi WHERE produs=%d ORDER BY id DESC LIMIT 200", $p->get_id() ) );
		if ( $r && abs( (float) $r[0]->pret - (float) $p->get_price() ) < 0.005 ) { $start = strtotime( $r[0]->de_la . ' UTC' ); array_shift( $r ); } else { $start = time(); }
		$m = null;
		foreach ( $r as $x ) { $m = null === $m ? (float) $x->pret : min( $m, (float) $x->pret ); if ( strtotime( $x->de_la . ' UTC' ) <= $start - 30 * DAY_IN_SECONDS ) { break; } }
		return $m;
	}
	/**
	 * Pretul de la care se anunta reducerea: minimul din 30 de zile, dar nu peste pretul intreg. Fara istoric (produs nou, magazin mutat) ramane pretul intreg.
	 * Daca pretul de acum nu e sub el, intoarce pretul de acum: nu mai e reducere, deci nu se taie nimic si nu apare niciun procent.
	 */
	function mro_pret_anterior( WC_Product $p, float $intreg ): float {
		static $c = array(); $acum = $p->get_price(); if ( '' === $acum || (float) $acum >= $intreg ) { return $intreg; }
		$k = $p->get_id() . '|' . $acum; if ( ! array_key_exists( $k, $c ) ) { $c[ $k ] = mro_pret_minim( $p ); }
		return max( (float) $acum, null === $c[ $k ] ? $intreg : min( $intreg, $c[ $k ] ) );
	}
}
return array(
	'titlu' => 'Cel mai mic preț din 30 de zile', 'grup' => 'legal', 'descriere' => 'Ține istoricul prețurilor. Prețul tăiat și procentul pornesc de la cel mai mic preț din cele 30 de zile dinaintea reducerii, cum cere legea. Dacă prețul nou nu e mai mic decât acela, produsul nu apare ca redus.',
	'activare' => function () { mro_tabel( 'preturi', "id bigint unsigned NOT NULL AUTO_INCREMENT,\nprodus bigint unsigned NOT NULL,\npret decimal(12,2) NOT NULL,\nde_la datetime NOT NULL,\nPRIMARY KEY  (id),\nKEY produs (produs,id)" ); },
	'porneste' => function () {
		mro_cron( 'mro_preturi', 'daily' );
		add_action( 'mro_preturi', function () {
			$pag = 1;
			do { $l = wc_get_products( array( 'type' => array( 'simple', 'variation', 'external' ), 'status' => 'publish', 'limit' => 200, 'page' => $pag++, 'orderby' => 'ID', 'order' => 'ASC' ) ); array_map( 'mro_pret_noteaza', $l ); } while ( $l );
		} );
		add_action( 'woocommerce_after_product_object_save', fn( $p ) => 'publish' === $p->get_status() ? mro_pret_noteaza( wc_get_product( $p->get_id() ) ?: $p ) : null );
		add_action( 'before_delete_post', function ( $id ) { global $wpdb; if ( in_array( get_post_type( $id ), array( 'product', 'product_variation' ), true ) ) { $wpdb->delete( $wpdb->prefix . 'mro_preturi', array( 'produs' => $id ) ); } } );
		$pauza = false; $ant = function ( $v, $p ) use ( &$pauza ) { return ! $pauza && mro_vitrina() && '' !== (string) $v ? (string) mro_pret_anterior( $p, (float) $v ) : $v; };
		foreach ( array( 'woocommerce_product_get_regular_price', 'woocommerce_product_variation_get_regular_price', 'woocommerce_variation_prices_regular_price' ) as $h ) { add_filter( $h, $ant, 30, 2 ); }
		add_filter( 'woocommerce_get_variation_prices_hash', function ( $h ) { if ( mro_vitrina() ) { $h[] = 'mro30-' . (int) get_option( 'mro_preturi_nr' ); } return $h; } );
		// Listele cu produse reduse (prima pagina, filtre) arata doar ce apare ca redus si pe pagina produsului.
		add_filter( 'pre_transient_wc_products_onsale', function ( $v ) {
			if ( false !== $v || ! mro_vitrina() ) { return $v; }
			$n = (int) get_option( 'mro_preturi_nr' ); $l = get_transient( 'mro_reduse' ); if ( is_array( $l ) && $n === $l['nr'] ) { return $l['id']; }
			$l = array(); foreach ( WC_Data_Store::load( 'product' )->get_on_sale_products() as $x ) { $p = wc_get_product( $x->id ); if ( $p && $p->is_on_sale() ) { $l[] = (int) $x->id; $l[] = (int) $x->parent_id; } }
			$l = array_values( array_unique( array_filter( $l ) ) ); set_transient( 'mro_reduse', array( 'nr' => $n, 'id' => $l ), DAY_IN_SECONDS ); return $l;
		} );
		add_action( 'delete_transient_wc_products_onsale', fn() => delete_transient( 'mro_reduse' ) );
		// Cupoanele „fara produse reduse” se iau dupa pretul redus scris de magazin, chiar daca produsul nu mai apare ca redus.
		$scazut = function ( $p ) use ( &$pauza ): bool { $pauza = true; $r = $p && $p->is_on_sale(); $pauza = false; return $r; };
		add_filter( 'woocommerce_coupon_is_valid_for_product', fn( $v, $p, $c ) => $v && ! ( $c->get_exclude_sale_items() && $scazut( $p ) ), 20, 3 );
		add_filter( 'woocommerce_coupon_is_valid_for_sale_items', fn( $v, $c, $d ) => $v && ! array_filter( $d->get_items_to_validate(), fn( $i ) => $scazut( $i->product ) ), 20, 3 );
		// In panou, sub preturi: de unde porneste reducerea si de ce, uneori, nu apare.
		$nota = function ( $p ) {
			$m = $p instanceof WC_Product && $p->get_id() && ! $p->is_type( 'variable' ) && $p->is_on_sale( 'edit' ) ? mro_ca_vitrina( fn() => mro_pret_minim( $p ) ) : null; if ( null === $m ) { return; }
			echo '<p class="form-field form-row form-row-full"><span class="description" style="margin:0">' . ( (float) $p->get_price( 'edit' ) < $m - 0.004 ? 'Reducerea se anunță față de ' . wc_price( min( $m, (float) $p->get_regular_price( 'edit' ) ) ) . ', cel mai mic preț din cele 30 de zile dinaintea ei.' : 'Nu apare ca reducere: în cele 30 de zile dinaintea ei, produsul a costat ' . wc_price( $m ) . '.' ) . '</span></p>'; // phpcs:ignore
		};
		add_action( 'woocommerce_product_options_pricing', function () use ( $nota ) { global $product_object; $nota( $product_object ); } );
		add_action( 'woocommerce_variation_options_pricing', fn( $i, $d, $v ) => $nota( wc_get_product( $v->ID ) ), 10, 3 );
		$text = function ( $p ): string {
			if ( ! $p || $p->is_type( 'variable' ) || ! $p->is_on_sale() ) { return ''; }
			$m = mro_pret_minim( $p ) ?? (float) $p->get_regular_price();
			return $m > 0 ? '<p class="mro-pret-30">Cel mai mic preț din ultimele 30 de zile: ' . wc_price( wc_get_price_to_display( $p, array( 'price' => $m ) ) ) . '</p>' : '';
		};
		add_action( 'mro_zona_produs-pret', fn( $p ) => print $text( $p ), 2 ); // phpcs:ignore
		add_filter( 'woocommerce_available_variation', function ( $d, $p, $v ) use ( $text ) { $d['price_html'] .= $text( $v ); return $d; }, 20, 3 );
	},
);
