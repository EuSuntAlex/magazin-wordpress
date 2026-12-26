<?php
/** Puncte de fidelitate: se castiga la comenzile finalizate si se folosesc ca reducere (cupon virtual „puncte”). */
defined( 'ABSPATH' ) || exit;
if ( ! function_exists( 'mro_puncte' ) ) {
	function mro_puncte( int $u ): int { global $wpdb; return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(SUM(puncte),0) FROM {$wpdb->prefix}mro_puncte WHERE client=%d", $u ) ); }
	/** Un motiv + o comanda apar o singura data (cheie unica), deci punctele nu se dau de doua ori. */
	function mro_puncte_scrie( int $u, int $n, string $motiv, int $comanda = 0 ): bool { global $wpdb; return $n && (bool) $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->prefix}mro_puncte (client,puncte,motiv,comanda,creat) VALUES (%d,%d,%s,%d,%s)", $u, $n, $motiv, $comanda ?: -1 * wp_rand( 1, 2000000000 ), current_time( 'mysql', true ) ) ); }
	function mro_puncte_lei( int $n ): float { return round( $n * (float) mro_set( 'puncte', 'valoare' ) / 100, 2 ); }
}
return array(
	'titlu' => 'Puncte de fidelitate', 'grup' => 'vanzare', 'descriere' => 'Clienții cu cont strâng puncte la fiecare comandă finalizată și le folosesc la următoarea. La anulare sau retur, punctele se întorc; la un retur parțial se scad cele primite pentru suma dată înapoi.',
	'setari' => array( 'la_leu' => array( 'eticheta' => 'Puncte la 1 leu cheltuit', 'tip' => 'numar', 'implicit' => 1, 'pas' => '0.1' ), 'valoare' => array( 'eticheta' => '100 de puncte valorează (lei)', 'tip' => 'numar', 'implicit' => 5, 'pas' => '0.1' ), 'maxim' => array( 'eticheta' => 'Se pot folosi pentru cel mult (% din produse)', 'tip' => 'numar', 'implicit' => 50 ), 'bun_venit' => array( 'eticheta' => 'Puncte la crearea contului', 'tip' => 'numar', 'implicit' => 100 ) ),
	'lista' => array( 'titlu' => 'Puncte', 'tabel' => 'puncte', 'coloane' => array( 'client' => 'Client (ID)', 'puncte' => 'Puncte', 'motiv' => 'Motiv', 'comanda' => 'Comanda', 'creat' => 'Data' ) ),
	'activare' => function () { mro_tabel( 'puncte', "id bigint unsigned NOT NULL AUTO_INCREMENT,\nclient bigint unsigned NOT NULL,\npuncte int NOT NULL,\nmotiv varchar(40) NOT NULL,\ncomanda bigint NOT NULL DEFAULT 0,\ncreat datetime NOT NULL,\nPRIMARY KEY  (id),\nUNIQUE KEY o_data (client,motiv,comanda)" ); },
	'porneste' => function () {
		$poate = function (): int { $u = get_current_user_id(); $c = WC()->cart; if ( ! $u || ! $c ) { return 0; } $t = 0; foreach ( $c->get_cart() as $x ) { $t += (float) $x['data']->get_price() * $x['quantity']; } $v = (float) mro_set( 'puncte', 'valoare' ); return $v > 0 ? min( max( 0, mro_puncte( $u ) ), (int) floor( $t * (float) mro_set( 'puncte', 'maxim' ) / 100 / $v * 100 ) ) : 0; };
		$cate = fn( float $s ) => (int) floor( $s * (float) mro_set( 'puncte', 'la_leu' ) );
		add_filter( 'woocommerce_get_shop_coupon_data', fn( $d, $cod ) => 'puncte' === $cod ? ( ( $n = $poate() ) ? array( 'discount_type' => 'fixed_cart', 'amount' => mro_puncte_lei( $n ), 'individual_use' => false ) : false ) : $d, 10, 2 );
		add_filter( 'woocommerce_cart_totals_coupon_label', fn( $l, $c ) => 'puncte' === $c->get_code() ? 'Puncte folosite' : $l, 10, 2 );
		$caseta = function () use ( $poate ) {
			$n = $poate(); if ( ! $n || WC()->cart->has_discount( 'puncte' ) ) { return; }
			echo '<div class="mro-puncte-caseta"><p>Ai puncte de ' . wc_price( mro_puncte_lei( $n ) ) . ' pentru această comandă.</p><button type="button" class="mro-buton mro-buton--contur" data-mro-puncte>Folosește punctele</button></div>'; // phpcs:ignore
		};
		add_action( 'woocommerce_before_cart_totals', $caseta, 20 ); add_action( 'woocommerce_review_order_before_payment', $caseta, 20 );
		mro_ajax( 'puncte', function () { WC()->cart->apply_coupon( 'puncte' ); wc_clear_notices(); return array(); } );
		// Aceeasi comanda se poate trimite de mai multe ori: randurile ei se scriu de la capat. Dupa un refuz, punctele se iau abia cand comanda schimba starea.
		$sterge = function ( $o, string ...$m ): void { global $wpdb; if ( $o->get_customer_id() ) { $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->prefix}mro_puncte WHERE client=%d AND comanda=%d AND motiv IN (" . implode( ',', array_fill( 0, count( $m ), '%s' ) ) . ')', $o->get_customer_id(), $o->get_id(), ...$m ) ); } }; // phpcs:ignore
		add_action( 'woocommerce_checkout_order_processed', function ( $id, $d, $o ) use ( $sterge ) {
			if ( $o->has_status( 'failed' ) ) { return; } $sterge( $o, 'folosite', 'returnate' );
			foreach ( $o->get_items( 'coupon' ) as $c ) { if ( 'puncte' === $c->get_code() ) { $n = (int) ceil( ( (float) $c->get_discount() + (float) $c->get_discount_tax() ) / (float) mro_set( 'puncte', 'valoare' ) * 100 ); mro_puncte_scrie( $o->get_customer_id(), -$n, 'folosite', $id ); $o->update_meta_data( '_mro_puncte_folosite', $n ); $o->save(); } }
		}, 10, 3 );
		// Suma pentru care se dau puncte: fara transport si, daca s-au dat deja bani inapoi, fara ei.
		$inapoiat = function ( $o ): float { $s = 0; foreach ( $o->get_refunds() as $r ) { $s += (float) $r->get_amount() + (float) $r->get_shipping_total() + (float) $r->get_shipping_tax(); } return max( 0, $s ); };
		add_action( 'woocommerce_order_status_completed', function ( $id, $o ) use ( $cate, $inapoiat ) { if ( $o->get_customer_id() ) { mro_puncte_scrie( $o->get_customer_id(), $cate( max( 0, (float) $o->get_total() - (float) $o->get_shipping_total() - (float) $o->get_shipping_tax() - $inapoiat( $o ) ) ), 'comanda', $id ); } }, 10, 2 );
		// Retur partial: randul „retur” tine totalul scazut pana acum, deci la al doilea retur se rescrie, nu se aduna.
		add_action( 'woocommerce_order_partially_refunded', function ( $id ) use ( $cate, $inapoiat ) {
			global $wpdb; $o = wc_get_order( $id ); $t = $wpdb->prefix . 'mro_puncte'; $u = $o ? $o->get_customer_id() : 0; if ( ! $u ) { return; }
			$c = (int) $wpdb->get_var( $wpdb->prepare( "SELECT puncte FROM $t WHERE client=%d AND motiv='comanda' AND comanda=%d", $u, $id ) ); if ( $c <= 0 ) { return; }
			$wpdb->query( $wpdb->prepare( "INSERT INTO $t (client,puncte,motiv,comanda,creat) VALUES (%d,%d,'retur',%d,%s) ON DUPLICATE KEY UPDATE puncte=VALUES(puncte)", $u, -min( $c, $cate( $inapoiat( $o ) ) ), $id, current_time( 'mysql', true ) ) );
		} );
		$inapoi = function ( $id, $o ) use ( $cate ) {
			global $wpdb; $u = $o->get_customer_id(); if ( ! $u ) { return; }
			mro_puncte_scrie( $u, (int) $o->get_meta( '_mro_puncte_folosite' ), 'returnate', $id );
			$c = (int) $wpdb->get_var( $wpdb->prepare( "SELECT SUM(puncte) FROM {$wpdb->prefix}mro_puncte WHERE client=%d AND motiv IN ('comanda','retur') AND comanda=%d", $u, $id ) ); if ( $c ) { mro_puncte_scrie( $u, -$c, 'anulate', $id ); }
		};
		foreach ( array( 'cancelled', 'refunded', 'failed', 'returnata' ) as $s ) { add_action( "woocommerce_order_status_$s", $inapoi, 10, 2 ); }
		// Comanda porneste din nou (plata reluata sau venita dupa anulare): punctele intoarse se iau iar. Daca le-a cheltuit intre timp, plata nu mai porneste.
		foreach ( array( 'pending', 'on-hold', 'processing', 'expediata', 'completed' ) as $s ) { add_action( "woocommerce_order_status_$s", fn( $id, $o ) => $sterge( $o, 'returnate', 'anulate' ), 5, 2 ); }
		add_action( 'woocommerce_before_pay_action', function ( $o ) {
			global $wpdb; $n = (int) $o->get_meta( '_mro_puncte_folosite' ); $u = $o->get_customer_id(); if ( ! $n || ! $u || mro_puncte( $u ) >= $n ) { return; }
			if ( $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}mro_puncte WHERE client=%d AND comanda=%d AND motiv='returnate'", $u, $o->get_id() ) ) ) { wc_add_notice( 'Punctele folosite la comanda asta le-ai cheltuit între timp la alta. Fă o comandă nouă.', 'error' ); }
		} );
		// Doua comenzi unite: punctele folosite trec la cea care ramane.
		add_action( 'mro_comenzi_unite', function ( $o, $x ) {
			global $wpdb; $n = (int) $x->get_meta( '_mro_puncte_folosite' ); $u = $x->get_customer_id(); if ( ! $n || ! $u ) { return; } $t = $wpdb->prefix . 'mro_puncte';
			if ( $u === $o->get_customer_id() ) { $wpdb->query( $wpdb->prepare( "INSERT INTO $t (client,puncte,motiv,comanda,creat) VALUES (%d,%d,'folosite',%d,%s) ON DUPLICATE KEY UPDATE puncte=puncte+VALUES(puncte)", $u, -$n, $o->get_id(), current_time( 'mysql', true ) ) ); $wpdb->delete( $t, array( 'client' => $u, 'motiv' => 'folosite', 'comanda' => $x->get_id() ) ); $o->update_meta_data( '_mro_puncte_folosite', (int) $o->get_meta( '_mro_puncte_folosite' ) + $n ); $o->save(); } // phpcs:ignore
			$x->delete_meta_data( '_mro_puncte_folosite' ); $x->save();
		}, 10, 2 );
		add_action( 'woocommerce_created_customer', fn( $u ) => mro_puncte_scrie( $u, (int) mro_set( 'puncte', 'bun_venit' ), 'bun venit' ) );
		add_action( 'init', fn() => add_rewrite_endpoint( 'puncte', EP_PAGES ) );
		add_filter( 'woocommerce_get_query_vars', fn( $q ) => $q + array( 'puncte' => 'puncte' ) );
		add_filter( 'woocommerce_endpoint_puncte_title', fn() => 'Punctele mele' );
		add_filter( 'woocommerce_account_menu_items', fn( $m ) => array_slice( $m, 0, 2, true ) + array( 'puncte' => 'Puncte' ) + $m );
		add_action( 'woocommerce_account_puncte_endpoint', function () {
			global $wpdb; $u = get_current_user_id(); $n = mro_puncte( $u );
			echo '<p class="mro-puncte-total">Ai <strong>' . esc_html( mro_cate( $n, 'punct', 'puncte' ) ) . '</strong>, adică ' . wc_price( mro_puncte_lei( max( 0, $n ) ) ) . '.</p><table class="mro-tabel"><tbody>'; // phpcs:ignore
			foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}mro_puncte WHERE client=%d ORDER BY id DESC LIMIT 50", $u ) ) as $r ) { echo '<tr><td>' . esc_html( mro_data_gmt( $r->creat, 'j M Y' ) ) . '</td><td>' . esc_html( ucfirst( $r->motiv ) . ( $r->comanda > 0 ? ' ' . $r->comanda : '' ) ) . '</td><td>' . ( $r->puncte > 0 ? '+' : '−' ) . (int) abs( $r->puncte ) . '</td></tr>'; }
			echo '</tbody></table>';
		} );
		$primesti = fn( float $pret ) => ( $n = $cate( $pret ) ) > 0 ? 'Primești ' . mro_cate( $n, 'punct', 'puncte' ) : '';
		add_action( 'mro_zona_produs-pret', function ( $p ) use ( $primesti ) { $t = $p && $p->is_in_stock() && $p->get_price() ? $primesti( (float) wc_get_price_to_display( $p ) ) : ''; if ( $t ) { echo '<p class="mro-puncte-produs">' . esc_html( $t ) . '</p>'; } }, 8 );
		add_filter( 'woocommerce_available_variation', fn( $d ) => array( 'mro_puncte' => $primesti( (float) $d['display_price'] ) ) + $d );
	},
);
