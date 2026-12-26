<?php
/** Produsele din cerere. $d: linii = [ ['p' => id, 'q' => bucati], … ]. */
defined( 'ABSPATH' ) || exit; ?>
<ul><?php foreach ( $d['linii'] as $l ) : $p = wc_get_product( $l['p'] ); $n = $p->get_name(); ?>
	<li data-p="<?php echo (int) $l['p']; ?>"><a class="mro-cerere__poza" href="<?php echo esc_url( $p->get_permalink() ); ?>" tabindex="-1" aria-hidden="true"><?php echo $p->get_image( 'woocommerce_gallery_thumbnail' ); // phpcs:ignore ?></a>
		<p><a href="<?php echo esc_url( $p->get_permalink() ); ?>"><?php echo esc_html( $n ); ?></a></p>
		<label><span class="mro-ascuns">Cantitate: <?php echo esc_html( $n ); ?></span><input class="mro-camp" type="number" min="1" max="99999" inputmode="numeric" value="<?php echo (int) $l['q']; ?>"></label>
		<button type="button" class="mro-rotund" data-scoate aria-label="<?php echo esc_attr( "Scoate: $n" ); ?>"><?php echo mro_icon( 'x' ); // phpcs:ignore ?></button></li>
<?php endforeach; ?></ul>
