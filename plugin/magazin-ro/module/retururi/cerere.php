<?php
/**
 * Cererea clientului, pe pagina de retragere din WooCommerce. Aici formularul primeste comanda, produsele de bifat si IBAN-ul; trimiterea, emailul cu data
 * si ora si nota din comanda raman ale WooCommerce. Cererea ajunge la el completata din comanda, deci clientul nu mai scrie nimic a doua oara.
 */
defined( 'ABSPATH' ) || exit;
if ( function_exists( 'mro_retur_ceruta' ) ) { return; }

/** Comanda din linkul semnat sau, fara el, din numarul si emailul scrise in formular. */
function mro_retur_ceruta(): ?WC_Order {
	static $r = false; if ( false !== $r ) { return $r; } $r = null;
	if ( preg_match( '/^(\d+)-([a-f0-9]{24})$/', mro_cere( 'retur' ), $m ) ) { $o = hash_equals( mro_semneaza( "retur|$m[1]" ), $m[2] ) ? wc_get_order( (int) $m[1] ) : null; return $r = $o instanceof WC_Order ? $o : null; }
	$n = ltrim( trim( mro_cere( 'order_withdrawal_order_number' ) ), '# ' ); $e = sanitize_email( mro_cere( 'order_withdrawal_email' ) ); if ( '' === $n || ! $e || mro_prea_des( 'retur', 20, 10 * MINUTE_IN_SECONDS ) ) { return null; }
	foreach ( wc_get_orders( array( 'type' => 'shop_order', 'billing_email' => $e, 'limit' => 100, 'orderby' => 'id', 'order' => 'DESC' ) ) as $o ) { if ( (string) $o->get_order_number() === $n ) { return $r = $o; } }
	return null;
}

/** Ce a completat clientul: [n => [rand => bucati], iban, titular, detalii]. Fara nimic bifat, n e gol. */
function mro_retur_completat( WC_Order $o ): array {
	$b = isset( $_POST['mro_r'] ) && is_array( $_POST['mro_r'] ) ? wp_unslash( $_POST['mro_r'] ) : array(); $q = array(); // phpcs:ignore
	foreach ( $b as $id => $x ) { if ( is_array( $x ) && ! empty( $x['da'] ) ) { $q[ $id ] = $x['n'] ?? PHP_INT_MAX; } }
	if ( mro_cere( 'mro_r_tot' ) || ( ! isset( $_POST['mro_r_pas'] ) && 'full_order' === mro_cere( 'order_withdrawal_withdrawal_type' ) ) ) { $q = mro_retur_ramase( $o ); } // phpcs:ignore
	return array( 'n' => mro_retur_ales( $o, $q ), 'iban' => mro_retur_iban_curat( mro_cere( 'mro_r_iban' ) ), 'titular' => mb_substr( mro_cere( 'mro_r_titular' ), 0, 120 ), 'detalii' => mb_substr( sanitize_textarea_field( wp_unslash( is_scalar( $_POST['mro_r_detalii'] ?? '' ) ? $_POST['mro_r_detalii'] ?? '' : '' ) ), 0, 1000 ) ); // phpcs:ignore
}

