<?php
/** Pretul de achizitie si profitul. Porneste costurile din WooCommerce (campul din produs, coloanele din comanda si din import), le tine minte la vanzare si le aduna pe luni. Calculul e in calcul.php, pagina in pagina.php. */
defined( 'ABSPATH' ) || exit;
require_once __DIR__ . '/calcul.php';
return array(
	'titlu' => 'Preț de achiziție și profit', 'grup' => 'tehnic',
	'descriere' => 'Fiecare produs are un câmp pentru prețul de achiziție, pe care clienții nu îl văd. În Magazin > Profit vezi, pe luni, cât ți-a rămas după ce scazi marfa, pe produse și pe comenzi. Angajații nu văd prețurile de achiziție.',
	'porneste' => function () {
		add_filter( 'pre_option_woocommerce_feature_cost_of_goods_sold_enabled', fn() => mro_profit_ascuns() ? 'no' : 'yes' );
		// WooCommerce ia mereu costul de acum al produsului, si la un retur facut dupa luni de zile. Il tinem pe cel din ziua vanzarii.
		add_action( 'woocommerce_before_order_item_object_save', 'mro_profit_tine' );
		add_filter( 'woocommerce_calculated_order_item_cogs_value', fn( $v, $i ) => mro_profit_rand( $i ) ?? $v, 10, 2 );
		// Pe ecranul comenzii, aceleasi sume. Ce a scris WooCommerce poate fi vechi: cand un angajat schimba comanda, costurile sunt oprite pentru el.
		add_filter( 'woocommerce_order_item_cogs_html', fn( $h, $v, $i ) => null === ( $c = mro_profit_rand( $i ) ) ? ( $v > 0 ? $h : '<span class="na">–</span>' ) : wc_price( $c, array( 'currency' => $i->get_order()->get_currency() ) ), 10, 3 );
		add_filter( 'woocommerce_order_cogs_total_value_html', fn( $h, $v, $o ) => $o instanceof WC_Order ? wc_price( mro_profit_comanda( $o ), array( 'currency' => $o->get_currency() ) ) : $h, 10, 3 );
		add_filter( 'woocommerce_data_store_wp_order_item_read_meta', fn( $l ) => mro_profit_ascuns() ? array_filter( $l, fn( $m ) => ! in_array( $m->meta_key, array( '_mro_cost', '_cogs_value' ), true ) ) : $l );

		add_filter( 'manage_edit-product_columns', fn( $c ) => isset( $c['cogs_value'] ) ? array_replace( $c, array( 'cogs_value' => 'Achiziție' ) ) : $c, 20 );
		add_filter( 'gettext_woocommerce', function ( $t, $o ) {
			static $l = null;
			if ( null === $l ) {
				$l = array(); $tva = wc_tax_enabled(); $n = 'Preț de achiziție' . ( $tva ? ', fără TVA' : '' ); $x = 'Cât te costă pe tine o bucată, ' . ( $tva ? 'fără TVA' : 'cu TVA cu tot' ) . '. Clienții nu văd prețul acesta.'; $a = 'Add the amount it costs you to buy or make this product.';
				$l = array( 'Cost of goods' => $n, 'Cost (%s)' => "$n (%s)", 'Cost Total' => 'Total achiziție', $a => $x, "$a This will be applied as the default value for variations." => "$x Se folosește la variantele fără prețul lor.", "$a Leave blank to use the default value from \"General\"." => "$x Lasă gol ca să fie cel din „General”." );
			}
			return $l[ $o ] ?? $t;
		}, 20, 2 );
		if ( is_admin() ) { require_once __DIR__ . '/pagina.php'; mro_profit_porneste_pagina(); }
	},
);
