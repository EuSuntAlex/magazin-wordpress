<?php
/** Datele celui care cere oferta, aceleasi pe produs si in pagina cererii. */
defined( 'ABSPATH' ) || exit; $c = is_user_logged_in() ? WC()->customer : null; $v = fn( string $x ) => $c ? esc_attr( (string) $c->{"get_billing_$x"}() ) : ''; ?>
<div class="mro-rand"><label>Numele tău<input class="mro-camp" name="nume" required autocomplete="name" maxlength="100" value="<?php echo $c ? esc_attr( trim( $c->get_billing_first_name() . ' ' . $c->get_billing_last_name() ) ?: trim( $c->get_first_name() . ' ' . $c->get_last_name() ) ) : ''; ?>"></label><label>Email<input class="mro-camp" type="email" name="email" required autocomplete="email" value="<?php echo $v( 'email' ); // phpcs:ignore ?>"></label></div>
<div class="mro-rand"><label>Telefon<input class="mro-camp" type="tel" name="telefon" autocomplete="tel" maxlength="40" value="<?php echo $v( 'phone' ); // phpcs:ignore ?>"></label></div>
<div class="mro-rand"><label>Firma (opțional)<input class="mro-camp" name="firma" autocomplete="organization" maxlength="120" value="<?php echo $v( 'company' ); // phpcs:ignore ?>"></label><label>CUI (opțional)<input class="mro-camp" name="cui" maxlength="20" value="<?php echo $c ? esc_attr( (string) get_user_meta( $c->get_id(), 'billing_cui', true ) ) : ''; ?>"></label></div>
<label>Detalii<textarea class="mro-camp" name="mesaj" rows="3" maxlength="2000"></textarea></label>
<input class="mro-capcana" name="site_web" tabindex="-1" autocomplete="off" aria-hidden="true">
<button class="mro-buton" type="submit">Trimite cererea</button>
