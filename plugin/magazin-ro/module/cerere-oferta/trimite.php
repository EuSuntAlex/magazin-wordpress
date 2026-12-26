<?php
/** Pagina cererii: produsele stranse in browser si datele clientului. Randurile vin prin cererea oferta_lista. */
defined( 'ABSPATH' ) || exit; ?>
<div class="mro-cerere">
	<div class="mro-cerere__lista" aria-live="polite"></div>
	<div class="mro-cerere__gol" hidden><p>Încă nu ai ales niciun produs. Pe pagina unui produs, apasă „Adaugă la cerere și mai alege”.</p><p><a class="mro-buton" href="<?php echo esc_url( wc_get_page_permalink( 'shop' ) ); ?>">Vezi produsele</a></p></div>
	<p class="mro-cerere__gata" role="status" hidden></p>
	<form class="mro-oferta" data-mro-trimite="oferta" hidden><input type="hidden" name="linii" value=""><h2>Unde îți trimitem oferta</h2><?php echo mro_sablon( 'cerere-oferta', 'date' ); // phpcs:ignore ?><p class="mro-mesaj" role="status" hidden></p></form>
</div>
