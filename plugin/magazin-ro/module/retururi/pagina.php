<?php
/** Puntea dintre sablonul WooCommerce si al nostru: aduna variabilele lui si comanda gasita. */
defined( 'ABSPATH' ) || exit;
echo mro_sablon( 'retururi', 'formular', array_intersect_key( get_defined_vars(), array_flip( array( 'screen', 'data', 'errors', 'hidden_fields', 'review_rows', 'nonce_action', 'nonce_field', 'action_field', 'action_review', 'action_confirm', 'action_edit', 'form_action_url', 'shop_url' ) ) ) + array( 'o' => mro_retur_ceruta() ) ); // phpcs:ignore
