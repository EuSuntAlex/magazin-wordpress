<?php
/** De unde afla jurnalul ce s-a schimbat: produse si stoc, cupoane, comenzi, setari, conturi, pluginuri. */
defined( 'ABSPATH' ) || exit;
if ( function_exists( 'mro_jurnal_porneste' ) ) { return; }

/** Comanda din care se misca stocul: cea la care lucreaza WooCommerce acum sau cea deschisa in pagina. */
function mro_jurnal_comanda( ?int $id = null ): int {
	static $acum = 0; if ( null !== $id ) { $acum = $id; } if ( $acum ) { return $acum; }
	return 'wc-orders' === mro_cere( 'page' ) ? absint( mro_cere( 'id' ) ) : absint( mro_cere( 'order_id' ) );
}
/** O valoare, pe intelesul omului. $c = campul din setarile functiei sau din formularul WooCommerce. */
function mro_jurnal_valoare( array $c, $v ): string {
	$t = $c['tip'] ?? ( $c['type'] ?? 'text' ); $o = $c['optiuni'] ?? ( $c['options'] ?? array() );
	if ( in_array( $t, array( 'da_nu', 'checkbox' ), true ) ) { return in_array( $v, array( 1, '1', true, 'yes' ), true ) ? 'da' : 'nu'; }
	if ( 'pagina' === $t || 'single_select_page' === $t || 'single_select_page_with_search' === $t ) { return $v ? get_the_title( (int) $v ) : ''; }
	if ( str_contains( $t, 'countr' ) ) { $tari = WC()->countries; return implode( ', ', array_map( function ( $x ) use ( $tari ) { list( $c, $j ) = explode( ':', "$x:" ); return ( $tari->countries[ $c ] ?? $x ) . ( $j ? ', ' . ( ( (array) $tari->get_states( $c ) )[ $j ] ?? $j ) : '' ); }, (array) $v ) ); }
	if ( is_array( $v ) ) { return implode( ', ', array_map( fn( $x ) => is_scalar( $x ) ? (string) ( is_scalar( $o[ $x ] ?? null ) ? $o[ $x ] : $x ) : '…', $v ) ); }
	return (string) ( is_scalar( $o[ (string) $v ] ?? null ) ? $o[ (string) $v ] : $v );
}
/** Doua valori spun acelasi lucru? 19.99 si „19,99”, gol si null. */
function mro_jurnal_la_fel( $a, $b ): bool { $n = fn( $x ) => is_scalar( $x ) ? str_replace( "\r\n", "\n", trim( (string) $x ) ) : wp_json_encode( $x ); $a = $n( $a ); $b = $n( $b ); return $a === $b || ( is_numeric( $a ) && is_numeric( $b ) && (float) $a === (float) $b ) || ( in_array( $a, array( '', 'null', '[]' ), true ) && in_array( $b, array( '', 'null', '[]' ), true ) ); }
/** Un camp de setare schimbat. Un secret apare doar ca „schimbata”. */
function mro_jurnal_setare( string $unde, array $c, $v, $n ): void {
	if ( mro_jurnal_la_fel( $v, $n ) ) { return; } $e = trim( wp_strip_all_tags( (string) ( $c['eticheta'] ?? ( $c['title'] ?? '' ) ) ) ); $ce = $unde . ( '' === $e ? '' : ": $e" );
	if ( in_array( $c['tip'] ?? ( $c['type'] ?? '' ), array( 'parola', 'password' ), true ) || preg_match( '/pass|secret|parol|token|(^|_)key($|_)|api_?key/i', (string) ( $c['id'] ?? '' ) ) ) { mro_jurnal( 'setare', 0, $ce, '' === (string) ( is_scalar( $v ) ? $v : 'x' ) ? 'necompletată' : 'cea veche', 'schimbată' ); return; }
	mro_jurnal( 'setare', 0, $ce, mro_jurnal_valoare( $c, $v ), mro_jurnal_valoare( $c, $n ) );
}
/** Metoda de plata, livrarea, emailul sau integrarea care isi tine setarile in optiunea asta: [numele, campurile]. */
function mro_jurnal_sectiune( string $optiune ): array {
	if ( preg_match( '/^woocommerce_.+_(\d+)_settings$/', $optiune, $x ) && ( $m = WC_Shipping_Zones::get_shipping_method( (int) $x[1] ) ) ) { $z = WC_Shipping_Zones::get_zone_by( 'instance_id', (int) $x[1] ); return array( 'Livrare' . ( $z ? ', ' . $z->get_zone_name() : '' ) . ': ' . ( $m->get_title() ?: $m->get_method_title() ), $m->get_instance_form_fields() ); }
	$l = array( 'Plată' => WC()->payment_gateways()->payment_gateways(), 'Livrare' => WC()->shipping()->get_shipping_methods(), 'Email' => WC()->mailer()->get_emails(), 'Integrare' => WC()->integrations ? WC()->integrations->get_integrations() : array() );
	foreach ( $l as $fel => $x ) { foreach ( $x as $s ) { if ( $s instanceof WC_Settings_API && $s->get_option_key() === $optiune ) { return array( "$fel: " . wp_strip_all_tags( 'Email' === $fel ? $s->get_title() : ( $s->method_title ?? '' ) ), $s->get_form_fields() ); } } }
	return array( '', array() );
}

