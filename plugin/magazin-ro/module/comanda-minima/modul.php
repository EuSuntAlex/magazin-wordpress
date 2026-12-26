<?php
defined( 'ABSPATH' ) || exit;
return array(
	'titlu' => 'Comandă minimă și cantități', 'grup' => 'comanda',
	'descriere' => 'Valoare minimă a comenzii, plus cantitate minimă, maximă și multiplu pe produs (fila Inventar).',
	'setari' => array( 'suma' => array( 'eticheta' => 'Valoare minimă a comenzii (lei, 0 = fără)', 'tip' => 'numar', 'implicit' => 0 ) ),
	'porneste' => function () {
		$c = array( '_mro_min' => 'Cantitate minimă', '_mro_max' => 'Cantitate maximă', '_mro_pas' => 'Se vinde la multiplu de' );
		$l = fn( $p, $k ) => (int) ( $p->is_type( 'variation' ) ? wc_get_product( $p->get_parent_id() )->get_meta( $k ) : $p->get_meta( $k ) );
		add_action( 'woocommerce_check_cart_items', function () use ( $l ) {
			$blocat = fn( $x ) => (bool) apply_filters( 'mro_cantitate_blocata', false, $x ); // cantitatile dintr-o oferta le-a hotarat magazinul
			$m = array_filter( WC()->cart->get_cart(), $blocat ) ? 0 : (float) mro_set( 'comanda-minima', 'suma' ); $t = (float) WC()->cart->get_displayed_subtotal();
			if ( $m && $t < $m ) {
				wc_add_notice( sprintf( 'Comanda minimă este de %s. Mai adaugă produse de %s.', wc_price( $m ), wc_price( $m - $t ) ), 'error' );
			}
			foreach ( WC()->cart->get_cart() as $x ) {
				if ( $blocat( $x ) ) { continue; } $p = $x['data']; $q = $x['quantity']; $min = $l( $p, '_mro_min' ); $max = $l( $p, '_mro_max' ); $pas = $l( $p, '_mro_pas' );
				if ( $min && $q < $min ) { wc_add_notice( sprintf( '„%s” se comandă de la %d bucăți.', $p->get_name(), $min ), 'error' ); }
				if ( $max && $q > $max ) { wc_add_notice( sprintf( '„%s” se comandă în cel mult %d bucăți.', $p->get_name(), $max ), 'error' ); }
				if ( $pas > 1 && $q % $pas ) { wc_add_notice( sprintf( '„%s” se vinde la multiplu de %d.', $p->get_name(), $pas ), 'error' ); }
			}
		} );
		add_filter( 'woocommerce_quantity_input_args', function ( $a, $p ) use ( $l ) {
			$min = $l( $p, '_mro_min' ); $max = $l( $p, '_mro_max' ); $pas = $l( $p, '_mro_pas' );
			if ( $pas > 1 ) { $a['step'] = $pas; $a['min_value'] = max( (int) ( $a['min_value'] ?? 0 ), $min ?: $pas ); } elseif ( $min ) { $a['min_value'] = max( (int) ( $a['min_value'] ?? 0 ), $min ); }
			if ( $max ) { $a['max_value'] = ( $a['max_value'] ?? 0 ) > 0 ? min( $a['max_value'], $max ) : $max; }
			if ( isset( $a['input_value'], $a['min_value'] ) ) { $a['input_value'] = max( (int) $a['input_value'], (int) $a['min_value'] ); }
			return $a;
		}, 10, 2 );
		add_action( 'woocommerce_product_options_inventory_product_data', function () use ( $c ) {
			foreach ( $c as $k => $e ) { woocommerce_wp_text_input( array( 'id' => $k, 'label' => $e, 'type' => 'number', 'custom_attributes' => array( 'min' => 0 ) ) ); }
		} );
		add_action( 'woocommerce_admin_process_product_object', function ( $p ) use ( $c ) {
			foreach ( array_keys( $c ) as $k ) { if ( isset( $_POST[ $k ] ) ) { $p->update_meta_data( $k, absint( $_POST[ $k ] ) ?: '' ); } } // phpcs:ignore
		} );
	},
);
