<?php
defined( 'ABSPATH' ) || exit;
return array(
	'titlu' => 'Vizualizare rapidă', 'grup' => 'produs', 'descriere' => 'Produsul într-o fereastră, direct din listă, cu alegerea variantei și adăugare în coș.',
	'porneste' => function () {
		add_action( 'mro_card', fn( $p ) => print '<button type="button" class="mro-rapid" data-mro-rapid="' . (int) $p->get_id() . '" aria-label="' . esc_attr( 'Vezi rapid: ' . $p->get_name() ) . '">Vezi rapid</button>', 30 );
		add_action( 'wp_enqueue_scripts', function () { if ( ! is_checkout() && ! is_cart() ) { wp_enqueue_script( 'wc-add-to-cart-variation' ); } }, 20 );
		mro_ajax( 'rapid', function () {
			global $product, $post;
			$p = wc_get_product( absint( mro_cere( 'id' ) ) );
			if ( ! $p || 'publish' !== $p->get_status() || post_password_required( $p->get_id() ) ) { return new WP_Error( 'produs', 'Produsul nu mai este disponibil.' ); }
			$post = get_post( $p->get_id() ); setup_postdata( $post ); $product = $p; // phpcs:ignore
			return array( 'html' => mro_sablon( 'vizualizare-rapida', 'produs', array( 'p' => $p ) ) );
		}, false );
	},
);
