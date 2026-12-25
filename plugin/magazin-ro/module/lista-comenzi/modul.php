<?php
/** Lista de comenzi, cu ce vrei sa afli fara sa deschizi fiecare comanda: plata, livrarea cu ultima veste despre colet, retragerea. */
defined( 'ABSPATH' ) || exit;
if ( ! function_exists( 'mro_col_plata' ) ) {
	function mro_col_plata( WC_Order $o ): string {
		if ( ! (float) $o->get_total() ) { return 'Nimic de plătit'; }
		$m = array( 'cod' => 'Ramburs', 'bacs' => 'Transfer' )[ $o->get_payment_method() ] ?? ( $o->get_payment_method_title() ?: 'Fără metodă' ); $d = $o->get_date_paid(); $dat = (float) $o->get_total_refunded();
		$s = $dat > 0 ? 'dați înapoi ' . wp_strip_all_tags( wc_price( $dat, array( 'currency' => $o->get_currency() ) ) ) : ( 'cod' === $o->get_payment_method() && $o->get_meta( '_mro_ramburs_data' ) ? 'bani primiți ' . wp_date( 'j M', strtotime( $o->get_meta( '_mro_ramburs_data' ) . ' 12:00' ) ) : ( $d ? ( 'cod' === $o->get_payment_method() ? 'încasat ' : 'plătit ' ) . wp_date( 'j M', $d->getTimestamp() ) : ( $o->has_status( array( 'pending', 'on-hold', 'failed' ) ) ? 'neplătit' : ( 'cod' === $o->get_payment_method() && $o->has_status( array( 'processing', 'expediata' ) ) ? 'de încasat' : '' ) ) ) );
		$t = (string) $o->get_meta( '_mro_plata_pana' ); if ( 'neplătit' === $s && $o->has_status( 'on-hold' ) && $t ) { $s .= ', până ' . wp_date( 'j M', ( new DateTimeImmutable( "$t 12:00", wp_timezone() ) )->getTimestamp() ); }
		return esc_html( $m ) . ( $s ? '<br><small>' . esc_html( html_entity_decode( $s, ENT_QUOTES, 'UTF-8' ) ) . '</small>' : '' ) . ( function_exists( 'mro_factura_coloana' ) && mro_activ( 'facturi' ) ? mro_factura_coloana( $o ) : '' );
	}
	function mro_col_livrare( WC_Order $o ): string {
		$h = esc_html( $o->get_shipping_method() ?: 'Fără livrare' ); $a = function_exists( 'mro_awb_link' ) && mro_activ( 'awb' ) ? mro_awb_link( $o ) : '';
		if ( $a ) { $h .= "<br><small>AWB $a</small>"; }
		$p = (string) $o->get_meta( '_mro_colet_problema' ); $t = $p ?: ( function_exists( 'mro_colet_text' ) && mro_activ( 'stari-comanda' ) ? mro_colet_text( $o ) : '' );
		if ( ! $t && function_exists( 'mro_ridicare_pana' ) && mro_activ( 'ridicare' ) && $o->has_status( 'processing' ) && $d = mro_ridicare_pana( $o ) ) { $t = 'Clientul e anunțat, ' . ( $d < current_datetime() ? 'termenul a trecut ' : 'o păstrezi până ' ) . wp_date( 'j M', $d->getTimestamp() ); }
		return $h . ( $t ? '<br><small' . ( $p ? ' class="mro-atentie"' : '' ) . '>' . esc_html( $t ) . '</small>' : '' );
	}
}
return array(
	'titlu' => 'Plata și livrarea în lista de comenzi', 'grup' => 'tehnic', 'descriere' => 'Două coloane noi în lista de comenzi: cum și dacă s-a plătit, cu factura, respectiv livrarea, cu AWB-ul și ultima veste despre colet. Sub stare apare cererea de retragere. Coloanele se ascund din „Opțiuni ecran”.',
	'porneste' => function () {
		$col = function ( $c ) { $r = array(); foreach ( $c as $k => $v ) { $r[ $k ] = $v; if ( 'order_status' === $k ) { $r += array( 'mro_plata' => 'Plată', 'mro_livrare' => 'Livrare' ); } } return $r; };
		$scrie = function ( $c, $o ) {
			$o = $o instanceof WC_Order ? $o : wc_get_order( $o ); if ( ! $o ) { return; }
			if ( 'mro_plata' === $c ) { echo mro_col_plata( $o ); } elseif ( 'mro_livrare' === $c ) { echo mro_col_livrare( $o ); } // phpcs:ignore
			elseif ( 'order_status' === $c ) { $t = ( function_exists( 'mro_retur_text' ) && mro_activ( 'retururi' ) ? mro_retur_text( $o ) : '' ) ?: ( 'yes' === $o->get_meta( '_order_withdrawal_requested' ) ? 'Retragere cerută' : '' ); echo $t ? '<br><small class="mro-atentie">' . esc_html( $t ) . '</small>' : ''; }
		};
		add_filter( 'manage_woocommerce_page_wc-orders_columns', $col, 20 ); add_action( 'manage_woocommerce_page_wc-orders_custom_column', $scrie, 20, 2 );
		add_filter( 'manage_edit-shop_order_columns', $col, 20 ); add_action( 'manage_shop_order_posts_custom_column', $scrie, 20, 2 );
		add_action( 'admin_head', function () {
			if ( ! in_array( get_current_screen()->id ?? '', array( 'woocommerce_page_wc-orders', 'edit-shop_order' ), true ) ) { return; }
			echo '<style>.wp-list-table .column-mro_plata{width:13ch}.wp-list-table .column-mro_livrare{width:20ch}.wp-list-table td.column-mro_plata,.wp-list-table td.column-mro_livrare{line-height:1.45!important}.wp-list-table .mro-atentie{color:#b32d2e}</style>';
		} );
	},
);
