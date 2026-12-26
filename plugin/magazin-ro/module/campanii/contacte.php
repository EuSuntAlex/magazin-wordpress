<?php
/**
 * Cine e pe lista de campanii si ce stie serviciul despre fiecare. Nimic nu se trimite din pagina clientului: o schimbare doar marcheaza randul, iar o
 * lucrare compara ce vrea omul cu ce are serviciul si trimite diferenta. De aceea o lucrare reluata nu strica nimic si nimeni nu se pierde cand serviciul cade.
 *
 * Tabelul mro_campanii: telefon, sms (vrea), sms_cand si sms_sursa (dovada acordului), are_email si are_sms (ce e la serviciu), de_trimis (de cate ori s-a
 * schimbat de la ultima trimitere), eroare (de ce nu l-a primit serviciul). Acordul pentru email ramane in mro_abonati, la newsletter.
 */
defined( 'ABSPATH' ) || exit;
if ( function_exists( 'mro_camp_tabel' ) ) { return; }

function mro_camp_tabel(): string { global $wpdb; return "{$wpdb->prefix}mro_campanii"; }
function mro_camp_are_tabel( string $n ): bool { global $wpdb; static $l = array(); return $l[ $n ] ??= $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix . $n ) ) ) === $wpdb->prefix . $n; }
/** Clasa serviciului ales in setari sau ''. */
function mro_camp_serviciu(): string { return array( 'brevo' => 'MRO_Brevo', 'mailpoet' => 'MRO_MailPoet' )[ (string) mro_set( 'campanii', 'serviciu' ) ] ?? ''; }
function mro_camp_nume(): string { $s = mro_camp_serviciu(); return $s ? $s::NUME : ''; }
function mro_camp_cheie(): string { return defined( 'MRO_CAMPANII_CHEIE' ) ? (string) MRO_CAMPANII_CHEIE : mro_dezvaluie( (string) mro_set( 'campanii', 'cheie' ) ); }
/** Pe calculatorul tau nu pleaca nimic la Brevo: o copie a magazinului clientului ar umbla la contactele lui adevarate. MailPoet sta in magazin. */
function mro_camp_merge(): bool { return mro_activ( 'campanii' ) && mro_camp_serviciu() && ( 'mailpoet' === mro_set( 'campanii', 'serviciu' ) || ! mro_local() || ( defined( 'MRO_CAMPANII_LOCAL' ) && MRO_CAMPANII_LOCAL ) ); }
/** SMS-urile se trimit doar prin Brevo. */
function mro_camp_sms(): bool { return 'brevo' === mro_set( 'campanii', 'serviciu' ) && mro_set( 'campanii', 'sms' ); }
/** De ce nu poate pleca nimic. '' = poate. */
function mro_camp_lipsa(): string {
	if ( ! mro_camp_serviciu() ) { return 'Alege serviciul în Magazin > Funcții > Campanii pe email și SMS.'; }
	if ( 'mailpoet' === mro_set( 'campanii', 'serviciu' ) ) { return class_exists( \MailPoet\API\API::class ) ? '' : 'Pluginul MailPoet nu e instalat sau e oprit.'; }
	return mro_camp_cheie() ? '' : 'Lipsește cheia API din Brevo' . ( mro_set( 'campanii', 'cheie' ) ? ' (cea salvată nu se mai poate citi, de exemplu după mutarea pe alt domeniu)' : '' ) . '. Scrie-o în Magazin > Funcții > Campanii pe email și SMS.';
}

/** Randul cuiva sau null. */
function mro_camp_rand( string $email ): ?object { global $wpdb; return mro_camp_are_tabel( 'mro_campanii' ) ? $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . mro_camp_tabel() . ' WHERE email=%s', $email ) ) : null; } // phpcs:ignore
function mro_camp_abonat( string $email ): bool { global $wpdb; return mro_camp_are_tabel( 'mro_abonati' ) && 'confirmat' === $wpdb->get_var( $wpdb->prepare( "SELECT stare FROM {$wpdb->prefix}mro_abonati WHERE email=%s", $email ) ); }
/** Ce vrea acum clientul de pe rand. Prenumele e din cont sau din ultima comanda. */
function mro_camp_vrea( object $r ): array {
	global $wpdb; $v = array( 'email' => mro_camp_abonat( $r->email ), 'sms' => (int) $r->sms && '' !== $r->telefon, 'telefon' => $r->telefon, 'prenume' => '', 'limba' => 'ro' );
	if ( mro_camp_are_tabel( 'mro_abonati' ) ) { $v['limba'] = $wpdb->get_var( $wpdb->prepare( "SELECT limba FROM {$wpdb->prefix}mro_abonati WHERE email=%s", $r->email ) ) ?: 'ro'; }
	$u = get_user_by( 'email', $r->email ); $o = $u && $u->first_name ? null : ( wc_get_orders( array( 'billing_email' => $r->email, 'limit' => 1, 'orderby' => 'date', 'order' => 'DESC' ) )[0] ?? null );
	$v['prenume'] = trim( $u && $u->first_name ? $u->first_name : ( $o ? $o->get_billing_first_name() : '' ) ); return $v;
}

