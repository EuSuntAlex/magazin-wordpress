<?php
defined( 'ABSPATH' ) || exit;
return array(
	'titlu' => 'Ambalaj cadou', 'grup' => 'comanda',
	'descriere' => 'Bifă la comandă pentru ambalaj cadou, cu preț și mesaj pentru destinatar.',
	'setari' => array( 'pret' => array( 'eticheta' => 'Preț ambalaj (lei, cu TVA)', 'tip' => 'numar', 'implicit' => 15 ), 'text' => array( 'public' => 1, 'eticheta' => 'Textul bifei', 'tip' => 'text', 'implicit' => 'Împachetează comanda pentru cadou' ) ),
	'porneste' => function () {
		$vrea = function (): bool {
			if ( isset( $_POST['post_data'] ) ) { parse_str( wp_unslash( $_POST['post_data'] ), $d ); return ! empty( $d['mro_cadou'] ); } // phpcs:ignore
			return ! empty( $_POST['mro_cadou'] ); // phpcs:ignore
		};
		add_action( 'woocommerce_after_order_notes', function () {
			$p = (float) mro_set( 'ambalaj-cadou', 'pret' );
			echo '<div class="mro-cadou"><p class="form-row form-row-wide"><label class="checkbox"><input type="checkbox" name="mro_cadou" value="1"> ' . esc_html( mro_set( 'ambalaj-cadou', 'text' ) ) . ( $p ? ' (+' . wp_kses_post( wc_price( $p ) ) . ')' : '' ) . '</label></p>'
				. '<p class="form-row form-row-wide" data-mesaj hidden><label for="mro_cadou_mesaj">Mesaj pe felicitare (opțional)</label><textarea class="input-text" id="mro_cadou_mesaj" name="mro_cadou_mesaj" rows="3" maxlength="300"></textarea></p></div>';
		} );
		add_action( 'woocommerce_cart_calculate_fees', function ( $c ) use ( $vrea ) {
			$p = (float) mro_set( 'ambalaj-cadou', 'pret' );
			if ( $p && $vrea() ) { mro_taxa( $c, 'Ambalaj cadou', $p ); }
		} );
		add_action( 'woocommerce_checkout_create_order', function ( $o ) use ( $vrea ) {
			if ( $vrea() ) { $o->update_meta_data( '_mro_cadou', 1 ); $o->update_meta_data( '_mro_cadou_mesaj', sanitize_textarea_field( wp_unslash( $_POST['mro_cadou_mesaj'] ?? '' ) ) ); } // phpcs:ignore
		} );
		add_action( 'mro_comenzi_unite', function ( $o, $x ) { if ( $x->get_meta( '_mro_cadou' ) ) { $o->update_meta_data( '_mro_cadou', 1 ); $o->update_meta_data( '_mro_cadou_mesaj', trim( $o->get_meta( '_mro_cadou_mesaj' ) . "\n" . $x->get_meta( '_mro_cadou_mesaj' ) ) ); $o->save(); } }, 10, 2 );
		add_action( 'woocommerce_admin_order_data_after_shipping_address', function ( $o ) {
			if ( $o->get_meta( '_mro_cadou' ) ) { echo '<p><strong>Ambalaj cadou.</strong> ' . nl2br( esc_html( $o->get_meta( '_mro_cadou_mesaj' ) ) ) . '</p>'; }
		} );
	},
);
