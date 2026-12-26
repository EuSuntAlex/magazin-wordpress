<?php defined( 'ABSPATH' ) || exit; $c = $d['c']; ?>
<form class="mro-cont-firma__forma" data-mro-trimite="cont_firma">
	<div class="mro-rand"><label>Denumirea firmei<input class="mro-camp" name="firma" required autocomplete="organization" maxlength="120" value="<?php echo esc_attr( $c->get_billing_company() ); ?>"></label><label>CUI<input class="mro-camp" name="cui" required maxlength="20" value="<?php echo esc_attr( (string) get_user_meta( $d['u'], 'billing_cui', true ) ); ?>"></label></div>
	<label>Telefon<input class="mro-camp" type="tel" name="telefon" autocomplete="tel" maxlength="40" value="<?php echo esc_attr( $c->get_billing_phone() ); ?>"></label>
	<label>Ce vrei să cumperi, pe scurt (opțional)<textarea class="mro-camp" name="mesaj" rows="3" maxlength="1000"></textarea></label>
	<button class="mro-buton" type="submit">Trimite cererea</button><p class="mro-mesaj" role="status" hidden></p>
</form>
