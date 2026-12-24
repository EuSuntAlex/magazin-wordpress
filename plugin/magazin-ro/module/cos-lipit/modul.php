<?php
defined( 'ABSPATH' ) || exit;
return array(
	'titlu' => 'Buton de coș mereu vizibil', 'grup' => 'produs', 'descriere' => 'Pe pagina de produs, numele, prețul și butonul rămân jos pe ecran când derulezi.',
	'porneste' => function () {
		add_action( 'wp_footer', function () {
			$p = is_product() ? wc_get_product( get_queried_object_id() ) : null;
			if ( $p && $p->is_purchasable() && $p->is_in_stock() && ! $p->is_type( array( 'grouped', 'external' ) ) ) {
				echo '<div class="mro-lipit" hidden><span><strong>' . esc_html( $p->get_name() ) . '</strong> <span class="mro-lipit__pret">' . $p->get_price_html() . '</span></span><button type="button" class="mro-buton">' . esc_html( $p->single_add_to_cart_text() ) . '</button></div>'; // phpcs:ignore
			}
		} );
	},
);
