<?php defined( 'ABSPATH' ) || exit; ?>
<section class="mro-cookies" aria-label="Setări cookies" data-zile="<?php echo (int) $d['zile']; ?>" data-versiune="<?php echo (int) $d['versiune']; ?>" hidden>
	<p><?php echo esc_html( $d['text'] ); ?> <?php if ( $d['politica'] ) : ?><a href="<?php echo esc_url( $d['politica'] ); ?>">Detalii</a><?php endif; ?></p>
	<fieldset hidden>
		<legend class="mro-ascuns">Categorii de cookies</legend>
		<label><input type="checkbox" checked disabled> Necesare</label>
		<label><input type="checkbox" name="statistica"> Statistică</label>
		<label><input type="checkbox" name="marketing"> Marketing</label>
	</fieldset>
	<div class="mro-cookies__butoane">
		<button type="button" class="mro-buton" data-alege="tot">Accept toate</button>
		<button type="button" class="mro-buton" data-alege="nimic">Refuz toate</button>
		<button type="button" class="mro-link" data-alege="detalii">Aleg eu</button>
		<button type="button" class="mro-buton mro-buton--contur" data-alege="salveaza" hidden>Salvează alegerea</button>
	</div>
</section>