/** Marcheaza pe cineva ca schimbat si porneste trimiterea. $x sunt coloanele noi ale randului. */
function mro_camp_marcheaza( string $email, array $x = array() ): void {
	global $wpdb; $email = strtolower( trim( $email ) ); if ( ! is_email( $email ) || ! mro_camp_are_tabel( 'mro_campanii' ) ) { return; } $t = mro_camp_tabel();
	$wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO $t (email) VALUES (%s)", $email ) ); // phpcs:ignore
	if ( $x ) { $wpdb->update( $t, $x, array( 'email' => $email ) ); }
	$wpdb->query( $wpdb->prepare( "UPDATE $t SET de_trimis=de_trimis+1, eroare='' WHERE email=%s", $email ) ); mro_camp_programeaza(); // phpcs:ignore
}
function mro_camp_programeaza( int $peste = 5 ): void { if ( mro_camp_merge() && function_exists( 'as_schedule_single_action' ) && ! is_int( as_next_scheduled_action( 'mro_campanii_trimite', array(), 'magazin-ro' ) ) ) { as_schedule_single_action( time() + $peste, 'mro_campanii_trimite', array(), 'magazin-ro' ); } }
/** Tot ce nu se potriveste intre magazin si serviciu: abonatii de dinainte, schimbarile facute cat functia era oprita, listele noi. */
function mro_camp_compara(): int {
	global $wpdb; $t = mro_camp_tabel(); if ( ! mro_camp_are_tabel( 'mro_campanii' ) ) { return 0; } $a = mro_camp_are_tabel( 'mro_abonati' ); $sms = mro_camp_sms() ? "(c.sms=1 AND c.telefon<>'')" : '0';
	if ( $a ) { $wpdb->query( "INSERT IGNORE INTO $t (email) SELECT LOWER(email) FROM {$wpdb->prefix}mro_abonati WHERE stare='confirmat'" ); } // phpcs:ignore
	$e = $a ? "(SELECT COUNT(*) FROM {$wpdb->prefix}mro_abonati a WHERE a.email=c.email AND a.stare='confirmat')" : '0';
	return (int) $wpdb->query( "UPDATE $t c SET c.de_trimis=1 WHERE c.de_trimis=0 AND c.eroare='' AND ( $e<>c.are_email OR $sms<>c.are_sms )" ); // phpcs:ignore
}

/** Legatura cu serviciul: [semn, lista, cont, prenume]. Se face o data si se tine minte; $din_nou o reface. Un cont sau o lista noua inseamna ca acolo nu e inca nimeni. */
function mro_camp_cont( bool $din_nou = false ) {
	$c = get_option( 'mro_campanii_cont' ); $s = mro_camp_serviciu(); $n = trim( (string) mro_set( 'campanii', 'lista' ) ) ?: 'Abonați magazin'; $cum = md5( $s . '|' . $n . '|' . mro_camp_cheie() . '|' . (int) mro_activ( 'limbi' ) ); // limba porneste mai tarziu: contul se leaga din nou, ca sa aiba campul ei
	if ( ! $din_nou && is_array( $c ) && ( $c['cum'] ?? '' ) === $cum ) { return $c; } $l = mro_camp_lipsa(); if ( $l ) { return new WP_Error( 'cheie', $l ); }
	$x = $s::leaga( $n ); if ( is_wp_error( $x ) ) { return $x; } $x += array( 'cum' => $cum, 'nume' => $n ); global $wpdb;
	if ( ! is_array( $c ) || $c['semn'] !== $x['semn'] ) { $wpdb->query( 'UPDATE ' . mro_camp_tabel() . " SET are_email=0, are_sms=0, incercari=0, eroare=''" ); delete_option( 'mro_campanii_citit' ); } // phpcs:ignore
	update_option( 'mro_campanii_cont', $x, false ); return $x;
}
/** Ce s-a intamplat ultima oara: ['cand' => …, 'problema' => '…'], pentru pagina functiei si „De făcut azi”. */
function mro_camp_stare( ?string $problema = null ): array { $s = (array) get_option( 'mro_campanii_stare', array() ) + array( 'cand' => 0, 'problema' => '', 'de_la' => 0 ); if ( null !== $problema ) { $s = array( 'cand' => $problema ? $s['cand'] : time(), 'problema' => $problema, 'de_la' => $problema ? ( $s['de_la'] ?: time() ) : 0 ); update_option( 'mro_campanii_stare', $s, false ); } return $s; }

