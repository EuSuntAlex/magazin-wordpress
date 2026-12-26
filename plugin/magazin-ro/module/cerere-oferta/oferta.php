<?php
/** Oferta, cum o vede clientul din linkul primit pe email. $d: r = cererea, nu = de ce nu se mai poate comanda. */
defined( 'ABSPATH' ) || exit; $r = $d['r']; list( $t, $net, $tr ) = mro_oferta_suma( $r ); $tva = $net < $t - 0.004;
$rand = fn( string $n, string $v, string $c = '' ) => '<tr' . ( $c ? " class=\"$c\"" : '' ) . "><th scope=\"row\" colspan=\"3\">$n</th><td>$v</td></tr>"; ?>
<div class="mro-oferta-pag">
	<p class="mro-oferta-pag__cui">Oferta <?php echo (int) $r->id; ?> pentru <strong><?php echo esc_html( $r->firma ?: $r->nume ); ?></strong></p>
	<?php if ( $d['nu'] ) : ?><p class="mro-oferta-pag__nu"><?php echo esc_html( $d['nu'] ); ?></p><?php endif; ?>
	<table class="mro-tabel"><thead><tr><th scope="col">Produs</th><th scope="col">Bucăți</th><th scope="col">Preț pe bucată</th><th scope="col">Total</th></tr></thead><tbody>
	<?php foreach ( $r->linii as $l ) : $p = wc_get_product( $l['p'] ); list( $s ) = mro_oferta_linie_suma( $l ); ?>
		<tr><td class="mro-oferta-pag__produs"><?php echo $p ? $p->get_image( 'woocommerce_gallery_thumbnail' ) . '<a href="' . esc_url( $p->get_permalink() ) . '">' . esc_html( $p->get_name() ) . '</a>' : esc_html( $l['nume'] ); // phpcs:ignore ?></td><td data-e="Bucăți"><?php echo (int) $l['q']; ?></td>
			<td data-e="Preț pe bucată"><div><?php echo wc_price( (float) $l['pret'] ); // phpcs:ignore
			if ( $tva ) { echo '<div>' . wc_price( mro_oferta_net( (float) $l['pret'], mro_oferta_cote( $p ?: null ) ) ) . ' fără TVA</div>'; } // phpcs:ignore ?></div></td><td data-e="Total"><?php echo wc_price( $s ); // phpcs:ignore ?></td></tr>
	<?php endforeach; ?></tbody><tfoot><?php
	echo $rand( 'Produse', wc_price( $t ) ) . $rand( 'Transport', null === $tr ? 'Se calculează la comandă' : ( $tr > 0 ? wc_price( $tr ) : 'Gratuit' ) ) . ( null === $tr ? '' : $rand( 'Total', wc_price( $t + $tr ), 'mro-oferta-pag__total' ) ) . ( $tva ? $rand( 'Produse, fără TVA', wc_price( $net ) ) : '' ); // phpcs:ignore ?></tfoot></table>
	<?php if ( $r->nota ) : ?><p class="mro-oferta-pag__nota notranslate"><?php echo nl2br( esc_html( $r->nota ) ); ?></p><?php endif; ?>
	<?php if ( ! $d['nu'] ) : ?>
	<p>Oferta e valabilă până pe <strong><?php echo esc_html( mro_oferta_pana( $r ) ); ?></strong>. După ce o accepți, alegi livrarea și plata.</p>
	<p class="mro-rand mro-oferta-pag__jos"><button type="button" class="mro-buton" data-mro-accept="<?php echo esc_attr( mro_oferta_semn( $r ) ); ?>">Accept și comand</button><button type="button" class="mro-buton mro-buton--contur" onclick="print()">Tipărește</button></p><p class="mro-mesaj" role="status" hidden></p>
	<?php endif; ?>
	<p><?php echo mro_firma( 'telefon' ) ? 'Ai o întrebare? Sună la <a href="tel:' . esc_attr( preg_replace( '/[^\d+]/', '', mro_firma( 'telefon' ) ) ) . '">' . esc_html( mro_firma( 'telefon' ) ) . '</a> sau răspunde la emailul cu oferta.' : 'Ai o întrebare? Răspunde la emailul cu oferta.'; ?></p>
</div>
