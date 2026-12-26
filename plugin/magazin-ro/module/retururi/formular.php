<?php
/**
 * Formularul de retragere, in locul celui din WooCommerce. Campurile, butoanele si clasele lui raman, ca verificarea si trimiterea sa mearga la fel.
 * $d: variabilele sablonului WooCommerce plus „o” (comanda gasita sau null).
 */
defined( 'ABSPATH' ) || exit;
$o = $d['o']; $e = 'esc_html'; $w = fn( $t ) => esc_html__( $t, 'woocommerce' ); // phpcs:ignore
$x = $o ? mro_retur_completat( $o ) : array(); $cheie = $o ? '<input type="hidden" name="retur" value="' . esc_attr( explode( 'retur=', mro_retur_url( $o ) )[1] ) . '"><input type="hidden" name="mro_r_pas" value="1">' : '';
$buton = fn( $v, $t, $c = '' ) => '<button type="submit" class="mro-buton ' . $c . '" name="' . esc_attr( $d['action_field'] ) . '" value="' . esc_attr( $v ) . '">' . $t . '</button>';
$jeton = wp_nonce_field( $d['nonce_action'], $d['nonce_field'], true, false ); $pasi = fn( int $n ) => '<ol class="mro-retur-pasi">' . implode( '', array_map( fn( $i, $t ) => '<li' . ( $i === $n ? ' class="acum" aria-current="step"' : '' ) . '>' . $t . '</li>', array( 1, 2, 3 ), array( 'Comanda', 'Ce returnezi', 'Confirmă' ) ) ) . '</ol>';
$inceput = '<form class="woocommerce-OrderWithdrawalForm mro-retur-form" action="' . esc_url( $d['form_action_url'] ) . '" method="post" novalidate>'; ?>
<div class="woocommerce-order-withdrawal-content mro-retur-pagina">
<?php woocommerce_output_all_notices();
if ( 'confirmation' === $d['screen'] ) : ?>
	<h2>Am primit cererea ta</h2>
	<p>Ți-am trimis pe <strong><?php echo $e( $d['data']['email'] ?? '' ); // phpcs:ignore ?></strong> confirmarea, cu data și ora. Păstreaz-o, e dovada retragerii tale.</p>
	<?php if ( $o ) : ?>
		<?php echo mro_retur_stare_html( wc_get_order( $o->get_id() ) ); // phpcs:ignore ?>
		<p>Te anunțăm pe email la fiecare pas. Nu trimite încă produsele: îți scriem întâi adresa și ce pui în colet.</p>
	<?php else : ?>
		<p>Căutăm comanda și îți scriem ce ai de făcut mai departe.</p>
	<?php endif; ?>
	<p><a href="<?php echo esc_url( $d['shop_url'] ); ?>">Înapoi în magazin</a></p>
<?php elseif ( $o && mro_retur_deschis( $o ) ) : // cererea exista deja: arata unde a ajuns ?>
	<h2>Comanda <?php echo $e( $o->get_order_number() ); // phpcs:ignore ?></h2>
	<?php echo mro_retur_stare_html( $o ), mro_retur_iban_html( $o ), function_exists( 'mro_schimb_renunt_html' ) ? mro_schimb_renunt_html( $o ) : ''; // phpcs:ignore ?>
	<p>Vrei să modifici cererea? Scrie-ne la <a href="mailto:<?php echo esc_attr( antispambot( mro_firma( 'email' ) ) ); ?>"><?php echo $e( antispambot( mro_firma( 'email' ) ) ); // phpcs:ignore ?></a>.</p>