/** Inainte ca WooCommerce sa citeasca cererea: campurile lui se completeaza din comanda, iar produsele bifate devin textul cererii. Din IBAN pleaca pe email doar coada. */
function mro_retur_pregateste(): void {
	if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) { return; }
	$pune = function ( string $k, string $v ) { $_POST[ 'order_withdrawal_' . $k ] = wp_slash( $v ); }; $o = mro_retur_ceruta(); $edit = fn() => $_POST['order_withdrawal_action'] = 'edit';
	// Emailul se scrie o singura data: daca e gresit, comanda nu se gaseste si clientul afla pe loc.
	if ( ! isset( $_POST['order_withdrawal_email_confirmation'] ) ) { $pune( 'email_confirmation', mro_cere( 'order_withdrawal_email' ) ); } // phpcs:ignore
	if ( ! $o ) { if ( ! isset( $_POST['mro_r_fara'] ) && 'full_order' !== mro_cere( 'order_withdrawal_withdrawal_type' ) ) { $edit(); } return; } // phpcs:ignore
	$pune( 'first_name', $o->get_billing_first_name() ?: ( mro_cere( 'order_withdrawal_first_name' ) ?: '–' ) ); $pune( 'last_name', $o->get_billing_last_name() ?: ( mro_cere( 'order_withdrawal_last_name' ) ?: '–' ) ); $pune( 'email', $o->get_billing_email() ); $pune( 'email_confirmation', $o->get_billing_email() ); $pune( 'order_number', (string) $o->get_order_number() );
	if ( mro_retur_deschis( $o ) || 'edit' === mro_cere( 'order_withdrawal_action' ) ) { $edit(); return; }
	$d = mro_retur_completat( $o ); if ( ! isset( $_POST['mro_r_pas'] ) && ! $d['n'] ) { $edit(); return; } // phpcs:ignore
	if ( ! $d['n'] ) { wc_add_notice( 'Bifează ce vrei să returnezi.', 'error', array( 'id' => 'mro-r-tot' ) ); $edit(); return; }
	$i = mro_retur_iban_bun( $d['iban'] ); if ( is_wp_error( $i ) ) { wc_add_notice( $i->get_error_message(), 'error', array( 'id' => 'mro-r-iban' ) ); $edit(); return; }
	$tot = mro_retur_tot( $o, $d['n'] ); $pune( 'withdrawal_type', $tot ? 'full_order' : 'specific_items_only' );
	$pune( 'additional_details', implode( "\n", mro_retur_lista( $o, $d['n'] ) ) . ( $d['iban'] ? "\nBanii înapoi: " . mro_retur_unde( $o, array( 'iban' => $d['iban'], 'bani' => 'cont' ) ) . ( $d['titular'] ? ", pe numele {$d['titular']}" : '' ) : '' ) . ( $d['detalii'] ? "\n{$d['detalii']}" : '' ) );
}

/** IBAN-ul venit mai tarziu, din linkul primit pe email. */
function mro_retur_iban_primit(): void {
	if ( ! isset( $_POST['mro_retur_iban'] ) ) { return; } $o = mro_retur_ceruta(); $r = $o ? mro_retur_deschis( $o ) : null; // phpcs:ignore
	if ( ! $r || $r['iban'] || ! wp_verify_nonce( mro_cere( 'mro_retur_jeton' ), 'mro_retur_' . $o->get_id() ) ) { return; }
	$i = mro_retur_iban_bun( mro_cere( 'mro_retur_iban' ) ); if ( is_wp_error( $i ) || ! $i ) { wc_add_notice( $i ? $i->get_error_message() : 'Scrie IBAN-ul.', 'error' ); return; }
	$r['iban'] = $i; $r['titular'] = mb_substr( mro_cere( 'mro_retur_titular' ), 0, 120 ); mro_retur_salveaza( $o, $r, 'clientul a trimis IBAN-ul.' ); wp_safe_redirect( mro_retur_url( $o ) ); exit;
}

