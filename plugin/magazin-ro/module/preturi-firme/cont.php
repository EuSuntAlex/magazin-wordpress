<?php
/**
 * Cererea de cont de firma: clientul autentificat isi scrie firma, magazinul il trece la un tip de client. Cererea sta pe contul lui (_mro_cont_firma), deci
 * dispare odata cu el; _mro_cont_firma_nou exista cat timp asteapta raspuns.
 */
defined( 'ABSPATH' ) || exit;
if ( function_exists( 'mro_cont_firma' ) ) { return; }

function mro_cont_firma( int $u ): array { $x = $u ? get_user_meta( $u, '_mro_cont_firma', true ) : array(); return is_array( $x ) ? $x : array(); }
/** Clientii care asteapta raspuns, cel mai vechi primul. */
function mro_firme_cereri(): array { return get_users( array( 'meta_key' => '_mro_cont_firma_nou', 'meta_compare' => 'EXISTS', 'orderby' => 'ID', 'number' => 200 ) ); } // phpcs:ignore

/** Pagina „Prețuri pentru firme”, dupa cine o deschide. */
function mro_cont_firma_html(): string {
	$u = get_current_user_id(); $c = mro_cont_firma( $u ); $t = mro_tip_client( $u ); $h = '<div class="mro-cont-firma">'; $magazin = '<p><a class="mro-buton" href="' . esc_url( wc_get_page_permalink( 'shop' ) ) . '">Vezi produsele</a></p>';
	if ( $t ) { return $h . '<p>Contul tău are prețurile pentru <strong>' . esc_html( mro_tip_nume( $t ) ) . '</strong>. Le vezi pe fiecare produs, cu și fără TVA.</p>' . $magazin . '</div>'; }
	if ( $u && get_user_meta( $u, '_mro_cont_firma_nou', true ) ) { return $h . '<p>Am primit cererea pentru <strong>' . esc_html( $c['firma'] ?? '' ) . '</strong>. Îți răspundem pe email. Până atunci poți cumpăra la prețurile din magazin.</p>' . $magazin . '</div>'; }
	$h .= '<p>' . nl2br( esc_html( mro_set( 'preturi-firme', 'prezentare' ) ) ) . '</p>'; $cont = add_query_arg( 'mro_dupa', 'firma', wc_get_page_permalink( 'myaccount' ) );
	if ( ! $u ) { return $h . '<p>Prețurile se văd din contul tău. Intră în cont sau fă-ți unul, apoi trimite-ne datele firmei.</p><p><a class="mro-buton" href="' . esc_url( $cont ) . '">Intră în cont sau fă-ți unul</a></p></div>'; }
	return $h . mro_sablon( 'preturi-firme', 'formular', array( 'c' => new WC_Customer( $u ), 'u' => $u ) ) . '</div>';
}

/** Cererea trimisa din formular. */
function mro_cont_firma_primeste() {
	$u = get_current_user_id(); if ( ! $u ) { return new WP_Error( 'cont', 'Intră întâi în cont.' ); } if ( mro_tip_client( $u ) ) { return new WP_Error( 'are', 'Contul tău are deja prețuri pentru firme.' ); }
	$firma = mb_substr( mro_cere( 'firma' ), 0, 120 ); $cui = function_exists( 'mro_firma_cui' ) ? mro_firma_cui( mro_cere( 'cui' ), WC()->customer->get_billing_country() ) : mro_cui_valid( mro_cere( 'cui' ) );
	if ( '' === $firma ) { return new WP_Error( 'firma', 'Scrie denumirea firmei.' ); } if ( '' === $cui ) { return new WP_Error( 'cui', 'CUI-ul nu este corect. Verifică cifrele.' ); }
	if ( mro_prea_des( 'cont-firma', 6, HOUR_IN_SECONDS ) ) { return new WP_Error( 'des', 'Prea multe cereri. Încearcă peste o oră.' ); }
	$c = array( 'firma' => $firma, 'cui' => $cui, 'telefon' => mb_substr( mro_cere( 'telefon' ), 0, 40 ), 'mesaj' => mb_substr( sanitize_textarea_field( wp_unslash( $_POST['mesaj'] ?? '' ) ), 0, 1000 ), 'creat' => time(), 'limba' => mro_limba() ); // phpcs:ignore
	if ( function_exists( 'mro_firma_anaf' ) && mro_activ( 'firma-checkout' ) && mro_set( 'firma-checkout', 'anaf' ) && preg_match( '/^(RO)?\d+$/', $cui ) ) { $a = mro_firma_anaf( preg_replace( '/\D/', '', $cui ) ); $c['anaf'] = $a ? $a['denumire'] . ( $a['tva'] ? ', plătitoare de TVA' : ', neplătitoare de TVA' ) : ''; }
	update_user_meta( $u, '_mro_cont_firma', $c ); update_user_meta( $u, '_mro_cont_firma_nou', 1 ); $w = get_userdata( $u );
	mro_email( get_option( 'admin_email' ), "Cerere de cont de firmă: $firma", 'Cerere de cont de firmă', '<p><strong>' . esc_html( $firma ) . '</strong>, CUI ' . esc_html( $cui ) . ( ! empty( $c['anaf'] ) ? '<br>La ANAF: ' . esc_html( $c['anaf'] ) : '' ) . '</p><p>' . esc_html( trim( "$w->first_name $w->last_name" ) ?: $w->display_name ) . '<br>' . esc_html( $w->user_email ) . ( $c['telefon'] ? '<br>' . esc_html( $c['telefon'] ) : '' ) . '</p>' . ( $c['mesaj'] ? '<p>' . nl2br( esc_html( $c['mesaj'] ) ) . '</p>' : '' ) . mro_buton_email( mro_firme_url(), 'Răspunde la cerere' ), array( "Reply-To: $w->user_email" ) );
	return array( 'mesaj' => 'Am primit cererea. Îți răspundem pe email.' );
}

