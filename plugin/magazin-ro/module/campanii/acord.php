<?php
/**
 * Acordul clientului: bifa pentru SMS de la comanda (nebifata, separata de cea pentru email), alegerile din cont si pagina „Nu mai vreau mesaje”, unde
 * iese de peste tot cu telefonul sau cu emailul, fara cont. Retragerea trebuie sa fie la fel de usoara ca acordul (GDPR, art. 7 alin. (3)).
 */
defined( 'ABSPATH' ) || exit;
if ( function_exists( 'mro_camp_telefon' ) ) { return; }

/** „0722 123 456” => „+40722123456”. '' daca nu e un numar care primeste SMS: din Romania, doar mobil. */
function mro_camp_telefon( string $t, string $tara = 'RO' ): string {
	$t = (string) preg_replace( array( '/[^\d+]/', '/^00/', '/(?<=.)\+/' ), array( '', '+', '' ), $t ); if ( '' === $t ) { return ''; }
	if ( '+' !== $t[0] ) { $c = WC()->countries->get_country_calling_code( $tara ?: 'RO' ); $c = ltrim( (string) ( is_array( $c ) ? reset( $c ) : $c ), '+' ); $t = '+' . ( $c && str_starts_with( $t, $c ) && strlen( $t ) > 10 ? $t : $c . ltrim( $t, '0' ) ); }
	return preg_match( str_starts_with( $t, '+40' ) ? '/^\+407\d{8}$/' : '/^\+[1-9]\d{8,14}$/', $t ) ? $t : '';
}
/** +40722123456 => 0722 123 456; un numar strain ramane cum e. */
function mro_camp_telefon_scris( string $t ): string { return preg_match( '/^\+40(7\d\d)(\d{3})(\d{3})$/', $t, $m ) ? "0{$m[1]} {$m[2]} {$m[3]}" : $t; }

/** Scrie acordul, cu data si locul de unde a venit. Numarul nou il inlocuieste pe cel vechi. */
function mro_camp_sms_pune( string $email, string $telefon, string $sursa, string $tara = 'RO' ): bool {
	$t = mro_camp_telefon( $telefon, $tara ); if ( ! $t || ! is_email( $email ) ) { return false; }
	mro_camp_marcheaza( $email, array( 'telefon' => $t, 'sms' => 1, 'sms_cand' => current_time( 'mysql', true ), 'sms_sursa' => mb_substr( $sursa, 0, 60 ) ) ); return true;
}

function mro_camp_bifa(): void {
	if ( ! mro_camp_sms() || ( is_user_logged_in() && (int) ( mro_camp_rand( wp_get_current_user()->user_email )->sms ?? 0 ) ) ) { return; }
	echo '<p class="form-row mro-nl-bifa"><label class="checkbox"><input type="checkbox" name="mro_sms" value="1"' . checked( mro_bifa( 'mro_sms' ), true, false ) . '> Vreau oferte pe SMS (opțional)</label></p>';
}
function mro_camp_din_comanda( $id, $d, $o ): void { if ( mro_camp_sms() && ! empty( $_POST['mro_sms'] ) ) { mro_camp_sms_pune( $o->get_billing_email(), $o->get_billing_phone(), 'Comanda ' . $o->get_order_number(), $o->get_billing_country() ); } } // phpcs:ignore