/** Unde a ajuns returul, pe intelesul clientului. */
function mro_retur_stare_html( WC_Order $o ): string {
	$h = ''; $pasi = array( 'cerut' => 'Am primit cererea', 'acceptat' => 'Returul e acceptat', 'primit' => 'Am primit produsele', 'platit' => 'Ți-am dat banii înapoi' );
	foreach ( mro_retururi( $o ) as $r ) {
		$q = $r['pri'] ?: ( $r['acc'] ?: $r['q'] ); $h .= '<section class="mro-retur"><h3>Returul tău din ' . esc_html( mro_retur_zi( $r['cerut'] ) ) . '</h3><p>' . esc_html( implode( ', ', $r['lista'] ?? mro_retur_lista( $o, $q ) ) ) . '</p>';
		if ( isset( $pasi[ $r['pas'] ] ) ) {
			$n = array_search( $r['pas'], array_keys( $pasi ), true ); $i = 0; $h .= '<ol class="mro-pasi">';
			foreach ( $pasi as $k => $t ) { $f = $i <= $n; $acum = $i === $n + 1; $h .= '<li class="' . ( $f ? 'facut' : ( $acum ? 'acum' : 'urmeaza' ) ) . '"' . ( $acum ? ' aria-current="step"' : '' ) . '><strong>' . esc_html( $f ? $t : array( 'acceptat' => 'Îl verificăm', 'primit' => 'Așteptăm produsele', 'platit' => 'Primești banii' )[ $k ] ) . '</strong>' . ( $f ? '<span class="mro-ascuns"> (făcut)</span>' : '' ) . ( 'platit' === $k && ! $f ? '<span>până pe ' . esc_html( mro_retur_zi( mro_retur_pana( $r ) ) ) . '</span>' : '' ) . '</li>'; ++$i; }
			$h .= '</ol>'; if ( 'platit' === $r['pas'] && ! empty( $r['suma'] ) ) { $h .= '<p>Am trimis ' . esc_html( mro_lei( $r['suma'] / 100, $o->get_currency() ) . ' ' . mro_retur_unde( $o, $r ) ) . '.</p>'; } elseif ( 'platit' !== $r['pas'] && $o->get_date_paid() && ( $r['iban'] || ! mro_retur_cere_iban( $o ) ) ) { $h .= '<p>Trimitem banii ' . esc_html( mro_retur_unde( $o, $r ) ) . '.</p>'; }
		} else { $h .= '<p>' . esc_html( 'refuzat' === $r['pas'] ? 'Returul nu a fost acceptat: ' . ( $r['motiv'] ?? '' ) : 'Returul e închis. Nu ai plătit nimic, deci nu era nimic de dat înapoi.' ) . '</p>'; }
		$h .= '</section>';
	}
	return $h;
}
/** Formularul scurt pentru IBAN, cat timp returul e deschis si nu il avem. */
function mro_retur_iban_html( WC_Order $o ): string {
	$r = mro_retur_deschis( $o ); if ( ! $r || $r['iban'] || ! mro_retur_cere_iban( $o ) ) { return ''; }
	return '<form class="mro-retur-iban" method="post" action="' . esc_url( mro_retur_url( $o ) ) . '"><h3>În ce cont îți trimitem banii?</h3>' . mro_retur_campuri_iban( $o, 'mro_retur_iban', 'mro_retur_titular', '', '' ) . wp_nonce_field( 'mro_retur_' . $o->get_id(), 'mro_retur_jeton', false, false ) . '<p><button class="mro-buton">Trimite IBAN-ul</button></p></form>';
}
function mro_retur_campuri_iban( WC_Order $o, string $iban, string $titular, string $v, string $t ): string {
	$bacs = 'bacs' === $o->get_payment_method(); $id = str_replace( '_', '-', $iban );
	return '<p><label for="' . $id . '">IBAN</label><input class="mro-camp" type="text" id="' . $id . '" name="' . $iban . '" value="' . esc_attr( mro_retur_iban_scris( $v ) ) . '" placeholder="RO00 AAAA 0000 0000 0000 0000" maxlength="42" autocomplete="off" autocapitalize="characters" spellcheck="false" aria-describedby="' . $id . '-nota"><small id="' . $id . '-nota">' . ( $bacs ? 'Dacă îl lași gol, trimitem banii în contul din care ai plătit.' : 'Ai plătit la livrare, deci îți trimitem banii prin transfer.' ) . '</small></p><p><label for="' . $id . '-t">Titularul contului</label><input class="mro-camp" type="text" id="' . $id . '-t" name="' . $titular . '" value="' . esc_attr( $t ?: ( $o->get_billing_company() ?: $o->get_formatted_billing_full_name() ) ) . '" maxlength="120" autocomplete="off"></p>';
}