<?php elseif ( 'review' === $d['screen'] ) : $schimb = $o && $x['schimb'] && ! mro_retur_pe_bani( $x, $x['n'] ); // doar schimburi: fara retragere din contract ?>
	<?php echo $pasi( 3 ); // phpcs:ignore ?>
	<p><?php echo $schimb ? 'Încă nu am trimis nimic. Cererea pleacă atunci când apeși „Trimite cererea de schimb”.' : $w( 'Nothing has been sent yet. Your withdrawal is submitted when you select "Confirm withdrawal".' ); // phpcs:ignore ?></p>
	<dl class="mro-retur-rezumat">
	<?php $l = array( 'Comanda' => $d['data']['order_number'] );
	if ( $o ) {
		$l += array( 'Returnezi' => implode( "\n", mro_retur_lista( $o, $x['n'], $x['schimb'] ) ), 'Banii' => $schimb ? '' : ( $x['iban'] ? 'în contul ' . mro_retur_iban_scris( $x['iban'] ) . ( $x['titular'] ? ", {$x['titular']}" : '' ) : ( mro_retur_cere_iban( $o ) && 'cod' === $o->get_payment_method() ? 'Nu ai scris IBAN-ul. Poți trimite cererea și fără el; ți-l cerem pe email, ca să îți putem da banii.' : ( $o->get_date_paid() ? mro_retur_unde( $o, array( 'iban' => '' ) ) : 'Nu ai plătit încă nimic.' ) ) ), 'Ne-ai scris' => $x['detalii'] );
	} else { foreach ( $d['review_rows'] as $r ) { $l[ $r['label'] ] = $r['value']; } }
	$l['Confirmarea vine pe'] = $d['data']['email']; foreach ( array_filter( $l ) as $k => $v ) { echo '<div><dt>' . $e( $k ) . '</dt><dd>' . nl2br( $e( $v ) ) . '</dd></div>'; } // phpcs:ignore ?>
	</dl>
	<?php echo $inceput; // phpcs:ignore
	if ( $o ) { echo $cheie; foreach ( $x['n'] as $id => $n ) { echo '<input type="hidden" name="mro_r[' . (int) $id . '][da]" value="1"><input type="hidden" name="mro_r[' . (int) $id . '][n]" value="' . (int) $n . '">' . ( isset( $x['schimb'][ $id ] ) ? '<input type="hidden" name="mro_r[' . (int) $id . '][schimb]" value="' . (int) $x['schimb'][ $id ] . '">' : '' ); } foreach ( array( 'iban', 'titular', 'detalii' ) as $k ) { echo '<input type="hidden" name="mro_r_' . $k . '" value="' . esc_attr( $x[ $k ] ) . '">'; } } // phpcs:ignore
	else { echo '<input type="hidden" name="mro_r_fara" value="1">'; foreach ( $d['hidden_fields'] as $f ) { echo '<input type="hidden" name="' . esc_attr( $f['name'] ) . '" value="' . esc_attr( $f['value'] ) . '">'; } } // phpcs:ignore ?>
	<p class="mro-retur-butoane"><?php echo $jeton, $buton( $d['action_confirm'], $schimb ? 'Trimite cererea de schimb' : $w( 'Confirm withdrawal' ) ), $buton( $d['action_edit'], 'Modifică', 'mro-buton--contur' ); // phpcs:ignore ?></p></form>
<?php elseif ( $o ) : $toate = mro_retur_ramase( $o ); $ram = mro_retur_de_cerut( $o ); $deloc = array_diff_key( $toate, $ram ); // comanda gasita: produsele de bifat ?>
	<h2>Comanda <?php echo $e( $o->get_order_number() . ( $o->get_date_created() ? ' din ' . mro_retur_zi( $o->get_date_created()->getTimestamp() ) : '' ) ); // phpcs:ignore ?></h2>
	<?php echo $pasi( 2 ); // phpcs:ignore
	$alege = array(); if ( function_exists( 'mro_schimb_alege' ) ) { foreach ( $ram as $id => $n ) { $alege[ $id ] = mro_schimb_alege( $o, $id, $x['schimb'][ $id ] ?? 0 ); } }
	$nu = ''; foreach ( $deloc as $id => $n ) { $nu .= '<li>' . $e( wp_strip_all_tags( $o->get_item( $id )->get_name() ) ) . ( $n > 1 ? ' × ' . (int) $n : '' ) . '<small>' . $e( mro_retur_deloc( $o, $id ) ) . '</small></li>'; }
	$defect = '<p>Are un defect? Garanția legală rămâne valabilă: scrie-ne la <a href="mailto:' . esc_attr( antispambot( mro_firma( 'email' ) ) ) . '">' . $e( antispambot( mro_firma( 'email' ) ) ) . '</a>.</p>';
	if ( ! $toate ) : ?><p>Nu a mai rămas niciun produs de returnat din comanda asta.</p><?php elseif ( ! $ram ) : ?><p>Ce a rămas în comanda asta nu se poate returna dacă te răzgândești.</p><ul class="mro-retur-deloc"><?php echo $nu; // phpcs:ignore ?></ul><?php echo $defect; // phpcs:ignore ?><?php else : ?>
	<p><?php echo array_filter( $alege ) ? 'Bifează ce vrei să returnezi sau să schimbi. Nu trebuie să ne spui de ce.' : 'Bifează ce vrei să returnezi. Nu trebuie să ne spui de ce.'; ?></p>
	<?php echo $inceput, $cheie; // phpcs:ignore ?>
	<fieldset class="mro-retur-produse"><legend class="mro-ascuns">Produse</legend>
	<?php if ( count( $ram ) > 1 ) : ?><label class="mro-retur-tot"><input type="checkbox" id="mro-r-tot" name="mro_r_tot" value="1" <?php checked( $x['n'] && mro_retur_tot( $o, $x['n'] ) ); ?>> <span><?php echo $deloc ? 'Tot ce se poate returna' : 'Toată comanda'; ?></span></label><?php endif;
	foreach ( $ram as $id => $n ) : $i = $o->get_item( $id ); $p = $i->get_product(); $da = isset( $x['n'][ $id ] ) || ( 1 === count( $ram ) && ! isset( $_POST['mro_r_pas'] ) ); // phpcs:ignore ?>
		<div class="mro-retur-rand"><label><input type="checkbox" name="mro_r[<?php echo (int) $id; ?>][da]" value="1" <?php checked( $da ); ?>><?php echo $p ? wp_kses_post( $p->get_image( 'thumbnail', array( 'alt' => '' ) ) ) : ''; ?><span><?php echo $e( wp_strip_all_tags( $i->get_name() ) ); // phpcs:ignore ?></span></label>
		<?php if ( $n > 1 ) : ?><label class="mro-retur-cate"><span class="mro-ascuns">Câte bucăți</span><select class="mro-camp" name="mro_r[<?php echo (int) $id; ?>][n]"><?php for ( $k = 1; $k <= $n; $k++ ) { echo '<option value="' . (int) $k . '"' . selected( $k, $x['n'][ $id ] ?? $n, false ) . '>' . (int) $k . ' buc.</option>'; } ?></select></label><?php endif; echo $alege[ $id ] ?? ''; // phpcs:ignore ?></div>
	<?php endforeach; ?></fieldset>
	<?php if ( $nu ) { echo '<ul class="mro-retur-deloc">' . $nu . '</ul>' . $defect; } // phpcs:ignore ?>
	<?php if ( mro_retur_cere_iban( $o ) ) { echo mro_retur_campuri_iban( $o, 'mro_r_iban', 'mro_r_titular', $x['iban'], $x['titular'] ); } elseif ( 'card' === mro_retur_cale( $o ) && $o->get_date_paid() ) { echo '<p class="mro-retur-bani">Banii se întorc pe cardul cu care ai plătit.</p>'; } elseif ( 'credit' === mro_retur_cale( $o ) && $o->get_date_paid() ) { echo '<p class="mro-retur-bani">Ai plătit în rate prin tbi bank, deci banii se întorc la ei, iar creditul ți se închide sau scade.</p>'; } // phpcs:ignore ?>
	<p><label for="mro-r-detalii">Vrei să ne spui ceva? (opțional)</label><textarea class="mro-camp" id="mro-r-detalii" name="mro_r_detalii" rows="3" maxlength="1000"><?php echo esc_textarea( $x['detalii'] ); ?></textarea></p>
	<p class="mro-retur-butoane"><?php echo $jeton, $buton( $d['action_review'], $w( 'Continue to review' ) ); // phpcs:ignore ?></p></form>
	<?php endif; echo mro_retur_stare_html( $o ); // retururile dinainte, daca sunt; phpcs:ignore ?>
