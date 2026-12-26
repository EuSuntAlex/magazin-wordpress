<?php
/** Ce vede clientul: cererea de schimb, unde a ajuns, comanda cu produsele noi, renuntarea. Schimbul nu e o retragere din contract: dreptul la bani ii ramane pana primeste produsul nou. */
defined( 'ABSPATH' ) || exit;
if ( function_exists( 'mro_schimb_cere' ) ) { return; }

/** Cererea trimisa din formular, doar cu schimburi: o retine, ii confirma clientului si anunta magazinul. */
function mro_schimb_cere( WC_Order $o, array $d ): void {
	$lacat = 'mro_schimb_' . $o->get_id(); if ( mro_prea_des( 'schimb', 10, 10 * MINUTE_IN_SECONDS ) || ! mro_zavor( $lacat, MINUTE_IN_SECONDS ) ) { return; }
	try { $r = mro_retur_nou( $o, array( 'q' => $d['n'], 'schimb' => $d['schimb'], 'detalii' => $d['detalii'] ) ); mro_retur_email( $o, $r, 'inregistrat' ); mro_schimb_anunta( $o, $r ); } finally { mro_descuie( $lacat ); }
}

/** Pasii unui schimb, in locul celor cu bani: [cum se cheama cand e facut, cum se cheama cat il asteptam]. */
function mro_schimb_pasi(): array { return array( 'cerut' => array( 'Am primit cererea' ), 'acceptat' => array( 'Schimbul e acceptat', 'Îl verificăm' ), 'schimbat' => array( 'Am primit produsele', 'Așteptăm produsele vechi' ) ); }

/** Pagina comenzii noi, pentru client. */
function mro_schimb_link( WC_Order $n ): string { return ( function_exists( 'mro_urmarire_url' ) && mro_activ( 'urmarire' ) ? mro_urmarire_url( $n ) : '' ) ?: ( $n->get_customer_id() ? $n->get_view_order_url() : '' ); }

/** Sub pasii cererii: ce urmeaza si unde sunt produsele noi. */
function mro_schimb_stare_html( array $r ): string {
	if ( 'cerut' === $r['pas'] ) { return '<p>Nu trimite încă produsele. Verificăm cererea și îți scriem pe email ce ai de făcut.</p>'; }
	$n = mro_schimb_noua( $r ); if ( ! $n || $n->has_status( 'cancelled' ) ) { return ''; } $nr = $n->get_order_number(); $l = mro_schimb_link( $n );
	return '<p>' . esc_html( mro_schimb_asteapta( $n ) ? "Ți-am pus deoparte produsele noi, în comanda $nr. Pleacă după ce le primim pe cele vechi." : "Produsele noi sunt în comanda $nr." ) . ( $l ? ' <a href="' . esc_url( $l ) . '">Vezi comanda ' . esc_html( $nr ) . '</a>' : '' ) . '</p>';
}

/** Clientul se mai poate razgandi pana pleaca produsele noi: inchide schimbul, apoi cere banii prin formularul de retragere, cu dovada lui. */
function mro_schimb_se_renunta( WC_Order $o ): ?array { $r = mro_retur_deschis( $o ); $n = $r ? mro_schimb_noua( $r ) : null; return $r && mro_retur_doar_schimb( $r ) && 'primit' !== $r['pas'] && ! ( $n && mro_schimb_plecata( $n ) ) ? $r : null; }
function mro_schimb_renunt_html( WC_Order $o ): string {
	$r = mro_schimb_se_renunta( $o ); if ( ! $r ) { return ''; }
	return '<form class="mro-retur-iban mro-schimb-renunt" method="post" action="' . esc_url( mro_retur_url( $o ) ) . '"><h3>Te-ai răzgândit?</h3><p>Dacă renunți la schimb, poți cere banii înapoi din aceeași pagină.</p><input type="hidden" name="mro_schimb_renunt" value="' . (int) $r['nr'] . '">' . wp_nonce_field( 'mro_schimb_' . $o->get_id(), 'mro_schimb_jeton', false, false ) . '<p><button class="mro-buton mro-buton--contur">Renunță la schimb</button></p></form>';
}
function mro_schimb_renunt_primit(): void {
	if ( ! isset( $_POST['mro_schimb_renunt'] ) || ! function_exists( 'mro_retur_ceruta' ) ) { return; } $o = mro_retur_ceruta(); $r = $o ? mro_schimb_se_renunta( $o ) : null; // phpcs:ignore
	if ( ! $r || (int) mro_cere( 'mro_schimb_renunt' ) !== $r['nr'] || ! wp_verify_nonce( mro_cere( 'mro_schimb_jeton' ), 'mro_schimb_' . $o->get_id() ) ) { return; }
	$r['pas'] = 'renuntat'; mro_retur_salveaza( $o, $r, 'clientul a renunțat. Poate cere banii înapoi.' ); wp_safe_redirect( mro_retur_url( $o ) ); exit;
}

/** Pasul platii, pe pagina de urmarire a comenzii noi. Cand produsele noi au plecat inaintea celor vechi, nu mai are ce arata. */
function mro_schimb_pas( WC_Order $n ): ?array {
	if ( mro_schimb_asteapta( $n ) ) { return array( 'Așteptăm produsele vechi', '' ); } $g = (int) $n->get_meta( '_mro_schimb_gata' ); $p = (int) $n->get_meta( '_mro_plecata' );
	return $g && ( ! $p || $p >= $g ) ? array( 'Am primit produsele vechi', mro_retur_zi( $g ) ) : null;
}
/** Legatura dintre comanda noua si cererea de schimb, pe pagina de urmarire si in cont. */
function mro_schimb_de_unde( WC_Order $n ): string {
	$o = mro_schimb_veche( $n ); return $o ? '<p>' . esc_html( 'Produsele vin în locul celor din comanda ' . $o->get_order_number() . '.' ) . ' <a href="' . esc_url( mro_retur_url( $o ) ) . '">Vezi schimbul</a></p>' : '';
}
