<?php
defined( 'ABSPATH' ) || exit;
return array(
	'titlu' => 'Reducere la cantitate', 'grup' => 'vanzare', 'descriere' => 'Preț mai mic de la un număr de bucăți în sus. Regula generală se pune aici, iar pe produs se poate schimba (fila General).',
	'setari' => array( 'trepte' => array( 'eticheta' => 'Trepte pentru toate produsele', 'tip' => 'text', 'implicit' => '', 'ajutor' => 'bucăți:procent, de exemplu 3:5, 6:10. Gol = doar produsele cu trepte proprii.' ) ),
	'porneste' => function () {
		$tr = function ( $p ): array {
			$x = (string) ( $p->is_type( 'variation' ) ? ( wc_get_product( $p->get_parent_id() ) ?: $p )->get_meta( '_mro_trepte' ) : $p->get_meta( '_mro_trepte' ) );
			preg_match_all( '/(\d+)\s*:\s*(\d+(?:[.,]\d+)?)/', '' !== $x ? $x : (string) mro_set( 'reducere-cantitate', 'trepte' ), $m, PREG_SET_ORDER );
			$t = array(); foreach ( $m as $y ) { $t[ (int) $y[1] ] = min( 90, (float) str_replace( ',', '.', $y[2] ) ); } ksort( $t ); return $t;
		};
		add_filter( 'mro_reducere_linie', function ( $r, $x, $c ) use ( $tr ) {
			$q = 0; foreach ( $c->get_cart() as $y ) { if ( $y['product_id'] === $x['product_id'] ) { $q += $y['quantity']; } }
			foreach ( $tr( $x['data'] ) as $n => $pr ) { if ( $q >= $n ) { $r = max( $r, $pr ); } } return $r;
		}, 20, 3 );
		add_action( 'mro_zona_produs-cos', function ( $p ) use ( $tr ) {
			$t = $p && $p->is_purchasable() && ! $p->is_type( array( 'grouped', 'external' ) ) ? $tr( $p ) : array(); if ( ! $t ) { return; }
			echo '<table class="mro-tabel mro-trepte"><caption>Preț la cantitate</caption><tbody>';
			foreach ( $t as $n => $pr ) { echo '<tr><th scope="row">de la ' . (int) $n . ' buc.</th><td>−' . esc_html( wc_format_localized_decimal( $pr ) ) . '%</td><td>' . ( $p->is_type( 'variable' ) ? '' : wc_price( wc_get_price_to_display( $p ) * ( 1 - $pr / 100 ) ) . ' / buc.' ) . '</td></tr>'; } // phpcs:ignore
			echo '</tbody></table>';
		}, 5 );
		add_action( 'woocommerce_product_options_pricing', fn() => woocommerce_wp_text_input( array( 'id' => '_mro_trepte', 'label' => 'Reducere la cantitate', 'placeholder' => '3:5, 6:10', 'desc_tip' => true, 'description' => 'bucăți:procent, separate prin virgulă' ) ) );
		add_action( 'woocommerce_admin_process_product_object', fn( $p ) => isset( $_POST['_mro_trepte'] ) ? $p->update_meta_data( '_mro_trepte', mro_cere( '_mro_trepte' ) ) : null ); // phpcs:ignore
	},
);
