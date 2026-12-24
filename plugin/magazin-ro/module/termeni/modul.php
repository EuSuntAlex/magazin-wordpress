<?php
/** Dovada acceptarii termenilor: data, ora si versiunea paginii, salvate in comanda. Bifa este cea nativa din WooCommerce. */
defined( 'ABSPATH' ) || exit;
return array(
	'titlu' => 'Dovada acceptării termenilor', 'grup' => 'legal',
	'descriere' => 'Salvează în comandă data și ora la care clientul a acceptat termenii, plus versiunea lor.',
	'porneste' => function () {
		add_action( 'woocommerce_checkout_create_order', function ( $o ) {
			if ( ! empty( $_POST['terms'] ) ) { // phpcs:ignore
				$id = wc_terms_and_conditions_page_id();
				$o->update_meta_data( '_mro_termeni', current_time( 'mysql' ) );
				$o->update_meta_data( '_mro_termeni_versiune', $id ? get_post_modified_time( 'Y-m-d H:i', false, $id ) : '' );
			}
		} );
		add_action( 'woocommerce_admin_order_data_after_billing_address', function ( $o ) {
			if ( $o->get_meta( '_mro_termeni' ) ) {
				echo '<p><strong>Termeni acceptați:</strong><br>' . esc_html( $o->get_meta( '_mro_termeni' ) ) . ' (versiunea din ' . esc_html( $o->get_meta( '_mro_termeni_versiune' ) ) . ')</p>';
			}
		} );
	},
);
