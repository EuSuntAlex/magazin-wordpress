<?php defined( 'ABSPATH' ) || exit; $u = wp_get_current_user(); ?>
<section class="mro-intrebari"><h2>Întrebări despre produs</h2>
	<?php foreach ( $d['l'] as $x ) : ?><details><summary><?php echo esc_html( $x->intrebare ); ?></summary><p><?php echo nl2br( esc_html( $x->raspuns ) ); ?></p></details><?php endforeach; ?>
	<details class="mro-intrebari__form"><summary>Pune o întrebare</summary>
		<form data-mro-trimite="intrebare"><input type="hidden" name="produs" value="<?php echo (int) $d['p']->get_id(); ?>">
			<div class="mro-rand"><label>Numele tău<input class="mro-camp" name="nume" required autocomplete="name" value="<?php echo esc_attr( $u->display_name ); ?>"></label><label>Email (nu apare pe site)<input class="mro-camp" type="email" name="email" required autocomplete="email" value="<?php echo esc_attr( $u->user_email ); ?>"></label></div>
			<label>Întrebarea<textarea class="mro-camp" name="intrebare" rows="3" required minlength="5" maxlength="1000"></textarea></label>
			<input class="mro-capcana" name="site_web" tabindex="-1" autocomplete="off" aria-hidden="true">
			<button class="mro-buton" type="submit">Trimite întrebarea</button><p class="mro-mesaj" role="status" hidden></p></form>
	</details>
</section>