/** In cont, la datele lui: ce mesaje primeste. SMS-ul apare doar daca are un telefon in cont. */
function mro_camp_in_cont(): void {
	$u = wp_get_current_user(); $r = mro_camp_rand( $u->user_email ); $tel = $r && (int) $r->sms ? $r->telefon : mro_camp_telefon( (string) get_user_meta( $u->ID, 'billing_phone', true ), (string) get_user_meta( $u->ID, 'billing_country', true ) );
	$email = function_exists( 'mro_newsletter_aboneaza' ) && mro_activ( 'newsletter' ); $sms = mro_camp_sms() && $tel; if ( ! $email && ! $sms ) { return; }
	$b = fn( string $n, bool $da, string $t ) => '<p class="form-row"><label class="checkbox"><input type="checkbox" name="' . $n . '" value="1"' . checked( $da, true, false ) . '> ' . $t . '</label></p>';
	echo '<fieldset class="mro-camp-cont"><legend>Ce îți trimitem</legend><input type="hidden" name="mro_vrea" value="' . esc_attr( ( $email ? 'e' : '' ) . ( $sms ? 's' : '' ) ) . '">' . ( $email ? $b( 'mro_vrea_email', mro_camp_abonat( $u->user_email ), 'Noutăți și oferte pe email' ) : '' ) . ( $sms ? $b( 'mro_vrea_sms', (bool) ( $r->sms ?? 0 ), 'Oferte pe SMS, la ' . esc_html( mro_camp_telefon_scris( $tel ) ) ) : '' ) . '</fieldset>'; // phpcs:ignore
}
/** @param string $vechi Emailul de dinainte de salvare: cu alta adresa, cea veche nu mai primeste nimic. */
function mro_camp_din_cont( int $id, string $vechi = '' ): void {
	$ce = mro_cere( 'mro_vrea' ); $u = get_userdata( $id ); if ( ! $u || '' === $ce ) { return; } $e = $u->user_email; $are = $vechi && $vechi !== $e ? mro_camp_rand( $vechi ) : mro_camp_rand( $e );
	if ( $vechi && $vechi !== $e ) { mro_camp_scoate( $vechi ); }
	if ( str_contains( $ce, 'e' ) && function_exists( 'mro_newsletter_aboneaza' ) ) {
		$da = mro_bifa( 'mro_vrea_email' ); $e_abonat = mro_camp_abonat( $e );
		if ( $da && ! $e_abonat ) { mro_newsletter_aboneaza( $e, 'cont' ); wc_add_notice( 'Ți-am trimis un email. Confirmă abonarea din el.' ); }
		if ( ! $da && $e_abonat ) { global $wpdb; $wpdb->update( $wpdb->prefix . 'mro_abonati', array( 'stare' => 'dezabonat' ), array( 'email' => $e ) ); do_action( 'mro_abonat', $e ); wc_add_notice( 'Nu îți mai trimitem oferte pe email.' ); }
	}
	if ( str_contains( $ce, 's' ) ) {
		$da = mro_bifa( 'mro_vrea_sms' ); $r = mro_camp_rand( $e ); $avea = (int) ( $r->sms ?? 0 );
		if ( $da && ! $avea ) { mro_camp_sms_pune( $e, $are && (int) $are->sms ? $are->telefon : (string) get_user_meta( $id, 'billing_phone', true ), 'Contul clientului', (string) get_user_meta( $id, 'billing_country', true ) ); }
		if ( ! $da && $avea ) { mro_camp_marcheaza( $e, array( 'sms' => 0 ) ); wc_add_notice( 'Nu îți mai trimitem oferte pe SMS.' ); }
	}
}

/** Pagina „Nu mai vreau mesaje”. Raspunsul e acelasi si cand nu era pe lista: altfel oricine ar afla cine e abonat. */
function mro_camp_stop_html(): string {
	return '<form class="mro-stop" data-mro-trimite="stop_mesaje"><p>Scrie numărul de telefon sau adresa de email și nu îți mai trimitem oferte. Mesajele despre comenzile tale vin în continuare.</p><div class="mro-rand"><label class="mro-ascuns" for="mro-stop">Telefon sau email</label><input class="mro-camp" id="mro-stop" name="cine" required maxlength="190" autocomplete="email" placeholder="Telefon sau email"><button type="submit" class="mro-buton">Nu îmi mai trimiteți</button></div><input class="mro-capcana" name="site_web" tabindex="-1" autocomplete="off" aria-hidden="true"><p class="mro-mesaj" role="status" hidden></p></form>';
}
function mro_camp_stop() {
	$c = trim( mro_cere( 'cine' ) ); $e = str_contains( $c, '@' ) ? strtolower( sanitize_email( $c ) ) : mro_camp_telefon( $c ); if ( ! $e ) { return new WP_Error( 'cine', 'Scrie un număr de mobil sau o adresă de email.' ); }
	if ( mro_prea_des( 'stop_mesaje', 10, HOUR_IN_SECONDS ) ) { return new WP_Error( 'des', 'Prea multe încercări. Revino peste o oră.' ); }
	if ( ! mro_cere( 'site_web' ) ) { mro_camp_scoate( $e ); } return array( 'mesaj' => 'Gata, nu îți mai trimitem oferte.' );
}
