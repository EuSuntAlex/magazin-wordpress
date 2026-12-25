<?php defined( 'ABSPATH' ) || exit; ?>
<form class="mro-oferta" data-mro-trimite="oferta"><input type="hidden" name="produs" value="<?php echo (int) $d['p']->get_id(); ?>">
	<h2>Cere ofertă</h2>
	<div class="mro-rand"><label>Numele tău<input class="mro-camp" name="nume" required autocomplete="name"></label><label>Cantitate<input class="mro-camp" type="number" name="cantitate" min="1" value="1"></label></div>
	<div class="mro-rand"><label>Email<input class="mro-camp" type="email" name="email" required autocomplete="email"></label><label>Telefon<input class="mro-camp" type="tel" name="telefon" autocomplete="tel"></label></div>
	<label>Detalii<textarea class="mro-camp" name="mesaj" rows="3" maxlength="2000"></textarea></label>
	<input class="mro-capcana" name="site_web" tabindex="-1" autocomplete="off" aria-hidden="true">
	<button class="mro-buton" type="submit">Trimite cererea</button><p class="mro-mesaj" role="status" hidden></p></form>
