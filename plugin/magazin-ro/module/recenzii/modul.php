<?php
/**
 * Recenzii doar de la cumparatori, cu poze, si emailul care le cere.
 * Programarea emailului si pagina din el (/review-order/…) sunt ale WooCommerce; acolo scrie si cine a comandat fara cont.
 */
defined( 'ABSPATH' ) || exit;
if ( ! function_exists( 'mro_recenzie_poze' ) ) {
	/** Pozele de pe telefon au in ele locul in care au fost facute. Copia salvata din nou nu il mai are si nu trece de 2000 px. Raspunde false daca poza nu s-a putut curata. */
	function mro_poza_curata( string $f ): bool {
		require_once ABSPATH . WPINC . '/class-wp-image-editor.php';
		require_once ABSPATH . WPINC . '/class-wp-image-editor-gd.php';
		$e = new WP_Image_Editor_GD( $f );
		if ( ! WP_Image_Editor_GD::test() || true !== $e->load() ) { return false; }
		$e->maybe_exif_rotate(); $e->resize( 2000, 2000 );
		// Fara conversia in WebP: altfel copia curata ar ajunge in alt fisier, iar originalul ar ramane pe server cu tot cu loc.
		$fel = fn() => array(); add_filter( 'image_editor_output_format', $fel, PHP_INT_MAX ); $s = $e->save( $f ); remove_filter( 'image_editor_output_format', $fel, PHP_INT_MAX );
		return ! is_wp_error( $s ) && wp_normalize_path( $s['path'] ) === wp_normalize_path( $f );
	}
	/** Pune la o recenzie cel mult 3 poze. $f are forma unui camp cu mai multe fisiere din $_FILES. */
	function mro_recenzie_poze( int $id, array $f ): void {
		require_once ABSPATH . 'wp-admin/includes/file.php'; require_once ABSPATH . 'wp-admin/includes/media.php'; require_once ABSPATH . 'wp-admin/includes/image.php';
		$ok = array();
		foreach ( array_slice( array_keys( (array) ( $f['name'] ?? array() ) ), 0, 3 ) as $i ) {
			if ( UPLOAD_ERR_OK !== $f['error'][ $i ] || $f['size'][ $i ] > 5 * MB_IN_BYTES || ! ( $m = @getimagesize( $f['tmp_name'][ $i ] ) ) || $m[0] * $m[1] > 4e7 ) { continue; } // peste 40 de megapixeli, multe servere raman fara memorie
			$x = array( 'name' => 'recenzie-' . $id . '-' . $i . '.' . pathinfo( sanitize_file_name( $f['name'][ $i ] ), PATHINFO_EXTENSION ), 'type' => $f['type'][ $i ], 'tmp_name' => $f['tmp_name'][ $i ], 'error' => 0, 'size' => $f['size'][ $i ] );
			$u = wp_handle_upload( $x, array( 'test_form' => false, 'mimes' => array( 'jpg|jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp' ) ) );
			if ( empty( $u['file'] ) ) { continue; }
			if ( ! mro_poza_curata( $u['file'] ) ) { wp_delete_file( $u['file'] ); continue; }
			$a = wp_insert_attachment( array( 'post_mime_type' => $u['type'], 'post_title' => 'Poză din recenzie', 'post_status' => 'inherit' ), $u['file'] );
			wp_update_attachment_metadata( $a, wp_generate_attachment_metadata( $a, $u['file'] ) ); $ok[] = $a;
		}
		if ( $ok ) { update_comment_meta( $id, '_mro_poze', $ok ); }
	}
}
return array(
	'titlu' => 'Recenzii verificate, cu poze', 'grup' => 'produs', 'descriere' => 'Doar cine a cumpărat poate scrie. Se pot adăuga până la 3 poze. După livrare, clientul primește un email care îi cere părerea; linkul din el merge și pentru comenzile fără cont. Pe site, „Ana Pop” apare ca „Ana P.”.',
	'setari' => array(
		'cumparatori' => array( 'eticheta' => 'Doar de la cumpărători', 'tip' => 'da_nu', 'implicit' => 1 ), 'aprobare' => array( 'eticheta' => 'Se publică după aprobare', 'tip' => 'da_nu', 'implicit' => 1 ),
		'cere' => array( 'eticheta' => 'Cere recenzia pe email', 'tip' => 'da_nu', 'implicit' => 1, 'ajutor' => 'Pleacă la 7 zile după ce comanda e finalizată. Zilele și textul se schimbă în WooCommerce > Setări > Emailuri > Cerere recenzii.' ),
		'poze' => array( 'eticheta' => 'Permite poze', 'tip' => 'da_nu', 'implicit' => 1, 'ajutor' => 'Datele ascunse din poză, cum e locul, se șterg. Serverul are nevoie de extensia GD; fără ea, câmpul nu apare.' ),
	),
	'porneste' => function () {
		$cere = (bool) mro_set( 'recenzii', 'cere' ); $aprobare = (bool) mro_set( 'recenzii', 'aprobare' ); $cump = (bool) mro_set( 'recenzii', 'cumparatori' );
		add_filter( 'pre_option_woocommerce_review_rating_verification_required', fn() => $cump ? 'yes' : 'no' );
		add_filter( 'pre_option_woocommerce_review_rating_verification_label', fn() => 'yes' );
		if ( $aprobare ) { add_filter( 'pre_comment_approved', fn( $a, $c ) => 'review' === ( $c['comment_type'] ?? '' ) && 1 === (int) $a && ! current_user_can( 'moderate_comments' ) ? 0 : $a, 20, 2 ); }
		// Textele WooCommerce care suna nefiresc sau nu sunt traduse.
		add_filter( 'gettext_woocommerce', fn( $t, $o ) => array(
			'Only logged in customers who have purchased this product may leave a review.' => $cere ? 'Recenziile le scriu cei care au cumpărat produsul: din contul lor sau din linkul din emailul primit după livrare.' : 'Recenziile le scriu cei care au cumpărat produsul, din contul lor.',
			'Review your order' => 'Cum ți se par produsele?',
			'Loved something? Not so much? Share a quick review for what you bought. Feel free to skip any product.' => 'Dă o notă și, dacă vrei, scrie câteva cuvinte. Poți sări peste orice produs. Pe site apar prenumele și inițiala numelui tău.',
			'Your rating' => 'Nota ta', 'Your review' => 'Părerea ta', 'Share your experience with this product...' => 'Ce ți-a plăcut și ce nu?', 'Submit reviews' => 'Trimite',
			'Add or change a rating or review to submit.' => 'Dă o notă unui produs, apoi poți trimite.',
			'Thank you for your reviews' => 'Mulțumim!',
			'Your feedback helps other customers make better purchasing decisions.' => $aprobare ? 'Recenziile apar pe site după ce le citim.' : 'Recenziile îi ajută pe cei care aleg acum.',
			'Thanks, your review is pending approval.' => 'Mulțumim. Recenzia apare pe site după ce o citim.', 'Thanks, your review is live.' => 'Mulțumim. Recenzia e pe site.',
			'Please rate this product before submitting your review.' => 'Dă și o notă produsului.',
			'This order belongs to a different account, so you cannot review it.' => 'Comanda e făcută din alt cont. Intră în contul din care ai comandat.',
			'Please log in to your account to review this order.' => 'Intră în contul din care ai comandat ca să scrii recenzia.',
			'Rate your recent purchases' => 'Cum ți se par produsele?',
			'We’d love to know what you thought of the products you ordered. Your review helps other shoppers make better decisions and helps us improve.' => 'Spune-ne cum ți se par produsele comandate. Durează un minut și îi ajută pe cei care aleg acum.',
		)[ $o ] ?? $t, 9, 2 );
		if ( $cere ) {
			add_filter( 'pre_option_woocommerce_feature_customer_review_request_enabled', fn() => 'yes' );
			// WooCommerce tine emailul oprit pana cand cineva ii salveaza setarile; fara linia asta nu pleaca nicio cerere. Dupa salvare conteaza ce ai ales acolo.
			add_filter( 'default_option_woocommerce_customer_review_request_settings', fn() => array( 'enabled' => 'yes' ) );
			$oprit = fn( $o ) => $o instanceof WC_Order && in_array( wp_hash( strtolower( $o->get_billing_email() ) ), (array) get_option( 'mro_recenzii_stop', array() ), true );
			add_filter( 'woocommerce_should_send_review_request', fn( $da, $o ) => $da && ! $oprit( $o ), 10, 2 );
			add_filter( 'woocommerce_email_enabled_customer_review_request', fn( $da, $o = null ) => $da && ! $oprit( $o ), 10, 2 );
			// WooCommerce lasa in email ultima comanda careia i-a scris. Daca acel client a cerut intre timp sa nu mai primeasca, emailul ar parea oprit pentru toti cei care urmeaza.
			add_action( 'woocommerce_send_review_request', function () { $e = WC()->mailer()->get_emails()['WC_Email_Customer_Review_Request'] ?? null; if ( $e ) { $e->object = false; } }, 99 );
			add_filter( 'woocommerce_email_additional_content_customer_review_request', function ( $t, $o = null, $e = null ) {
				if ( ! $o instanceof WC_Order || ! $o->get_id() ) { return $t; }
				$u = add_query_arg( array( 'mro_recenzii_stop' => $o->get_id(), 'k' => mro_semneaza( 'recenzii-stop-' . $o->get_id() ) ), home_url( '/' ) );
				return $t . "\n\n" . ( $e instanceof WC_Email && 'plain' === $e->get_email_type() ? 'Nu mai vreau astfel de emailuri: ' . esc_url_raw( $u ) : '<a href="' . esc_url( $u ) . '">Nu mai vreau astfel de emailuri</a>' );
			}, 10, 3 );
		}
		// Linkul de oprire merge si dupa ce functia e inchisa din panou.
		add_action( 'template_redirect', function () {
			$id = absint( mro_cere( 'mro_recenzii_stop' ) ); if ( ! $id || ! hash_equals( mro_semneaza( "recenzii-stop-$id" ), mro_cere( 'k' ) ) ) { return; }
			$o = wc_get_order( $id );
			if ( $o ) { $s = (array) get_option( 'mro_recenzii_stop', array() ); $s[] = wp_hash( strtolower( $o->get_billing_email() ) ); update_option( 'mro_recenzii_stop', array_values( array_unique( $s ) ), false ); }
			wp_die( 'Gata. Nu îți mai cerem recenzii pe email.', 'Dezabonare', array( 'response' => 200, 'link_url' => home_url( '/' ), 'link_text' => 'Înapoi la magazin' ) );
		}, 5 );
		add_action( 'woocommerce_review_after_comment_text', function ( $c ) {
			$l = (array) get_comment_meta( $c->comment_ID, '_mro_poze', true );
			if ( array_filter( $l ) ) { echo '<div class="mro-recenzie-galerie">'; foreach ( $l as $a ) { echo '<a href="' . esc_url( wp_get_attachment_image_url( $a, 'large' ) ) . '">' . wp_get_attachment_image( $a, 'thumbnail', false, array( 'alt' => 'Poză de la client' ) ) . '</a>'; } echo '</div>'; } // phpcs:ignore
		} );
		// Pe site, „Ana Pop” apare ca „Ana P.”. Un nume scris altfel de client in contul lui ramane cum l-a scris.
		add_filter( 'preprocess_comment', function ( $c ) {
			if ( 'review' !== ( $c['comment_type'] ?? '' ) ) { return $c; }
			$o = wc_get_order( $c['comment_meta']['_review_order_id'] ?? 0 ); $u = get_userdata( $c['user_id'] ?? 0 );
			$p = $o ? $o->get_billing_first_name() : ( $u ? $u->first_name : '' ); $f = $o ? $o->get_billing_last_name() : ( $u ? $u->last_name : '' );
			if ( $p && $f && trim( "$p $f" ) === wp_unslash( $c['comment_author'] ) ) { $c['comment_author'] = wp_slash( $p . ' ' . mb_strtoupper( mb_substr( $f, 0, 1 ) ) . '.' ); }
			return $c;
		}, 20 );
		if ( ! mro_set( 'recenzii', 'poze' ) || ! extension_loaded( 'gd' ) ) { return; }
		$camp = fn( string $id, string $nume ) => '<p class="mro-recenzie-poze"><label for="' . esc_attr( $id ) . '">Poze (opțional, cel mult 3, până la 5 MB fiecare)</label><input type="file" id="' . esc_attr( $id ) . '" name="' . esc_attr( $nume ) . '[]" accept="image/jpeg,image/png,image/webp" multiple></p>';
		add_filter( 'woocommerce_product_review_comment_form_args', function ( $a ) use ( $camp ) { $a['comment_field'] .= $camp( 'mro_poze', 'mro_poze' ); return $a; } );
		add_action( 'comment_post', fn( $id ) => ! empty( $_FILES['mro_poze']['name'][0] ) && 'product' === get_post_type( get_comment( $id )->comment_post_ID ) ? mro_recenzie_poze( (int) $id, $_FILES['mro_poze'] ) : null ); // phpcs:ignore
		// Pe pagina din email sunt mai multe produse: fiecare rand are pozele lui.
		add_action( 'woocommerce_review_order_form_fields', fn( $x, $p, $o, $i ) => print $camp( 'mro_poze_' . (int) $i, 'mro_poze_rand[' . (int) $i . ']' ), 10, 4 ); // phpcs:ignore
		add_action( 'woocommerce_review_order_submitted', function ( $o, $rez ) {
			foreach ( (array) $rez as $i => $r ) {
				$f = array_map( fn( $x ) => (array) ( $x[ $i ] ?? array() ), array_filter( (array) ( $_FILES['mro_poze_rand'] ?? array() ), 'is_array' ) ); // phpcs:ignore
				if ( ! empty( $r['comment_id'] ) && array_filter( $f['name'] ?? array() ) ) { mro_recenzie_poze( (int) $r['comment_id'], $f ); }
			}
		}, 10, 2 );
	},
);
