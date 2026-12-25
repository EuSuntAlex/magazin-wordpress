<?php defined( 'ABSPATH' ) || exit; $p = $d['p']; ?>
<div class="mro-rapid__produs product">
	<?php // Scriptul WooCommerce schimba poza dupa varianta aleasa doar in invelisul asta. ?>
	<div class="images"><div class="woocommerce-product-gallery__image"><?php echo $p->get_image( 'woocommerce_single', array( 'class' => 'wp-post-image' ) ); // phpcs:ignore ?></div></div>
	<div>
		<h2><a href="<?php echo esc_url( $p->get_permalink() ); ?>"><?php echo esc_html( $p->get_name() ); ?></a></h2>
		<p class="price"><?php echo $p->get_price_html(); // phpcs:ignore ?></p>
		<div><?php echo wp_kses_post( wpautop( $p->get_short_description() ) ); ?></div>
		<?php woocommerce_template_single_add_to_cart(); ?>
		<a class="mro-link" href="<?php echo esc_url( $p->get_permalink() ); ?>">Toate detaliile</a>
	</div>
</div>
