<?php
defined( 'ABSPATH' ) || exit;
return array(
	'titlu' => 'Precomandă', 'grup' => 'produs', 'descriere' => 'Pentru produse care încă nu au sosit: butonul devine „Precomandă”, iar data livrării apare pe produs, în coș și în comandă.',
	'porneste' => function () {
		$data = function ( $p ): string { $x = $p->is_type( 'variation' ) ? wc_get_product( $p->get_parent_id() ) : $p; $d = $x ? $x->get_meta( '_mro_precomanda' ) : ''; return $d && strtotime( $d ) > time() ? $d : ''; };
		$t = fn( $d ) => wp_date( 'j F Y', strtotime( $d ) );
		foreach ( array( 'woocommerce_product_single_add_to_cart_text', 'woocommerce_product_add_to_cart_text' ) as $h ) { add_filter( $h, fn( $x, $p ) => $data( $p ) && $p->is_type( 'simple' ) ? 'Precomandă' : $x, 20, 2 ); }
		add_filter( 'mro_insigne', fn( $l, $p ) => $data( $p ) ? array_merge( array( array( 'precomanda', 'Precomandă' ) ), $l ) : $l, 10, 2 );
		add_action( 'mro_zona_produs-pret', fn( $p ) => $p && $data( $p ) ? print '<p class="mro-livrare">' . mro_icon( 'ceas' ) . '<span>Precomandă. Se livrează din <strong>' . esc_html( $t( $data( $p ) ) ) . '</strong></span></p>' : null, 20 );
		add_filter( 'woocommerce_get_item_data', function ( $l, $x ) use ( $data, $t ) { if ( $data( $x['data'] ) ) { $l[] = array( 'key' => 'Precomandă, livrare din', 'value' => $t( $data( $x['data'] ) ) ); } return $l; }, 10, 2 );
		add_action( 'woocommerce_checkout_create_order_line_item', fn( $i, $k, $x ) => $data( $x['data'] ) ? $i->add_meta_data( 'Precomandă, livrare din', $t( $data( $x['data'] ) ) ) : null, 10, 3 );
		add_action( 'woocommerce_product_options_inventory_product_data', fn() => woocommerce_wp_text_input( array( 'id' => '_mro_precomanda', 'label' => 'Precomandă până la', 'type' => 'date', 'desc_tip' => true, 'description' => 'Data de la care se livrează. După ea, produsul redevine obișnuit.' ) ) );
		add_action( 'woocommerce_admin_process_product_object', function ( $p ) { if ( isset( $_POST['_mro_precomanda'] ) ) { $d = mro_cere( '_mro_precomanda' ); $p->update_meta_data( '_mro_precomanda', preg_match( '/^\d{4}-\d\d-\d\d$/', $d ) ? $d : '' ); } } ); // phpcs:ignore
	},
);