/** Lucrarea: trimite schimbarile, cel mult 20 de secunde o data. Daca serviciul nu raspunde, se opreste si incearca mai tarziu. */
function mro_camp_trimite(): void {
	global $wpdb; $t = mro_camp_tabel(); if ( ! mro_camp_merge() || ! mro_camp_are_tabel( 'mro_campanii' ) || ! mro_zavor( 'mro_campanii_lucreaza', 180 ) ) { return; }
	try {
		$c = mro_camp_cont(); if ( is_wp_error( $c ) ) { mro_camp_oprit( $c ); return; } $s = mro_camp_serviciu(); $pana = time() + 20; $verificat = false; mro_camp_compara();
		while ( time() < $pana && ( $r = $wpdb->get_row( "SELECT * FROM $t WHERE de_trimis>0 ORDER BY incercari, id LIMIT 1" ) ) ) { // phpcs:ignore
			$v = mro_camp_vrea( $r ); if ( ! mro_camp_sms() ) { $v['sms'] = false; } $e = ''; $nimic = ! $v['email'] && ! $v['sms'] && ! (int) $r->are_email && ! (int) $r->are_sms;
			$x = $nimic ? true : $s::pune( $r, $v, $c );
			if ( is_wp_error( $x ) && 'definitiv' !== $x->get_error_code() ) { $wpdb->update( $t, array( 'incercari' => min( 200, $r->incercari + 1 ) ), array( 'id' => $r->id ) ); mro_camp_oprit( $x ); return; }
			// La primul refuz ne uitam daca mai e lista: poate a sters-o cineva de acolo. Daca e alta, ii trimitem pe toti in ea.
			if ( is_wp_error( $x ) && ! $verificat ) { $verificat = true; $nou = mro_camp_cont( true ); if ( is_wp_error( $nou ) ) { mro_camp_oprit( $nou ); return; } if ( $nou['semn'] !== $c['semn'] ) { $c = $nou; mro_camp_compara(); continue; } }
			if ( is_wp_error( $x ) ) { $e = $x->get_error_message(); } elseif ( is_string( $x ) ) { $e = $x; }
			// Daca omul s-a razgandit chiar acum, numarul nu mai e acelasi si randul ramane de trimis.
			$wpdb->update( $t, array( 'are_email' => is_wp_error( $x ) ? (int) $r->are_email : (int) $v['email'], 'are_sms' => is_wp_error( $x ) ? (int) $r->are_sms : (int) $v['sms'], 'incercari' => 0, 'eroare' => mb_substr( $e, 0, 250 ) ), array( 'id' => $r->id ) );
			$wpdb->update( $t, array( 'de_trimis' => 0 ), array( 'id' => $r->id, 'de_trimis' => $r->de_trimis ) );
		}
		mro_camp_stare( '' );
	} finally { mro_descuie( 'mro_campanii_lucreaza' ); }
	if ( $wpdb->get_var( "SELECT 1 FROM $t WHERE de_trimis>0 LIMIT 1" ) ) { mro_camp_programeaza( 1 ); } // phpcs:ignore
}
/** Serviciul nu primeste nimic acum. O cheie gresita o repara omul; restul trece singur, deci reincearca peste un sfert de ora. */
function mro_camp_oprit( WP_Error $e ): void { mro_camp_stare( $e->get_error_message() ); if ( in_array( $e->get_error_code(), array( 'stai', 'nesigur' ), true ) ) { as_unschedule_all_actions( 'mro_campanii_trimite', array(), 'magazin-ro' ); mro_camp_programeaza( 15 * MINUTE_IN_SECONDS ); } }

