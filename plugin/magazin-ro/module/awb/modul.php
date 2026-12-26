<?php
/** AWB scris de mana si linkul de urmarire. Cand contul Sameday e conectat, AWB-ul se face din butonul lor, iar campurile de aici stau stranse. */
defined( 'ABSPATH' ) || exit;
if ( ! function_exists( 'mro_curieri' ) ) {
	function mro_curieri(): array {
		return apply_filters( 'mro_curieri', array(
			'sameday' => array( 'Sameday', 'https://sameday.ro/#awb=%s' ), 'fan' => array( 'FAN Courier', 'https://www.fancourier.ro/awb-tracking/?tracking=%s' ),
			'cargus' => array( 'Cargus', 'https://www.cargus.ro/tracking-romanian/?t=%s' ), 'dpd' => array( 'DPD', 'https://tracking.dpd.ro/?shipmentNumber=%s' ),
			'gls' => array( 'GLS', 'https://gls-group.com/RO/ro/urmarire-colet?match=%s' ), 'packeta' => array( 'Packeta', 'https://tracking.packeta.com/ro/?id=%s' ), 'posta' => array( 'Poșta Română', 'https://www.posta-romana.ro/track-trace.html?track=%s' ),
		) );
	}
	/** Numarul si curierul: scrise de mana sau facute de pluginul curierului. */
	function mro_awb_al( WC_Order $o ): array {
		$n = (string) $o->get_meta( '_mro_awb' ); $k = (string) $o->get_meta( '_mro_curier' );
		if ( ! $n ) { list( $n, $k ) = apply_filters( 'mro_awb', null, $o ) ?: array( '', '' ); }
		return array( $n, $k );
	}
	function mro_awb_link( WC_Order $o ): string {
		list( $n, $k ) = mro_awb_al( $o ); $c = mro_curieri()[ $k ] ?? null;
		return $n && $c ? '<a href="' . esc_url( sprintf( $c[1], rawurlencode( $n ) ) ) . '">' . esc_html( $n ) . '</a>' : '';
	}
	function mro_awb_html( WC_Order $o ): string {
		$a = mro_awb_link( $o ); if ( ! $a ) { return ''; }
		$c = esc_html( mro_curieri()[ mro_awb_al( $o )[1] ][0] );
		// Un AWB facut nu inseamna ca a si plecat coletul: cu functia „Starea comenzii” pornita, asta o spune starea.
		if ( $o->has_status( array( 'refuzata', 'returnata' ) ) ) { $t = "Coletul trimis cu $c " . ( $o->has_status( 'returnata' ) ? 's-a întors' : 'se întoarce' ) . ' la noi.'; }
		elseif ( $o->has_status( 'completed' ) && $o->get_meta( '_mro_plecata' ) ) { $t = "Comanda a ajuns cu $c."; }
		elseif ( $o->has_status( array( 'processing', 'on-hold' ) ) && mro_activ( 'stari-comanda' ) ) { $t = "Coletul e pregătit și așteaptă curierul ($c)."; }
		else { $t = "Comanda a plecat cu $c."; }
		return "$t AWB $a";
	}
}
return array(
	'titlu' => 'AWB și urmărire colet', 'grup' => 'comanda', 'descriere' => 'Scrii curierul și AWB-ul în comandă, iar comanda trece în „Expediată”; clientul primește email cu linkul de urmărire. Cu contul curierului conectat, AWB-ul se face din butonul „Generează AWB”, iar câmpurile rămân pentru alt curier.',
	'porneste' => function () {
		add_action( 'woocommerce_admin_order_data_after_shipping_address', function ( $o ) {
			// Un singur loc pentru AWB: cat timp contul Sameday nu e conectat sau comanda pleaca prin alt curier, butonul lor e ascuns.
			$c = mro_curier_al( $o ); $sameday = ! $c && function_exists( 'mro_sameday_e' ) && mro_activ( 'sameday' ) && mro_sameday_e() && mro_sameday_cont(); $legat = $c && $c->cont();
			echo '<style>.mro-awb{clear:both;padding-top:12px}.mro-awb summary{cursor:pointer;color:#2271b1}.mro-awb h3{margin-top:0!important}.mro-exp{margin:0 0 12px}.mro-exp .button{margin:6px 6px 0 0}.mro-exp__sterge{color:#b32d2e!important;line-height:2.6}.mro-exp--forma{display:grid;grid-template-columns:repeat(auto-fill,minmax(120px,1fr));gap:8px 12px}.mro-exp--forma label>span{display:block}.mro-exp--forma .lat,.mro-exp--forma p{grid-column:1/-1;margin:0}.mro-exp--forma .lat :is(select,input[type=text]){width:100%}' . ( $sameday ? '' : '[data-sameday-add-awb-order-id]{display:none!important}' ) . '</style>'; // phpcs:ignore
			if ( mro_e_ridicare( $o ) && ! $o->get_meta( '_mro_awb' ) ) { echo '<style>[data-sameday-add-awb-order-id]{display:none!important}</style>'; return; } // clientul vine s-o ia
			if ( $legat ) { echo '<div class="mro-awb"><h3>Expediere</h3>'; do_action( 'mro_expediere', $o ); echo '</div>'; if ( $c->facut( $o ) ) { return; } }
			echo $sameday || $legat ? '<details class="mro-awb"' . ( $o->get_meta( '_mro_awb' ) ? ' open' : '' ) . '><summary>Trimiți cu alt curier? Scrie AWB-ul aici</summary>' : '<div class="mro-awb"><h3>Expediere</h3>';
			woocommerce_wp_select( array( 'id' => '_mro_curier', 'label' => 'Curier', 'value' => $o->get_meta( '_mro_curier' ), 'options' => array( '' => 'Alege' ) + array_map( fn( $c ) => $c[0], mro_curieri() ), 'wrapper_class' => 'form-field-wide' ) );
			woocommerce_wp_text_input( array( 'id' => '_mro_awb', 'label' => 'AWB (se trimite clientului la salvare)', 'value' => $o->get_meta( '_mro_awb' ), 'wrapper_class' => 'form-field-wide' ) );
			echo $sameday || $legat ? '</details>' : '</div>';
		} );
		// In lista de comenzi, coloana AWB e a pluginului Sameday: la o comanda care pleaca prin alt curier, in locul butonului lui stau numarul sau linkul spre comanda.
		add_action( 'manage_woocommerce_page_wc-orders_custom_column', function ( $col, $o ) {
			if ( 'sameday_awb_actions' !== $col || ! $o instanceof WC_Order || ! mro_curier_al( $o ) ) { return; }
			echo '<style>[data-sameday-add-awb-order-id="' . (int) $o->get_id() . '"]{display:none!important}</style>' . ( mro_awb_link( $o ) ?: ( $o->has_status( 'processing' ) ? '<a href="' . esc_url( $o->get_edit_order_url() ) . '">Fă AWB-ul</a>' : '' ) ); // phpcs:ignore
		}, 5, 2 );
		// Se scrie inaintea starii (WooCommerce o salveaza la 40), ca emailul starii noi sa aiba deja numarul in el.
		$schimbat = array();
		add_action( 'woocommerce_process_shop_order_meta', function ( $id ) use ( &$schimbat ) {
			$o = wc_get_order( $id ); $n = mro_cere( '_mro_awb' ); $c = mro_cere( '_mro_curier' );
			if ( ! $o || ! isset( $_POST['_mro_awb'] ) || ( $o->get_meta( '_mro_awb' ) === $n && $o->get_meta( '_mro_curier' ) === $c ) ) { return; } // phpcs:ignore
			$o->update_meta_data( '_mro_awb', $n ); $o->update_meta_data( '_mro_curier', isset( mro_curieri()[ $c ] ) ? $c : '' ); $o->save(); $schimbat[ $id ] = $o->get_status();
		}, 30 );
		add_action( 'woocommerce_process_shop_order_meta', function ( $id ) use ( &$schimbat ) {
			$o = isset( $schimbat[ $id ] ) ? wc_get_order( $id ) : null; if ( ! $o || ! mro_awb_html( $o ) ) { return; }
			// Clientul afla o singura data: din emailul starii, daca starea s-a schimbat acum, altfel printr-o nota.
			if ( $o->get_status() !== $schimbat[ $id ] && $o->has_status( array( 'expediata', 'completed' ) ) || apply_filters( 'mro_awb_scris', false, $o ) ) { return; }
			$o->add_order_note( mro_awb_html( $o ), 1, true );
		}, 60 );
		add_action( 'woocommerce_view_order', function ( $id ) { $h = mro_awb_html( wc_get_order( $id ) ); echo $h ? '<p class="woocommerce-info">' . $h . '</p>' : ''; }, 5 ); // phpcs:ignore
		add_action( 'woocommerce_email_before_order_table', function ( $o, $a ) { $h = $a ? '' : mro_awb_html( $o ); echo $h ? "<p>$h</p>" : ''; }, 10, 2 ); // phpcs:ignore
	},
);