function mro_jurnal_porneste(): void {
	$lei = fn( $x ) => '' === (string) $x ? '' : mro_lei( (float) $x ); $data = fn( $d ) => $d instanceof WC_DateTime ? wc_format_datetime( $d, 'j M Y' ) : '';

	// Produse: preturile, cu perioada reducerii, si stocul scris de mana. Cand il misca o comanda, WooCommerce il scrie direct in baza de date: are filtrul lui, mai jos.
	$buc = fn( $x ) => '' === (string) $x ? '' : (string) wc_stock_amount( $x );
	add_action( 'woocommerce_before_product_object_save', function ( $p ) use ( $lei, $data, $buc ) {
		if ( ! $p->get_id() || ! mro_jurnal_om() ) { return; } $n = $p->get_changes(); $v = $n ? $p->get_data() : array(); $id = $p->get_id();
		foreach ( array( 'regular_price' => 'Preț', 'sale_price' => 'Preț redus' ) as $k => $t ) { if ( array_key_exists( $k, $n ) && ! mro_jurnal_la_fel( $v[ $k ], $n[ $k ] ) ) { mro_jurnal( 'pret', $id, $t, $lei( $v[ $k ] ), $lei( $n[ $k ] ) ); } }
		foreach ( array( 'date_on_sale_from' => 'Reducere de la', 'date_on_sale_to' => 'Reducere până la' ) as $k => $t ) { if ( array_key_exists( $k, $n ) && $data( $v[ $k ] ) !== $data( $n[ $k ] ) ) { mro_jurnal( 'pret', $id, $t, $data( $v[ $k ] ), $data( $n[ $k ] ) ); } }
		if ( array_key_exists( 'stock_quantity', $n ) && ! mro_jurnal_la_fel( $v['stock_quantity'], $n['stock_quantity'] ) ) { mro_jurnal( 'stoc', $id, 'Stoc', $buc( $v['stock_quantity'] ), $buc( $n['stock_quantity'] ) ); }
		if ( isset( $n['stock_status'] ) && ! $p->get_manage_stock() ) { $s = wc_get_product_stock_status_options(); mro_jurnal( 'stoc', $id, 'Disponibilitate', $s[ $v['stock_status'] ] ?? '', $s[ $n['stock_status'] ] ?? '' ); }
	} );
	add_filter( 'woocommerce_update_product_stock_query', function ( $sql, $id, $nou ) use ( $buc ) {
		if ( mro_jurnal_om() ) { $v = get_post_meta( $id, '_stock', true ); $c = mro_jurnal_comanda(); $o = $c ? wc_get_order( $c ) : null; mro_jurnal_la_fel( $v, $nou ) || mro_jurnal( 'stoc', (int) $id, 'Stoc' . ( $o instanceof WC_Order ? ', prin comanda ' . $o->get_order_number() : '' ), $buc( $v ), $buc( $nou ) ); }
		return $sql;
	}, 99, 3 );
	foreach ( array( 'woocommerce_can_reduce_order_stock', 'woocommerce_can_restore_order_stock' ) as $h ) { add_filter( $h, function ( $da, $o ) { mro_jurnal_comanda( $o->get_id() ); return $da; }, 99, 2 ); }
	foreach ( array( 'woocommerce_reduce_order_stock', 'woocommerce_restore_order_stock' ) as $h ) { add_action( $h, fn() => mro_jurnal_comanda( 0 ), 99 ); }
	add_action( 'transition_post_status', function ( $n, $v, $p ) {
		$fel = array( 'product' => 'produs', 'shop_coupon' => 'cupon' )[ $p->post_type ] ?? ''; if ( ! $fel || $n === $v || in_array( $n, array( 'auto-draft', 'new', 'inherit' ), true ) || ! mro_jurnal_om() ) { return; }
		if ( in_array( $v, array( 'new', 'auto-draft' ), true ) ) { mro_jurnal( $fel, $p->ID, 'cupon' === $fel ? 'Cupon nou' : 'Produs nou' ); return; } if ( 'trash' === $n ) { mro_jurnal( $fel, $p->ID, 'Mutat la gunoi' ); return; }
		$e = fn( $s ) => 'trash' === $s ? 'la gunoi' : mb_strtolower( get_post_status_object( $s )->label ?? $s ); mro_jurnal( $fel, $p->ID, 'Vizibilitate', $e( $v ), $e( $n ) );
	}, 10, 3 );
	add_action( 'before_delete_post', function ( $id, $p ) { if ( in_array( $p->post_type, array( 'product', 'product_variation', 'shop_coupon' ), true ) && 'auto-draft' !== $p->post_status ) { mro_jurnal( 'shop_coupon' === $p->post_type ? 'cupon' : 'produs', 0, 'Șters definitiv', $p->post_title ); } }, 10, 2 );
	add_action( 'woocommerce_before_coupon_object_save', function ( $c ) use ( $lei, $data ) {
		if ( ! $c->get_id() || ! mro_jurnal_om() ) { return; } $n = $c->get_changes(); $v = $n ? $c->get_data() : array(); $fel = fn( $x ) => wc_get_coupon_types()[ $x ] ?? $x; $val = fn( $x, $t ) => '' === (string) $x ? '' : ( 'percent' === $t ? wc_format_localized_decimal( $x ) . '%' : $lei( $x ) );
		if ( isset( $n['amount'] ) && ! mro_jurnal_la_fel( $v['amount'], $n['amount'] ) ) { mro_jurnal( 'cupon', $c->get_id(), 'Valoare', $val( $v['amount'], $v['discount_type'] ), $val( $n['amount'], $n['discount_type'] ?? $v['discount_type'] ) ); }
		if ( isset( $n['discount_type'] ) ) { mro_jurnal( 'cupon', $c->get_id(), 'Tip', $fel( $v['discount_type'] ), $fel( $n['discount_type'] ) ); }
		if ( array_key_exists( 'date_expires', $n ) && $data( $v['date_expires'] ) !== $data( $n['date_expires'] ) ) { mro_jurnal( 'cupon', $c->get_id(), 'Expiră', $data( $v['date_expires'] ), $data( $n['date_expires'] ) ); }
		if ( array_key_exists( 'usage_limit', $n ) && ! mro_jurnal_la_fel( $v['usage_limit'] ?: '', $n['usage_limit'] ?: '' ) ) { mro_jurnal( 'cupon', $c->get_id(), 'De câte ori se poate folosi', $v['usage_limit'] ? (string) $v['usage_limit'] : 'oricât', $n['usage_limit'] ? (string) $n['usage_limit'] : 'oricât' ); }
		if ( isset( $n['free_shipping'] ) ) { mro_jurnal( 'cupon', $c->get_id(), 'Transport gratuit', $v['free_shipping'] ? 'da' : 'nu', $n['free_shipping'] ? 'da' : 'nu' ); }
	} );

	// Comenzi.
	add_action( 'woocommerce_new_order', fn( $id ) => mro_jurnal( 'comanda', (int) $id, 'Comandă nouă, scrisă din panou' ) );
	add_action( 'woocommerce_order_note_added', function ( $id, $o ) { $c = get_comment( $id ); if ( $c && mro_jurnal_om() && 0 !== strcasecmp( (string) $c->comment_author, 'WooCommerce' ) && $o instanceof WC_Order ) { mro_jurnal( 'comanda', $o->get_id(), get_comment_meta( $id, 'is_customer_note', true ) ? 'Mesaj către client' : 'Notă', '', '', (int) $id ); } }, 10, 2 );
	add_action( 'woocommerce_order_note_deleted', fn( $id, $n ) => mro_jurnal( 'comanda', (int) ( $n->order_id ?? 0 ), 'Notă ștearsă' ), 10, 2 );
	add_action( 'woocommerce_order_status_changed', function ( $id, $din, $in ) {
		$din = wc_get_order_status_name( $din ); $in = wc_get_order_status_name( $in ); mro_jurnal( 'comanda', (int) $id, 'Stare', $din, $in );
		// WooCommerce scrie si o nota despre asta, cu numele omului: starea apare o singura data.
		$l = &mro_jurnal_randuri(); foreach ( $l as $k => $r ) { $t = 'comanda' === $r['fel'] && (int) $id === $r['obiect'] && $r['nota'] ? (string) ( get_comment( $r['nota'] )->comment_content ?? '' ) : ''; if ( '' !== $t && str_contains( $t, $din ) && str_contains( $t, $in ) ) { unset( $l[ $k ] ); } }
	}, 5, 3 );
	add_action( 'woocommerce_before_order_object_save', function ( $o ) use ( $data ) {
		if ( ! $o instanceof WC_Order || ! $o->get_id() || $o->has_status( array( 'auto-draft', 'checkout-draft' ) ) || ! mro_jurnal_om() ) { return; }
		$n = $o->get_changes(); $v = $n ? $o->get_base_data() : array(); $id = $o->get_id(); if ( in_array( $v['status'] ?? '', array( 'auto-draft', 'new' ), true ) ) { return; }
		$nume = array( 'first_name' => 'prenume', 'last_name' => 'nume', 'company' => 'firmă', 'address_1' => 'adresă', 'address_2' => 'adresă, rândul 2', 'city' => 'localitate', 'state' => 'județ', 'postcode' => 'cod poștal', 'country' => 'țară', 'email' => 'email', 'phone' => 'telefon' );
		foreach ( array( 'billing' => 'Datele de facturare', 'shipping' => 'Adresa de livrare' ) as $k => $t ) { $c = array_filter( array_intersect_key( $nume, (array) ( $n[ $k ] ?? array() ) ), fn( $x ) => ! mro_jurnal_la_fel( $v[ $k ][ $x ] ?? '', $n[ $k ][ $x ] ), ARRAY_FILTER_USE_KEY ); if ( $c ) { mro_jurnal( 'comanda', $id, "$t: " . implode( ', ', $c ) ); } }
		if ( isset( $n['total'] ) && ! mro_jurnal_la_fel( $v['total'], $n['total'] ) ) { mro_jurnal( 'comanda', $id, 'Total', mro_lei( (float) $v['total'] ), mro_lei( (float) $n['total'] ) ); }
		if ( isset( $n['payment_method'] ) ) { mro_jurnal( 'comanda', $id, 'Metoda de plată', (string) $v['payment_method_title'], (string) $o->get_payment_method_title() ); }
		if ( isset( $n['date_created'] ) && $data( $v['date_created'] ) !== $data( $n['date_created'] ) ) { mro_jurnal( 'comanda', $id, 'Data comenzii', $data( $v['date_created'] ), $data( $n['date_created'] ) ); }
		if ( isset( $n['customer_id'] ) ) { mro_jurnal( 'comanda', $id, 'Contul clientului' ); } if ( isset( $n['customer_note'] ) ) { mro_jurnal( 'comanda', $id, 'Mesajul clientului' ); }
	} );
	add_action( 'woocommerce_order_refunded', function ( $id, $r ) { $f = wc_get_order( $r ); mro_jurnal( 'comanda', (int) $id, mro_rambursare_schimb( $f ) ? 'Produs schimbat cu altul' : 'Bani dați înapoi', '', $f ? mro_lei( (float) $f->get_amount() ) : '' ); }, 5, 2 );
	add_action( 'woocommerce_refund_deleted', fn( $r, $id ) => mro_jurnal( 'comanda', (int) $id, 'Rambursare ștearsă' ), 5, 2 );
	add_action( 'woocommerce_trash_order', fn( $id ) => mro_jurnal( 'comanda', (int) $id, 'Mutată la gunoi' ) ); add_action( 'woocommerce_untrash_order', fn( $id ) => mro_jurnal( 'comanda', (int) $id, 'Scoasă din gunoi' ) );
	add_action( 'woocommerce_before_delete_order', function ( $id, $o ) { if ( $o instanceof WC_Order && ! $o->has_status( array( 'auto-draft', 'checkout-draft' ) ) ) { mro_jurnal( 'comanda', 0, 'Ștearsă definitiv', 'Comanda ' . $o->get_order_number() ); } }, 10, 2 );
	// Pluginul Sameday isi scrie AWB-urile direct in tabelul lui si nu anunta pe nimeni: ne uitam acolo inainte si dupa.
	add_action( 'admin_init', function () {
		if ( ! in_array( mro_cere( 'action' ), array( 'add-awb', 'remove-awb', 'bulk-generate-awb-next', 'bulk-remove-awb-next' ), true ) || ! mro_jurnal_om() ) { return; } global $wpdb; $t = $wpdb->prefix . 'sameday_awb'; if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $t ) ) ) !== $t ) { return; }
		$ia = fn() => array_column( $wpdb->get_results( "SELECT id, order_id, awb_number FROM $t ORDER BY id DESC LIMIT 1000", ARRAY_A ), null, 'id' ); $era = $ia(); // phpcs:ignore
		add_action( 'shutdown', function () use ( $ia, $era ) { $e = $ia(); foreach ( array_diff_key( $e, $era ) as $x ) { mro_jurnal( 'comanda', (int) $x['order_id'], 'AWB Sameday făcut', '', $x['awb_number'] ); } foreach ( count( $e ) < 1000 ? array_diff_key( $era, $e ) : array() as $x ) { mro_jurnal( 'comanda', (int) $x['order_id'], 'AWB Sameday șters', $x['awb_number'] ); } }, 1 );
	} );

	// Setarile functiilor noastre. O valoare nescrisa inca inseamna cea implicita, deci prima salvare nu umple jurnalul.
	add_action( 'updated_option', function ( $o, $v, $n ) {
		if ( ! in_array( $o, array( 'mro_setari', 'mro_module' ), true ) || ! mro_jurnal_om() ) { return; }
		foreach ( mro_module() as $slug => $d ) {
			if ( 'mro_module' === $o ) { $a = (int) ( $v[ $slug ] ?? $d['implicit'] ); $b = (int) ( $n[ $slug ] ?? $d['implicit'] ); if ( $a !== $b ) { mro_jurnal( 'setare', 0, "Funcția {$d['titlu']}", $a ? 'pornită' : 'oprită', $b ? 'pornită' : 'oprită' ); } continue; }
			foreach ( $d['setari'] as $k => $c ) { $ia = fn( $l ) => isset( $l[ $slug ][ $k ] ) && '' !== $l[ $slug ][ $k ] ? $l[ $slug ][ $k ] : ( $c['implicit'] ?? '' ); mro_jurnal_setare( $d['titlu'], $c, $ia( $v ), $ia( $n ) ); }
		}
	}, 10, 3 );
	// WooCommerce > Setari: filtrul primeste fiecare camp al paginii salvate, cu titlul lui.
	add_filter( 'woocommerce_admin_settings_sanitize_option', function ( $n, $c ) {
		$id = (string) ( $c['id'] ?? '' ); if ( '' === $id || ! mro_jurnal_om() ) { return $n; } $sub = preg_match( '/^([^\[]+)\[([^\]]+)\]/', $id, $x ) ? $x[2] : null; $v = get_option( $x[1] ?? $id, null === $sub ? ( $c['default'] ?? '' ) : array() ); if ( null !== $sub ) { $v = $v[ $sub ] ?? ''; }
		mro_jurnal_setare( 'WooCommerce', array( 'title' => implode( ', ', array_filter( array( $c['title'] ?? '', 'checkbox' === ( $c['type'] ?? '' ) ? ( $c['desc'] ?? '' ) : '' ) ) ) ?: $id ) + $c, $v, $n ); return $n;
	}, 99, 2 );
	// Metodele de plata si de livrare, emailurile si integrarile isi tin toate campurile intr-o singura optiune. Ce nu e camp de completat (un jeton reinnoit singur) nu intra.
	$sectiune = function ( string $o, $v, $n ) { if ( ! preg_match( '/^woocommerce_.+_settings$/', $o ) || ! is_array( $n ) || ! mro_jurnal_om() ) { return; } list( $t, $c ) = mro_jurnal_sectiune( $o ); foreach ( $n as $k => $x ) { if ( $t && isset( $c[ $k ] ) ) { mro_jurnal_setare( $t, array( 'id' => $k ) + $c[ $k ], is_array( $v ) ? ( $v[ $k ] ?? ( $c[ $k ]['default'] ?? '' ) ) : ( $c[ $k ]['default'] ?? '' ), $x ); } } };
	add_action( 'updated_option', fn( $o, $v, $n ) => $sectiune( (string) $o, $v, $n ), 10, 3 ); add_action( 'added_option', fn( $o, $n ) => $sectiune( (string) $o, array(), $n ), 10, 2 );
	// Meniul Setari al WordPress.
	add_action( 'updated_option', function ( $o, $v, $n ) {
		if ( ! ( isset( $_POST['option_page'] ) || isset( $_POST['permalink_structure'] ) ) || ! mro_jurnal_om() || preg_match( '/^(_|cron$|rewrite_rules$|mro_|woocommerce_|recently_|can_compress|adminhash)|transient/', (string) $o ) ) { return; } // phpcs:ignore
		$t = array( 'blogname' => 'Numele magazinului', 'blogdescription' => 'Sloganul', 'new_admin_email' => 'Emailul administratorului', 'admin_email' => 'Emailul administratorului', 'blog_public' => 'Motoarele de căutare pot intra', 'users_can_register' => 'Oricine își poate face cont', 'default_role' => 'Rolul unui cont nou', 'timezone_string' => 'Fusul orar', 'WPLANG' => 'Limba', 'permalink_structure' => 'Forma adreselor', 'show_on_front' => 'Ce arată prima pagină', 'page_on_front' => 'Prima pagină', 'page_for_posts' => 'Pagina cu articole' );
		mro_jurnal_setare( 'WordPress', array( 'title' => $t[ $o ] ?? $o, 'id' => $o, 'type' => in_array( $o, array( 'blog_public', 'users_can_register' ), true ) ? 'checkbox' : ( str_starts_with( (string) $o, 'page_' ) ? 'pagina' : 'text' ) ), $v, $n );
	}, 10, 3 );
	// Zone de livrare si cote de TVA.
	$zona = fn( $id ) => ( $z = WC_Shipping_Zones::get_zone( (int) $id ) ) ? $z->get_zone_name() : ''; $metoda = fn( $m ) => WC()->shipping()->get_shipping_methods()[ $m ]->method_title ?? $m;
	add_action( 'woocommerce_before_shipping_zone_object_save', function ( $z ) { $n = $z->get_changes(); $v = $z->get_data(); if ( ! $z->get_id() ) { mro_jurnal( 'setare', 0, 'Zonă de livrare nouă', '', $z->get_zone_name() ); return; } if ( isset( $n['zone_name'] ) ) { mro_jurnal( 'setare', 0, 'Numele zonei de livrare', $v['zone_name'], $n['zone_name'] ); } if ( isset( $n['zone_locations'] ) && ! mro_jurnal_la_fel( $v['zone_locations'], $n['zone_locations'] ) ) { mro_jurnal( 'setare', 0, 'Unde livrezi: ' . $z->get_zone_name() ); } } );
	add_action( 'woocommerce_delete_shipping_zone', fn() => mro_jurnal( 'setare', 0, 'Zonă de livrare ștearsă' ) ); add_action( 'woocommerce_shipping_zone_method_added', fn( $i, $m, $z ) => mro_jurnal( 'setare', 0, 'Livrare nouă: ' . $zona( $z ), '', $metoda( $m ) ), 10, 3 ); add_action( 'woocommerce_shipping_zone_method_deleted', fn( $i, $m, $z ) => mro_jurnal( 'setare', 0, 'Livrare ștearsă: ' . $zona( $z ), $metoda( $m ) ), 10, 3 );
	add_action( 'woocommerce_shipping_zone_method_status_toggled', fn( $i, $m, $z, $da ) => mro_jurnal( 'setare', 0, 'Livrare, ' . $zona( $z ) . ': ' . $metoda( $m ), $da ? 'oprită' : 'pornită', $da ? 'pornită' : 'oprită' ), 10, 4 );
	foreach ( array( 'added' => 'Cotă de TVA nouă', 'updated' => 'Cotă de TVA schimbată' ) as $h => $t ) { add_action( "woocommerce_tax_rate_$h", fn( $id, $r ) => mro_jurnal( 'setare', 0, $t, '', trim( ( $r['tax_rate_name'] ?? '' ) . ' ' . ( isset( $r['tax_rate'] ) ? (float) $r['tax_rate'] . '%' : '' ) ) ), 10, 2 ); } add_action( 'woocommerce_tax_rate_deleted', fn() => mro_jurnal( 'setare', 0, 'Cotă de TVA ștearsă' ) );

	// Conturile oamenilor si pluginurile.
	$rol = fn( array $r ) => implode( ', ', array_map( fn( $x ) => translate_user_role( wp_roles()->role_names[ $x ] ?? $x ), $r ) );
	add_action( 'user_register', fn( $id ) => mro_jurnal( 'cont', (int) $id, 'Cont nou', '', $rol( get_userdata( $id )->roles ?? array() ) ) );
	add_action( 'set_user_role', fn( $id, $n, $v ) => $v ? mro_jurnal( 'cont', (int) $id, 'Rol', $rol( $v ), $rol( array_filter( array( $n ) ) ) ) : null, 10, 3 );
	add_action( 'deleted_user', fn( $id, $la, $u = null ) => mro_jurnal( 'cont', 0, 'Cont șters', $u && array( 'customer' ) !== array_values( $u->roles ) ? $u->display_name . ' (' . $rol( $u->roles ) . ')' : 'Client' ), 10, 3 );
	$nume = fn( $f ) => function_exists( 'get_plugin_data' ) && is_file( WP_PLUGIN_DIR . "/$f" ) ? get_plugin_data( WP_PLUGIN_DIR . "/$f", false, false ) : array( 'Name' => $f, 'Version' => '' );
	add_action( 'activated_plugin', fn( $f ) => mro_jurnal( 'plugin', 0, 'Plugin pornit', '', $nume( $f )['Name'] ) ); add_action( 'deactivated_plugin', fn( $f ) => mro_jurnal( 'plugin', 0, 'Plugin oprit', $nume( $f )['Name'] ) );
	// O actualizare refuzata sau picata nu e o schimbare, deci o scriem abia cand fisierele noi sunt la locul lor. Versiunile se citesc din fisiere: ce tine minte WordPress e inca din cele vechi.
	$inainte = ''; $antet = function ( $x ) use ( $nume ) {
		if ( ! empty( $x['plugin'] ) ) { $d = $nume( $x['plugin'] ); return array( "Actualizare: {$d['Name']}", (string) $d['Version'] ); } $f = empty( $x['theme'] ) ? '' : get_theme_root( $x['theme'] ) . "/{$x['theme']}/style.css"; if ( ! is_file( $f ) ) { return null; }
		$d = get_file_data( $f, array( 'n' => 'Theme Name', 'v' => 'Version' ) ); return array( "Actualizare, tema {$d['n']}", $d['v'] );
	};
	add_filter( 'upgrader_pre_download', function ( $r, $p, $u, $x = array() ) use ( $antet, &$inainte ) { $inainte = $antet( (array) $x )[1] ?? ''; return $r; }, 5, 4 );
	add_filter( 'upgrader_install_package_result', function ( $r, $x = array() ) use ( $antet, &$inainte ) { $a = is_wp_error( $r ) ? null : $antet( (array) $x ); if ( $a ) { mro_jurnal( 'plugin', 0, $a[0], $inainte, $a[1] ); } return $r; }, 10, 2 );
	add_action( 'upgrader_process_complete', function ( $u, $x ) use ( $nume ) {
		$t = $x['type'] ?? ''; if ( 'core' === $t ) { mro_jurnal( 'plugin', 0, 'Actualizare: WordPress' ); } if ( 'install' !== ( $x['action'] ?? '' ) ) { return; }
		$f = 'plugin' === $t && method_exists( $u, 'plugin_info' ) ? $u->plugin_info() : ''; if ( $f ) { $d = $nume( $f ); mro_jurnal( 'plugin', 0, "Instalare: {$d['Name']}", '', (string) $d['Version'] ); }
		$d = 'theme' === $t && method_exists( $u, 'theme_info' ) ? $u->theme_info() : null; if ( $d ) { mro_jurnal( 'plugin', 0, 'Instalare, tema ' . $d->get( 'Name' ), '', (string) $d->get( 'Version' ) ); }
	}, 10, 2 );
}
