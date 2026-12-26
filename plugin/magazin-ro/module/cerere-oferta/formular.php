<?php
/** Pe pagina produsului: cererea trimisa pe loc sau produsul pus langa altele. $d: p. */
defined( 'ABSPATH' ) || exit; $p = $d['p']; ?>
<form class="mro-oferta" data-mro-trimite="oferta"<?php echo $p->is_type( 'variable' ) ? ' data-variante' : ''; ?>><input type="hidden" name="produs" value="<?php echo (int) $p->get_id(); ?>"><input type="hidden" name="varianta" value="">
	<h2>Cere ofertă</h2>
	<label class="mro-oferta__cate">Cantitate<input class="mro-camp" type="number" name="cantitate" min="1" max="99999" value="1" inputmode="numeric"></label>
	<p class="mro-oferta__alte"><button type="button" class="mro-buton mro-buton--contur" data-mro-la-cerere>Adaugă la cerere și mai alege</button></p>
	<div class="mro-oferta__date"><?php echo mro_sablon( 'cerere-oferta', 'date' ); // phpcs:ignore ?></div>
	<p class="mro-mesaj" role="status" hidden></p>
	<p class="mro-oferta__lista" hidden><a class="mro-buton" href="<?php echo esc_url( mro_pagina_url( 'cerere-oferta' ) ); ?>">Vezi cererea și trimite-o</a></p></form>