/** Raspunsul magazinului. Cu un tip, contul primeste preturile lui si datele firmei la facturare; fara, cererea se inchide. Clientul afla pe email, in limba lui. */
function mro_cont_firma_raspunde( int $u, string $tip, string $motiv = '' ): void {
	$c = mro_cont_firma( $u ); $w = get_userdata( $u ); if ( ! $w ) { return; } delete_user_meta( $u, '_mro_cont_firma_nou' ); if ( $tip ) { mro_tip_pune( $u, $tip ); }
	if ( $tip && $c ) {
		$k = new WC_Customer( $u ); $k->set_billing_company( $c['firma'] ); if ( ! $k->get_billing_phone() ) { $k->set_billing_phone( $c['telefon'] ); } $k->save();
		if ( function_exists( 'mro_firma_cui' ) ) { update_user_meta( $u, 'billing_tip', 'pj' ); update_user_meta( $u, 'billing_cui', $c['cui'] ); }
	}
	mro_in_limba( $c['limba'] ?? 'ro', fn() => $tip
		? mro_email( $w->user_email, 'Contul tău de firmă e activ', 'Contul tău de firmă e activ', '<p>De acum vezi prețurile pentru ' . esc_html( mro_tip_nume( $tip ) ) . ' pe fiecare produs, cu și fără TVA. Trebuie doar să intri în cont.</p>' . mro_buton_email( wc_get_page_permalink( 'myaccount' ), 'Intră în cont' ) )
		: mro_email( $w->user_email, 'Răspuns la cererea de cont de firmă', 'Nu am putut activa prețurile pentru firme', ( $motiv ? '<p class="notranslate">' . nl2br( esc_html( $motiv ) ) . '</p>' : '' ) . '<p>Poți cumpăra în continuare la prețurile din magazin, cu factură pe firmă. Dacă ai întrebări, răspunde la acest email.</p>' ) );
}
/** Scrie sau sterge tipul unui cont. */
function mro_tip_pune( int $u, string $tip ): void {
	$era = (string) get_user_meta( $u, '_mro_tip_client', true ); if ( $tip === $era ) { return; } $tip ? update_user_meta( $u, '_mro_tip_client', $tip ) : delete_user_meta( $u, '_mro_tip_client' );
	if ( function_exists( 'mro_jurnal' ) ) { mro_jurnal( 'setare', 0, 'Preț de firmă pentru ' . ( get_userdata( $u )->user_email ?? $u ), mro_tip_nume( $era ) ?: $era, mro_tip_nume( $tip ) ); }
}

/** Pentru copia datelor cerute de client: ce a scris in cerere si tipul pe care il are. */
function mro_cont_firma_exporta( $d, $k ) {
	$c = mro_cont_firma( $k->get_id() ); $t = (string) get_user_meta( $k->get_id(), '_mro_tip_client', true ); $x = $c ? implode( "\n", array_filter( array( $c['firma'] ?? '', empty( $c['cui'] ) ? '' : "CUI {$c['cui']}", $c['telefon'] ?? '', $c['mesaj'] ?? '', empty( $c['anaf'] ) ? '' : "La ANAF: {$c['anaf']}" ) ) ) : '';
	if ( $x ) { $d[] = array( 'name' => 'Cererea de cont de firmă', 'value' => nl2br( esc_html( $x ) ) ); } if ( $t ) { $d[] = array( 'name' => 'Tip de client', 'value' => esc_html( mro_tip_nume( $t ) ?: $t ) ); } return $d;
}
function mro_cont_firma_sterge( $r, $k ) {
	if ( mro_cont_firma( $k->get_id() ) ) { delete_user_meta( $k->get_id(), '_mro_cont_firma' ); delete_user_meta( $k->get_id(), '_mro_cont_firma_nou' ); $r['messages'][] = 'Am șters cererea de cont de firmă.'; $r['items_removed'] = true; } return $r;
}