/** Cine s-a dezabonat la serviciu, din linkul de sub mesaj sau cu STOP, iese si din magazin. Din ora in ora se uita la ce s-a schimbat, o data pe zi la toti. */
function mro_camp_citeste( bool $toti = false ): int {
	global $wpdb; $t = mro_camp_tabel(); if ( ! mro_camp_merge() || ! mro_camp_are_tabel( 'mro_campanii' ) || mro_camp_lipsa() ) { return 0; } $acum = time(); $c = mro_camp_cont(); if ( is_wp_error( $c ) ) { mro_camp_oprit( $c ); return 0; }
	$l = mro_camp_serviciu()::plecati( $c, $toti ? 0 : max( 0, (int) get_option( 'mro_campanii_citit' ) - DAY_IN_SECONDS ) ); if ( is_wp_error( $l ) ) { mro_camp_oprit( $l ); return 0; } $n = 0;
	foreach ( $l as $email => $x ) { $r = mro_camp_rand( (string) $email ); if ( $r && ! (int) $r->de_trimis ) { $n += mro_camp_plecat( $r, $x ); } }
	update_option( 'mro_campanii_citit', $acum, false ); return $n;
}
/** $x: ['email' => a plecat de pe email, 'sms' => a plecat de pe SMS]. */
function mro_camp_plecat( object $r, array $x ): int {
	global $wpdb; $n = 0; $e = ! empty( $x['email'] ) && (int) $r->are_email; $s = ! empty( $x['sms'] ) && (int) $r->are_sms;
	if ( $e ) { $wpdb->update( $wpdb->prefix . 'mro_abonati', array( 'stare' => 'dezabonat' ), array( 'email' => $r->email, 'stare' => 'confirmat' ) ); $wpdb->update( mro_camp_tabel(), array( 'are_email' => 0 ), array( 'id' => $r->id ) ); ++$n; }
	if ( $s ) { $wpdb->update( mro_camp_tabel(), array( 'sms' => 0, 'are_sms' => 0 ), array( 'id' => $r->id ) ); ++$n; } return $n;
}
/** Cineva din lista vrea sa se aboneze iar: poate s-a dezabonat la serviciu si magazinul nu a aflat inca. Fara raspuns, ramane ce stie magazinul. */
function mro_camp_inca( bool $abonat, string $email ): bool {
	$r = $abonat && mro_camp_merge() && ! mro_camp_lipsa() ? mro_camp_rand( $email ) : null; if ( ! $r || ! (int) $r->are_email || (int) $r->de_trimis ) { return $abonat; }
	$c = mro_camp_cont(); $x = is_wp_error( $c ) ? $c : mro_camp_serviciu()::unul( $email, $c ); if ( is_wp_error( $x ) || empty( $x['email'] ) ) { return $abonat; } mro_camp_plecat( $r, $x ); return false;
}
/** Nu mai vrea nimic: nici email, nici SMS. $ce e un email sau un telefon in forma internationala. Intoarce cate persoane am scos. */
function mro_camp_scoate( string $ce ): int {
	global $wpdb; $t = mro_camp_tabel(); if ( ! mro_camp_are_tabel( 'mro_campanii' ) ) { return 0; } $n = 0;
	if ( is_email( $ce ) ) {
		$n = (int) ( mro_camp_abonat( $ce ) || (int) ( mro_camp_rand( $ce )->sms ?? 0 ) ); if ( mro_camp_are_tabel( 'mro_abonati' ) ) { $wpdb->update( $wpdb->prefix . 'mro_abonati', array( 'stare' => 'dezabonat' ), array( 'email' => $ce ) ); } if ( $n ) { mro_camp_marcheaza( $ce, array( 'sms' => 0 ) ); } return $n;
	}
	foreach ( $wpdb->get_col( $wpdb->prepare( "SELECT email FROM $t WHERE telefon=%s AND sms=1", $ce ) ) as $e ) { mro_camp_marcheaza( $e, array( 'sms' => 0 ) ); ++$n; } return $n; // phpcs:ignore
}

/** Stergerea ceruta de client: si contactul de la serviciu. Randul din magazin si abonarea le sterge functia „Date personale”. */
function mro_camp_gdpr_sterge( string $email ): array {
	// Intrebam serviciul si cand randul nu mai e in magazin: poate prima incercare s-a oprit la el.
	$r = array( 'items_removed' => false, 'items_retained' => false, 'messages' => array(), 'done' => true ); $x = (bool) mro_camp_rand( $email );
	$c = get_option( 'mro_campanii_cont' ); $s = is_array( $c ) ? array( 'brevo' => 'MRO_Brevo', 'mailpoet' => 'MRO_MailPoet' )[ $c['serviciu'] ?? '' ] ?? '' : ''; if ( ! $s ) { return $r; } $local = 'MRO_Brevo' === $s && mro_local() && ! ( defined( 'MRO_CAMPANII_LOCAL' ) && MRO_CAMPANII_LOCAL );
	$y = $local ? new WP_Error( 'local', 'pe calculatorul tău nu umblăm la contactele de acolo' ) : $s::sterge( $email ); $n = $s::NUME;
	return is_wp_error( $y ) ? array( 'items_retained' => true, 'messages' => array( "Contactul a rămas în $n: " . rtrim( $y->get_error_message(), '.' ) . '. Mai încearcă o dată sau șterge-l de acolo.' ) ) + $r : array( 'items_removed' => $x ) + $r;
}
