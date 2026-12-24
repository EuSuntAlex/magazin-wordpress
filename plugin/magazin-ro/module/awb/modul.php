<?php
/** AWB scris de mana si linkul de urmarire. Cand contul Sameday e conectat, AWB-ul se face din butonul lor, iar campurile de aici stau stranse. */
defined( 'ABSPATH' ) || exit;
if ( ! function_exists( 'mro_curieri' ) ) {
	function mro_curieri(): array {
		return apply_filters( 'mro_curieri', array(
			'sameday' => array( 'Sameday', 'https://sameday.ro/#awb=%s' ), 'fan' => array( 'FAN Courier', 'https://www.fancourier.ro/awb-tracking/?tracking=%s' ),
			'cargus' => array( 'Cargus', 'https://www.cargus.ro/tracking-romanian/?t=%s' ), 'dpd' => array( 'DPD', 'https://tracking.dpd.ro/?shipmentNumber=%s' ),
			'gls' => array( 'GLS', 'https://gls-group.com/RO/ro/urmarire-colet?match=%s' ), 'posta' => array( 'Poșta Română', 'https://www.posta-romana.ro/track-trace.html?track=%s' ),
		) );
	}
	function mro_awb_html( WC_Order $o ): string {
		$n = $o->get_meta( '_mro_awb' ); $k = $o->get_meta( '_mro_curier' );
		if ( ! $n ) { list( $n, $k ) = apply_filters( 'mro_awb', null, $o ) ?: array( '', '' ); } // AWB facut de pluginul curierului
		$c = mro_curieri()[ $k ] ?? null;
		return $n && $c ? 'Comanda a plecat cu ' . esc_html( $c[0] ) . '. AWB <a href="' . esc_url( sprintf( $c[1], rawurlencode( $n ) ) ) . '">' . esc_html( $n ) . '</a>' : '';
	}
}
return array(
	'titlu' => 'AWB și urmărire colet', 'grup' => 'comanda', 'descriere' => 'Scrii curierul și AWB-ul în comandă; clientul primește email cu linkul de urmărire. Cu contul Sameday conectat, AWB-ul se face din butonul „Generează AWB”, iar câmpurile rămân pentru alt curier.',
	'porneste' => function () {
		add_action( 'woocommerce_admin_order_data_after_shipping_address', function ( $o ) {
			// Un singur loc pentru AWB: cat timp contul Sameday nu e conectat, butonul lor nu poate face nimic si e ascuns.
			$sameday = function_exists( 'mro_sameday_e' ) && mro_activ( 'sameday' ) && mro_sameday_e() && mro_sameday_cont();
			echo '<style>.mro-awb{clear:both;padding-top:12px}.mro-awb summary{cursor:pointer;color:#2271b1}.mro-awb h3{margin-top:0!important}' . ( $sameday ? '' : '[data-sameday-add-awb-order-id]{display:none!important}' ) . '</style>'; // phpcs:ignore
			echo $sameday ? '<details class="mro-awb"' . ( $o->get_meta( '_mro_awb' ) ? ' open' : '' ) . '><summary>Trimiți cu alt curier? Scrie AWB-ul aici</summary>' : '<div class="mro-awb"><h3>Expediere</h3>';
			woocommerce_wp_select( array( 'id' => '_mro_curier', 'label' => 'Curier', 'value' => $o->get_meta( '_mro_curier' ), 'options' => array( '' => 'Alege' ) + array_map( fn( $c ) => $c[0], mro_curieri() ), 'wrapper_class' => 'form-field-wide' ) );
			woocommerce_wp_text_input( array( 'id' => '_mro_awb', 'label' => 'AWB (se trimite clientului la salvare)', 'value' => $o->get_meta( '_mro_awb' ), 'wrapper_class' => 'form-field-wide' ) );
			echo $sameday ? '</details>' : '</div>';
		} );
		add_action( 'woocommerce_process_shop_order_meta', function ( $id ) {
			$o = wc_get_order( $id ); $n = mro_cere( '_mro_awb' ); $c = mro_cere( '_mro_curier' );
			if ( ! $o || ! isset( $_POST['_mro_awb'] ) || ( $o->get_meta( '_mro_awb' ) === $n && $o->get_meta( '_mro_curier' ) === $c ) ) { return; } // phpcs:ignore
			$o->update_meta_data( '_mro_awb', $n ); $o->update_meta_data( '_mro_curier', isset( mro_curieri()[ $c ] ) ? $c : '' ); $o->save();
			if ( mro_awb_html( $o ) ) { $o->add_order_note( mro_awb_html( $o ), 1, true ); }
		}, 60 );
		add_action( 'woocommerce_view_order', function ( $id ) { $h = mro_awb_html( wc_get_order( $id ) ); echo $h ? '<p class="woocommerce-info">' . $h . '</p>' : ''; }, 5 ); // phpcs:ignore
		add_action( 'woocommerce_email_before_order_table', function ( $o, $a ) { $h = $a ? '' : mro_awb_html( $o ); echo $h ? "<p>$h</p>" : ''; }, 10, 2 ); // phpcs:ignore
	},
);
