<?php defined( 'ABSPATH' ) || exit; $c = WC()->cart; ?>
<header class="mro-lateral__sus"><h2>Coșul tău</h2><button type="button" class="mro-rotund" data-inchide aria-label="Închide coșul"><?php echo mro_icon( 'x' ); // phpcs:ignore ?></button></header>
<?php foreach ( $d['mesaje'] as $m ) : ?><p class="mro-mesaj" data-tip="rau" role="alert"><?php echo $m; // phpcs:ignore ?></p><?php endforeach; ?>
<?php if ( $c->is_empty() ) : ?>
	<div class="mro-lateral__gol"><p>Nu ai nimic în coș.</p><a class="mro-buton" href="<?php echo esc_url( wc_get_page_permalink( 'shop' ) ); ?>">Vezi produsele</a></div>
<?php else : ?>
	<?php do_action( 'mro_cos_lateral_sus' ); ?>
	<ul class="mro-lateral__lista">
	<?php foreach ( $c->get_cart() as $k => $x ) : $p = $x['data']; if ( ! apply_filters( 'woocommerce_widget_cart_item_visible', true, $x, $k ) ) { continue; } ?>
		<li>
			<a href="<?php echo esc_url( $p->get_permalink( $x ) ); ?>" class="mro-lateral__poza" tabindex="-1" aria-hidden="true"><?php echo $p->get_image( 'woocommerce_thumbnail' ); // phpcs:ignore ?></a>
			<div>
				<a class="mro-lateral__nume" href="<?php echo esc_url( $p->get_permalink( $x ) ); ?>"><?php echo esc_html( $p->get_name() ); ?></a>
				<?php echo wc_get_formatted_cart_item_data( $x ); // phpcs:ignore ?>
				<div class="mro-lateral__cant">
					<?php if ( $p->is_sold_individually() || apply_filters( 'mro_cantitate_blocata', false, $x ) ) : ?><span><?php echo (int) $x['quantity']; ?> buc.</span><?php else : ?>
					<span class="mro-pas"><button type="button" data-cheie="<?php echo esc_attr( $k ); ?>" data-cant="<?php echo (int) $x['quantity'] - 1; ?>" aria-label="Scade cantitatea">−</button><output><?php echo (int) $x['quantity']; ?></output><button type="button" data-cheie="<?php echo esc_attr( $k ); ?>" data-cant="<?php echo (int) $x['quantity'] + 1; ?>" aria-label="Crește cantitatea">+</button></span><?php endif; ?>
					<button type="button" class="mro-link" data-cheie="<?php echo esc_attr( $k ); ?>" data-cant="0">Scoate</button>
				</div>
			</div>
			<strong><?php echo $c->get_product_subtotal( $p, $x['quantity'] ); // phpcs:ignore ?></strong>
		</li>
	<?php endforeach; ?>
	</ul>
	<?php do_action( 'mro_cos_lateral_jos' ); ?>
	<footer class="mro-lateral__jos">
		<p><span>Subtotal</span> <strong><?php echo $c->get_cart_subtotal(); // phpcs:ignore ?></strong></p>
		<a class="mro-buton" href="<?php echo esc_url( wc_get_checkout_url() ); ?>">Finalizează comanda</a>
		<a class="mro-link" href="<?php echo esc_url( wc_get_cart_url() ); ?>">Vezi coșul</a>
	</footer>
<?php endif; ?>