<?php else : $cautat = 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ); $camp = fn( $k, $t, $tip, $a ) => '<p><label for="order_withdrawal_' . $k . '">' . $t . '</label><input class="mro-camp" type="' . $tip . '" id="order_withdrawal_' . $k . '" name="order_withdrawal_' . $k . '" value="' . esc_attr( $d['data'][ $k ] ?? '' ) . '" autocomplete="' . $a . '" required' . ( isset( $d['errors'][ $k ] ) ? ' aria-invalid="true"' : '' ) . '></p>'; ?>
	<p>Scrie numărul comenzii și emailul cu care ai comandat. Numărul e în subiectul emailului de confirmare.</p>
	<?php echo $pasi( 1 ), $inceput; // phpcs:ignore
	if ( $cautat && ! empty( $d['data']['order_number'] ) ) : ?>
	<p class="mro-mesaj" data-tip="rau" role="alert">Nu găsim comanda <?php echo $e( $d['data']['order_number'] ); // phpcs:ignore ?> cu emailul <?php echo $e( $d['data']['email'] ); // phpcs:ignore ?>. Verifică-le și apasă din nou „Caută comanda”. Dacă sunt bune, completează mai jos și trimite cererea oricum.</p>
	<?php endif;
	echo $camp( 'order_number', 'Numărul comenzii', 'text', 'off' ), $camp( 'email', 'Emailul', 'email', 'email' ); // phpcs:ignore
	if ( $cautat && ! empty( $d['data']['order_number'] ) ) : // fara comanda gasita, cererea se poate trimite oricum: dreptul de retragere nu tine de cautarea noastra ?>
	<p class="mro-retur-butoane"><?php echo $buton( $d['action_edit'], 'Caută comanda' ); // phpcs:ignore ?></p>
	<details class="mro-retur-fara"<?php echo $d['errors'] ? ' open' : ''; ?>><summary>Trimite cererea fără să găsim comanda</summary><input type="hidden" name="order_withdrawal_withdrawal_type" value="specific_items_only">
	<?php echo $camp( 'first_name', 'Prenumele', 'text', 'given-name' ), $camp( 'last_name', 'Numele', 'text', 'family-name' ); // phpcs:ignore ?>
	<p><label for="order_withdrawal_additional_details">Ce returnezi</label><textarea class="mro-camp" id="order_withdrawal_additional_details" name="order_withdrawal_additional_details" rows="3"><?php echo esc_textarea( $d['data']['additional_details'] ?? '' ); ?></textarea></p>
	<p class="mro-retur-butoane"><button type="submit" class="mro-buton mro-buton--contur" name="mro_r_fara" value="1">Continuă</button></p></details>
	<?php else : ?><p class="mro-retur-butoane"><?php echo $buton( $d['action_edit'], 'Caută comanda' ); // phpcs:ignore ?></p><?php endif; ?>
	<?php echo $jeton; // phpcs:ignore ?></form>
<?php endif; ?>
</div>
