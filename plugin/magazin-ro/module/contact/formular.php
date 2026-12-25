<?php defined( 'ABSPATH' ) || exit; ?>
<form class="mro-contact" data-mro-trimite="contact"><input type="hidden" name="ora" value="<?php echo (int) time(); ?>">
	<div class="mro-rand"><label>Numele tău<input class="mro-camp" name="nume" required autocomplete="name"></label><label>Telefon (opțional)<input class="mro-camp" type="tel" name="telefon" autocomplete="tel"></label></div>
	<label>Email<input class="mro-camp" type="email" name="email" required autocomplete="email"></label>
	<label>Mesaj<textarea class="mro-camp" name="mesaj" rows="6" required minlength="5"></textarea></label>
	<input class="mro-capcana" name="site_web" tabindex="-1" autocomplete="off" aria-hidden="true">
	<button class="mro-buton" type="submit">Trimite mesajul</button><p class="mro-mesaj" role="status" hidden></p></form>
