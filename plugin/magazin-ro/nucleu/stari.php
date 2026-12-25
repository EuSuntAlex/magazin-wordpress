<?php
/**
 * Starile in plus ale comenzii: Expediata, Refuzata, Returnata. „Livrata” ramane starea Finalizata din WooCommerce, ca rapoartele, recenziile
 * si termenul de retragere sa mearga mai departe. Stau in nucleu, nu in modul: o comanda ajunsa in ele trebuie sa se vada in lista si sa se
 * numere corect si dupa ce functia „Starea comenzii” e oprita sau stearsa.
 *
 * Expediata = platita sau de platit la livrare, se numara ca vanzare. Refuzata = coletul se intoarce, nu mai e vanzare, dar marfa nu e inca la noi.
 * Returnata = coletul a ajuns inapoi, marfa intra in stoc.
 */
defined( 'ABSPATH' ) || exit;

function mro_stari(): array { return array( 'expediata' => 'Expediată', 'refuzata' => 'Refuzată', 'returnata' => 'Returnată' ); }

add_filter( 'woocommerce_register_shop_order_post_statuses', function ( $s ) {
	foreach ( mro_stari() as $k => $n ) {
		$s[ "wc-$k" ] = array( 'label' => $n, 'public' => false, 'exclude_from_search' => false, 'show_in_admin_all_list' => true, 'show_in_admin_status_list' => true, 'label_count' => _n_noop( $n . ' <span class="count">(%s)</span>', mb_substr( $n, 0, -1 ) . 'e <span class="count">(%s)</span>' ) ); // phpcs:ignore
	}
	return $s;
} );
// In liste apar cat timp functia e pornita sau daca au fost folosite vreodata: o stare fara nume ar ascunde comanda.
add_filter( 'wc_order_statuses', function ( $s ) {
	if ( ! mro_activ( 'stari-comanda' ) && ! get_option( 'mro_stari_folosite' ) ) { return $s; }
	$r = array(); $n = mro_stari();
	foreach ( $s as $k => $v ) {
		if ( 'wc-completed' === $k ) { $r += array( 'wc-expediata' => $n['expediata'], $k => $v, 'wc-refuzata' => $n['refuzata'], 'wc-returnata' => $n['returnata'] ); } else { $r[ $k ] = $v; }
	}
	return $r;
} );

// Expediata e o comanda in regula: se numara la incasari, in rapoarte si la cumparatori verificati, iar fisierele cumparate raman la indemana.
add_filter( 'woocommerce_order_is_paid_statuses', fn( $s ) => array_merge( (array) $s, array( 'expediata' ) ) );
add_filter( 'woocommerce_reports_order_statuses', fn( $s ) => is_array( $s ) && in_array( 'processing', $s, true ) ? array_merge( $s, array( 'expediata' ) ) : $s );
add_filter( 'woocommerce_purchase_note_order_statuses', fn( $s ) => array_merge( (array) $s, array( 'expediata' ) ) );
add_filter( 'woocommerce_order_is_download_permitted', fn( $da, $o ) => $da || ( $o->has_status( 'expediata' ) && 'yes' === get_option( 'woocommerce_downloads_grant_access_after_payment' ) ), 10, 2 );
// Refuzata si Returnata nu sunt vanzari: nici in Analize, nici la cupoane.
add_filter( 'woocommerce_analytics_excluded_order_statuses', fn( $s ) => array_merge( (array) $s, array( 'refuzata', 'returnata' ) ) );
add_filter( 'woocommerce_update_coupon_usage_invalid_statuses', fn( $s ) => array_merge( (array) $s, array( 'refuzata', 'returnata' ) ) );

