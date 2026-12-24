<?php
/**
 * Title: Subsol
 * Slug: magazin-baza/subsol
 * Categories: footer
 * Block Types: core/template-part/footer
 */
$l = fn( $k, $t ) => '<li><a href="' . esc_url( magazin_baza_link( $k ) ) . '">' . esc_html( $t ) . '</a></li>';
?>
<!-- wp:group {"className":"subsol","backgroundColor":"subsol","textColor":"pe-subsol","style":{"spacing":{"padding":{"top":"var:preset|spacing|50","bottom":"var:preset|spacing|40","left":"var:preset|spacing|40","right":"var:preset|spacing|40"}}},"layout":{"type":"default"}} -->
<div class="wp-block-group subsol has-pe-subsol-color has-subsol-background-color has-text-color has-background" style="padding-top:var(--wp--preset--spacing--50);padding-right:var(--wp--preset--spacing--40);padding-bottom:var(--wp--preset--spacing--40);padding-left:var(--wp--preset--spacing--40)">
<!-- wp:group {"className":"subsol__coloane","layout":{"type":"default"}} -->
<div class="wp-block-group subsol__coloane"><!-- wp:html --><div><h2>Magazin</h2><ul><?php echo $l( 'magazin', 'Toate produsele' ) . $l( 'jurnal', 'Jurnal' ) . $l( 'despre-noi', 'Despre noi' ) . $l( 'contact', 'Contact' ); // phpcs:ignore ?></ul></div><!-- /wp:html -->
<!-- wp:html --><div><h2>Comanda ta</h2><ul><?php echo ( function_exists( 'mro_activ' ) && mro_activ( 'urmarire' ) ? $l( 'unde-e-comanda-mea', 'Unde e comanda mea' ) : '' ) . $l( 'cont', 'Contul meu' ) . ( function_exists( 'mro_activ' ) && mro_activ( 'favorite' ) ? $l( 'favorite', 'Favorite' ) : '' ) . $l( 'livrare', 'Livrare' ) . $l( 'retur-si-rambursare', 'Retur și rambursare' ) . $l( 'intrebari-frecvente', 'Întrebări frecvente' ); // phpcs:ignore ?></ul></div><!-- /wp:html -->
<!-- wp:html --><div><h2>Legal</h2><ul><?php echo $l( 'termeni-si-conditii', 'Termeni și condiții' ) . $l( 'confidentialitate', 'Confidențialitate' ) . $l( 'cookies', 'Cookies' ) . ( function_exists( 'mro_activ' ) && mro_activ( 'garantie' ) ? $l( 'garantia-legala', 'Garanția legală' ) : '' ); // phpcs:ignore ?></ul></div><!-- /wp:html -->
<!-- wp:html --><?php echo do_shortcode( '[firma_bloc]' ); // phpcs:ignore ?><!-- /wp:html --></div>
<!-- /wp:group -->
<!-- wp:site-title {"level":0,"isLink":false,"style":{"spacing":{"margin":{"top":"var:preset|spacing|50","bottom":"var:preset|spacing|40"}}}} /-->
<!-- wp:magazin-ro/zona {"nume":"subsol"} /--></div>
<!-- /wp:group -->
