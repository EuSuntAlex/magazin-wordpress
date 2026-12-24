<?php
/** Recenzii doar de la cumparatori, cu poze, si email care le cere (functia nativa WooCommerce). */
defined( 'ABSPATH' ) || exit;
return array(
	'titlu' => 'Recenzii verificate, cu poze', 'grup' => 'produs', 'descriere' => 'Doar cine a cumpărat poate scrie. Se pot adăuga până la 3 poze. După livrare, clientul primește un email care îi cere părerea.',
	'setari' => array( 'cumparatori' => array( 'eticheta' => 'Doar de la cumpărători', 'tip' => 'da_nu', 'implicit' => 1 ), 'aprobare' => array( 'eticheta' => 'Se publică după aprobare', 'tip' => 'da_nu', 'implicit' => 1 ), 'cere' => array( 'eticheta' => 'Cere recenzia pe email', 'tip' => 'da_nu', 'implicit' => 1 ), 'poze' => array( 'eticheta' => 'Permite poze', 'tip' => 'da_nu', 'implicit' => 1 ) ),
	'porneste' => function () {
		add_filter( 'pre_option_woocommerce_review_rating_verification_required', fn() => mro_set( 'recenzii', 'cumparatori' ) ? 'yes' : 'no' );
		add_filter( 'pre_option_woocommerce_review_rating_verification_label', fn() => 'yes' );
		if ( mro_set( 'recenzii', 'cere' ) ) { add_filter( 'pre_option_woocommerce_feature_customer_review_request_enabled', fn() => 'yes' ); }
		if ( mro_set( 'recenzii', 'aprobare' ) ) { add_filter( 'pre_comment_approved', fn( $a, $c ) => 'review' === ( $c['comment_type'] ?? '' ) && 1 === (int) $a && ! current_user_can( 'moderate_comments' ) ? 0 : $a, 20, 2 ); }
		if ( ! mro_set( 'recenzii', 'poze' ) ) { return; }
		add_filter( 'woocommerce_product_review_comment_form_args', function ( $a ) {
			$a['comment_field'] .= '<p class="mro-recenzie-poze"><label for="mro_poze">Poze (opțional, cel mult 3, până la 5 MB fiecare)</label><input type="file" id="mro_poze" name="mro_poze[]" accept="image/jpeg,image/png,image/webp" multiple></p>';
			return $a;
		} );
		add_action( 'comment_post', function ( $id ) {
			if ( empty( $_FILES['mro_poze']['name'][0] ) || 'product' !== get_post_type( get_comment( $id )->comment_post_ID ) ) { return; } // phpcs:ignore
			require_once ABSPATH . 'wp-admin/includes/file.php'; require_once ABSPATH . 'wp-admin/includes/media.php'; require_once ABSPATH . 'wp-admin/includes/image.php';
			$f = $_FILES['mro_poze']; $ok = array(); // phpcs:ignore
			foreach ( array_slice( array_keys( $f['name'] ), 0, 3 ) as $i ) {
				if ( UPLOAD_ERR_OK !== $f['error'][ $i ] || $f['size'][ $i ] > 5 * MB_IN_BYTES || ! @getimagesize( $f['tmp_name'][ $i ] ) ) { continue; }
				$u = wp_handle_upload( array( 'name' => 'recenzie-' . $id . '-' . $i . '.' . pathinfo( sanitize_file_name( $f['name'][ $i ] ), PATHINFO_EXTENSION ), 'type' => $f['type'][ $i ], 'tmp_name' => $f['tmp_name'][ $i ], 'error' => 0, 'size' => $f['size'][ $i ] ), array( 'test_form' => false, 'mimes' => array( 'jpg|jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp' ) ) );
				if ( empty( $u['file'] ) ) { continue; }
				$a = wp_insert_attachment( array( 'post_mime_type' => $u['type'], 'post_title' => 'Poză din recenzie', 'post_status' => 'inherit' ), $u['file'] );
				wp_update_attachment_metadata( $a, wp_generate_attachment_metadata( $a, $u['file'] ) ); $ok[] = $a;
			}
			if ( $ok ) { update_comment_meta( $id, '_mro_poze', $ok ); }
		} );
		add_action( 'woocommerce_review_after_comment_text', function ( $c ) {
			$l = (array) get_comment_meta( $c->comment_ID, '_mro_poze', true );
			if ( array_filter( $l ) ) { echo '<div class="mro-recenzie-galerie">'; foreach ( $l as $a ) { echo '<a href="' . esc_url( wp_get_attachment_image_url( $a, 'large' ) ) . '">' . wp_get_attachment_image( $a, 'thumbnail', false, array( 'alt' => 'Poză de la client' ) ) . '</a>'; } echo '</div>'; } // phpcs:ignore
		} );
	},
);