add_action( 'woocommerce_order_status_changed', function ( $id, $din, $in, $o ) {
	if ( ! isset( mro_stari()[ $in ] ) ) { return; }
	if ( ! get_option( 'mro_stari_folosite' ) ) { update_option( 'mro_stari_folosite', 1 ); }
	if ( 'expediata' === $in ) {
		// WooCommerce le face singur la „In procesare” si „Finalizata”. O comanda cu transfer poate ajunge aici direct din „In asteptare”.
		wc_maybe_reduce_stock_levels( $id ); wc_release_stock_for_order( $o ); wc_update_total_sales_counts( $id ); wc_update_coupon_usage_counts( $id );
		if ( 'yes' === get_option( 'woocommerce_downloads_grant_access_after_payment' ) ) { wc_downloadable_product_permissions( $id ); }
		if ( ! $o->get_meta( '_mro_plecata' ) ) { $o->update_meta_data( '_mro_plecata', time() ); }
		if ( ! $o->get_date_paid() && 'cod' !== $o->get_payment_method() ) { $o->set_date_paid( time() ); }
		$o->save(); return;
	}
	// Produsele nu mai sunt socotite vandute, iar cuponul se poate folosi din nou.
	$d = $o->get_data_store();
	if ( $d->get_recorded_sales( $o ) ) {
		$p = WC_Data_Store::load( 'product' ); foreach ( $o->get_items() as $i ) { if ( $i->get_product_id() ) { $p->update_product_sales( $i->get_product_id(), absint( $i->get_quantity() ), 'decrease' ); } }
		$d->set_recorded_sales( $o, false );
	}
	wc_update_coupon_usage_counts( $id );
	// Marfa intra in stoc o singura data: WooCommerce tine minte daca a fost scazuta.
	if ( 'returnata' === $in && mro_set( 'stari-comanda', 'stoc', 1 ) ) { wc_maybe_increase_stock_levels( $id ); }
}, 10, 4 );

add_action( 'admin_head', function () {
	if ( in_array( get_current_screen()->id ?? '', array( 'woocommerce_page_wc-orders', 'edit-shop_order', 'shop_order' ), true ) ) { echo '<style>.order-status.status-expediata{background:#dcd7f3;color:#2f1c6a}.order-status.status-refuzata{background:#f5d0c8;color:#6d1a08}.order-status.status-returnata{background:#e5e5e5;color:#454545}</style>'; }
} );

/** Un semn pe comanda: cheia meta exista sau, cu $val, are chiar valoarea aceea. */
function mro_semn_comanda( string $meta, string $val = '' ): array { return '' === $val ? array( 'key' => $meta, 'compare' => 'EXISTS' ) : array( 'key' => $meta, 'value' => $val ); }
/** Cate comenzi poarta un semn. Pentru „De făcut azi”. */
function mro_numara_comenzi( string $meta, string $val = '' ): int {
	return (int) wc_get_orders( array( 'type' => 'shop_order', 'limit' => 1, 'paginate' => true, 'return' => 'ids', 'meta_query' => array( mro_semn_comanda( $meta, $val ) ) ) )->total; // phpcs:ignore
}
/** Liste scurte de comenzi, deschise din „De făcut azi”: admin.php?page=wc-orders&mro_lista=<nume>. Functiile le adauga cu filtrul mro_liste_comenzi: nume => [titlu, cheia meta, valoarea ei (optional)]. */
function mro_comenzi_filtrate(): ?array { $n = mro_cere( 'mro_lista' ); return $n ? ( apply_filters( 'mro_liste_comenzi', array() )[ $n ] ?? null ) : null; }
add_filter( 'woocommerce_order_list_table_prepare_items_query_args', function ( $q ) {
	$l = mro_comenzi_filtrate(); if ( $l ) { $q['meta_query'] = array_merge( $q['meta_query'] ?? array(), array( mro_semn_comanda( $l[1], $l[2] ?? '' ) ) ); } return $q; // phpcs:ignore
} );
add_action( 'admin_notices', function () {
	$l = 'woocommerce_page_wc-orders' === ( get_current_screen()->id ?? '' ) ? mro_comenzi_filtrate() : null;
	if ( $l ) { echo '<div class="notice notice-info"><p>Vezi doar comenzile: <strong>' . esc_html( $l[0] ) . '</strong>. <a href="' . esc_url( admin_url( 'admin.php?page=wc-orders' ) ) . '">Arată toate comenzile</a></p></div>'; }
} );
