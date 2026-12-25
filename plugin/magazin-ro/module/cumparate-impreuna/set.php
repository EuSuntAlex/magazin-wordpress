<?php defined( 'ABSPATH' ) || exit; $p = $d['p']; $pr = fn( $q, $r = 0 ) => round( (float) wc_get_price_to_display( $q ) * ( 1 - $r / 100 ), 2 ); ?>
<section class="mro-set" data-produs="<?php echo (int) $p->get_id(); ?>" data-moneda="<?php echo esc_attr( html_entity_decode( get_woocommerce_currency_symbol( mro_valuta() ) ) ); ?>" data-curs="<?php echo esc_attr( mro_valuta() ? mro_curs( mro_valuta() ) : 1 ); ?>" data-zecimale="<?php echo 'HUF' === mro_valuta() ? 0 : 2; ?>">
	<h2>Merg bine împreună</h2>
	<div class="mro-set__lista">
		<label><input type="checkbox" checked disabled data-pret="<?php echo esc_attr( $pr( $p ) ); ?>"><?php echo $p->get_image( 'woocommerce_thumbnail' ); // phpcs:ignore ?><span>Acest produs</span></label>
		<?php foreach ( $d['l'] as $q ) : ?><label><input type="checkbox" checked value="<?php echo (int) $q->get_id(); ?>" data-pret="<?php echo esc_attr( $pr( $q, $d['proc'] ) ); ?>"><?php echo $q->get_image( 'woocommerce_thumbnail' ); // phpcs:ignore ?><span><?php echo esc_html( $q->get_name() ); ?><br><?php echo $d['proc'] ? wc_format_sale_price( $pr( $q ), $pr( $q, $d['proc'] ) ) : wc_price( $pr( $q ) ); // phpcs:ignore ?></span></label><?php endforeach; ?>
	</div>
	<p class="mro-rand"><strong data-total></strong><button type="button" class="mro-buton">Adaugă setul în coș</button></p><p class="mro-mesaj" role="status" hidden></p>
</section>
