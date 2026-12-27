<?php
/**
 * Ce s-a intamplat cu un colet si ce inseamna asta pentru comanda. Fiecare curier spune doar in ce etapa e coletul (Sameday in sameday.php, ceilalti in folderul lor);
 * starea comenzii, emailurile si „De facut azi” pleaca de aici, la fel pentru toti. O veste pe care nu o intelegem nu schimba nimic.
 */
defined( 'ABSPATH' ) || exit;
if ( function_exists( 'mro_colet' ) ) { return; }

/** Ultima veste despre coletul comenzii, daca e despre AWB-ul de acum. */
function mro_colet( WC_Order $o ): array {
	$c = apply_filters( 'mro_colet', $o->get_meta( '_mro_colet' ), $o ); $n = function_exists( 'mro_awb_al' ) ? mro_awb_al( $o )[0] : '';
	return is_array( $c ) && ( '' === $n || $n === $c['awb'] ) ? $c : array();
}
/** Vestea, asa cum o vede clientul. Textul curierului e in romana; in alta limba, sau cand nu stim in ce limba e, clientul vede etapa coletului, spusa de noi. */
function mro_colet_text( WC_Order $o ): string {
	$c = mro_colet( $o ); if ( empty( $c['text'] ) ) { return ''; } $t = 'ro' === mro_limba() && empty( $c['strain'] ) ? $c['text'] : ( mro_colet_etapa( (string) ( $c['etapa'] ?? '' ) ) ?: $c['text'] );
	return rtrim( $t, '. ' ) . ( $c['cand'] ? ', ' . wp_date( 'j M, H:i', $c['cand'] ) : '' );
}
function mro_colet_etapa( string $e ): string {
	return array(
		'inregistrat' => 'Coletul e înregistrat la curier', 'drum' => 'Coletul e pe drum', 'livrare' => 'Curierul e pe drum spre tine', 'punct' => 'Coletul te așteaptă la punctul de ridicare', 'esuat' => 'Curierul nu te-a găsit și mai încearcă', 'adresa' => 'Curierul nu a găsit adresa', 'livrat' => 'Coletul a fost livrat',
		'refuzat' => 'Coletul nu a fost ridicat', 'retur' => 'Coletul se întoarce la noi', 'returnat' => 'Coletul s-a întors la noi', 'anulat' => 'AWB-ul a fost anulat', 'problema' => 'Curierul a anunțat o problemă cu coletul',
	)[ $e ] ?? '';
}

/** Trece comanda in starea pe care o arata coletul. Doar la o veste noua: daca schimbi tu starea dupa aceea, ramane cum ai pus-o. */
function mro_colet_aplica( WC_Order $o, string $awb, array $e, string $curier = 'Sameday' ): void {
	$v = $o->get_meta( '_mro_colet' ); $nou = array( 'awb' => $awb, 'curier' => $curier ) + $e;
	if ( ! $e['cod'] || ( is_array( $v ) && array_intersect_key( $v, array_flip( array( 'awb', 'cod', 'cand', 'etapa' ) ) ) == array_intersect_key( $nou, array_flip( array( 'awb', 'cod', 'cand', 'etapa' ) ) ) ) ) { return; } // phpcs:ignore
	$din = array( 'processing', 'on-hold' ); $spre = '';
	switch ( $e['etapa'] ) {
		case 'drum': case 'livrare': case 'punct': case 'esuat': case 'adresa': $spre = $o->has_status( $din ) ? 'expediata' : ''; break;
		case 'livrat': $spre = $o->has_status( array( 'processing', 'on-hold', 'expediata', 'refuzata' ) ) ? 'completed' : ''; break;
		case 'refuzat': case 'retur': $spre = $o->has_status( array( 'processing', 'on-hold', 'expediata' ) ) ? 'refuzata' : ''; break;
		case 'returnat': $spre = $o->has_status( array( 'processing', 'on-hold', 'expediata', 'refuzata' ) ) ? 'returnata' : ''; break;
	}
	$nota = "$curier: {$e['text']}" . ( $e['cand'] ? ' (' . wp_date( 'j M Y, H:i', $e['cand'] ) . ')' : '' );
	$o->update_meta_data( '_mro_colet', $nou );
	$rau = in_array( $e['etapa'], array( 'problema', 'anulat', 'adresa' ), true ); // la o adresa negasita ajuta doar un telefon la client
	if ( $rau ) { $o->update_meta_data( '_mro_colet_problema', $e['text'] ); } else { $o->delete_meta_data( '_mro_colet_problema' ); }
	if ( 'completed' === $spre && ! $o->get_meta( '_mro_plecata' ) ) { $o->update_meta_data( '_mro_plecata', $e['cand'] ?: time() ); } // a ajuns inainte sa apucam sa intrebam: emailul spune „a ajuns”, nu „a plecat”
	if ( $spre ) { $o->set_status( $spre, $nota ); }
	$o->save(); if ( $spre && $rau ) { $o->update_meta_data( '_mro_colet_problema', $e['text'] ); $o->save(); } // schimbarea starii sterge semnele vechi
	if ( ! $spre && $rau ) { $o->add_order_note( $nota ); }
}

/** Curierii care pot fi intrebati de colete: Sameday si cei porniti din functia lor. */
function mro_colete_curieri(): array { return array( 'sameday' => new MRO_Colete_Sameday() ) + mro_curieri_legati(); }
/** Coletele despre care mai e ceva de aflat, pe curieri: [curier => [comanda => AWB]]. Cand ai scris de mana AWB-ul altui curier, ala e cel bun. */
function mro_colete_toate( array $curieri ): array {
	$q = array( 'type' => 'shop_order', 'status' => array( 'processing', 'on-hold', 'expediata', 'refuzata' ), 'date_created' => '>' . ( time() - 90 * DAY_IN_SECONDS ), 'limit' => -1 ); $r = array_fill_keys( array_keys( $curieri ), array() );
	foreach ( array_chunk( array_map( 'absint', wc_get_orders( array( 'return' => 'ids' ) + $q ) ), 500 ) as $ids ) { foreach ( $curieri as $k => $c ) { $r[ $k ] += $c->awburi( $ids ); } }
	foreach ( wc_get_orders( array( 'meta_key' => '_mro_awb', 'meta_compare' => 'EXISTS' ) + $q ) as $o ) { // phpcs:ignore
		$n = (string) $o->get_meta( '_mro_awb' ); $al = (string) $o->get_meta( '_mro_curier' ); if ( '' === $n || '' === $al ) { continue; }
		foreach ( array_keys( $r ) as $k ) { if ( $k === $al ) { $r[ $k ][ $o->get_id() ] = $n; } else { unset( $r[ $k ][ $o->get_id() ] ); } }
	}
	return array_map( 'array_filter', $r );
}
function mro_colete_pe_drum( string $curier = 'sameday' ): array { return mro_colete_toate( array_intersect_key( mro_colete_curieri(), array( $curier => 1 ) ) )[ $curier ] ?? array(); }
/** Optiunea in care sta problema cu legatura la un curier. */
function mro_colete_optiune( string $curier ): string { return 'mro_colete_eroare' . ( 'sameday' === $curier ? '' : "_$curier" ); }

/**
 * La 15 minute: intai coletele neintrebate de mult, fiecare cel mult o data pe ora. Timpul se imparte intre curieri, ca unul care raspunde greu sa nu-i tina pe loc pe
 * ceilalti. Dupa o pauza a cron-ului, prima trecere recupereaza singura, fiindca intreaba unde e coletul acum, nu ce s-a schimbat intre timp.
 */
function mro_colete_verifica(): void {
	if ( ! mro_set( 'stari-comanda', 'sameday' ) || get_transient( 'mro_colete_lucru' ) ) { return; }
	$curieri = array_filter( mro_colete_curieri(), fn( $c ) => $c->cont() ); $toate = $curieri ? array_filter( mro_colete_toate( $curieri ) ) : array(); if ( ! $toate ) { return; }
	set_transient( 'mro_colete_lucru', 1, 5 * MINUTE_IN_SECONDS ); $ids = array(); foreach ( $toate as $l ) { $ids += $l; } $cand = array_intersect_key( (array) get_option( 'mro_colete_cand', array() ), $ids ); $gata = time() + 40; $raman = count( $toate );
	foreach ( $toate as $k => $l ) { $cand = mro_colete_intreaba( $k, $curieri[ $k ], $l, $cand, time() + (int) ( max( 0, $gata - time() ) / $raman-- ) ); }
	update_option( 'mro_colete_cand', $cand, false ); delete_transient( 'mro_colete_lucru' );
}
/** Un curier, pana la ora $pana si cel mult 60 de cereri. Intoarce cand a fost intrebat ultima data de fiecare colet. */
function mro_colete_intreaba( string $k, object $c, array $l, array $cand, int $pana ): array {
	$l = array_filter( $l, fn( $id ) => time() - ( $cand[ $id ] ?? 0 ) >= 45 * MINUTE_IN_SECONDS, ARRAY_FILTER_USE_KEY ); uksort( $l, fn( $a, $b ) => ( $cand[ $a ] ?? 0 ) <=> ( $cand[ $b ] ?? 0 ) ); $n = 0; $esec = 0; $eroare = '';
	foreach ( array_chunk( $l, max( 1, $c->bucata ), true ) as $b ) {
		if ( $n >= 60 || $n && time() > $pana ) { break; } ++$n;
		try { $v = $c->intreaba( $b ); } catch ( MRO_Curier_Eroare $e ) {
			// Un singur colet la care raspunde cu eroare nu le tine pe loc pe celelalte: trece la coada si incearca urmatorul.
			$eroare = $e->getMessage(); if ( $e->cont || ++$esec > 1 ) { break; } foreach ( $b as $id => $awb ) { $cand[ $id ] = time() - 30 * MINUTE_IN_SECONDS; } continue;
		}
		$esec = 0; $eroare = ''; mro_proaspat( ...array_keys( $b ) ); foreach ( $b as $id => $awb ) { $cand[ $id ] = time(); $o = isset( $v[ $id ] ) ? wc_get_order( $id ) : null; if ( $o ) { mro_colet_aplica( $o, $awb, $v[ $id ], $c->nume ); } }
	}
	$op = mro_colete_optiune( $k ); if ( $eroare ) { $x = get_option( $op, array() ); update_option( $op, array( 'de_la' => $x['de_la'] ?? time(), 'text' => $eroare ), false ); } elseif ( $n ) { delete_option( $op ); } return $cand;
}

/** AWB-ul pe care comanda il are deja, scris de mana sau facut cu pluginul curierului. */
function mro_awb_deja( WC_Order $o ): string { $c = mro_curier_al( $o ); return (string) $o->get_meta( '_mro_awb' ) ?: ( $c ? $c->awb( $o ) : mro_sameday_awb( $o->get_id() ) ); }
/** Programeaza AWB-ul automat peste $minute, daca functia e pornita si curierul comenzii il poate face fara tine. */
function mro_awb_programeaza( WC_Order $o, int $minute ): void {
	if ( $minute < 1 || (int) mro_set( 'stari-comanda', 'awb_auto' ) < 1 || ! $o->has_status( 'processing' ) ) { return; } $c = mro_curier_al( $o );
	if ( $c ? ! $c->awb_singur || ! $c->cont() : ! array_filter( $o->get_shipping_methods(), fn( $x ) => 'samedaycourier' === $x->get_method_id() ) ) { return; }
	if ( ! as_has_scheduled_action( 'mro_awb_singur', array( $o->get_id() ) ) ) { as_schedule_single_action( time() + $minute * MINUTE_IN_SECONDS, 'mro_awb_singur', array( $o->get_id() ), 'magazin-ro' ); }
}
/** AWB-ul facut singur. O nereusita ramane scrisa in comanda si nu se reia singura, ca sa nu iasa doua AWB-uri. */
function mro_awb_singur( int $id ): void {
	$o = wc_get_order( $id ); if ( ! $o instanceof WC_Order || mro_local() || ! $o->has_status( 'processing' ) || 'yes' === $o->get_meta( '_order_withdrawal_requested' ) || '' !== mro_awb_deja( $o ) ) { return; }
	// O comanda neconfirmata de client sau de unit cu alta isi asteapta raspunsul. Functia care o tine pe loc o porneste apoi, cu mro_awb_programeaza().
	if ( apply_filters( 'mro_awb_asteapta', false, $o ) ) { return; }
	// In vacanta nu e cine sa dea coletul curierului: AWB-ul se face in dimineata in care te intorci.
	if ( function_exists( 'mro_in_vacanta' ) && mro_activ( 'vacanta' ) && mro_in_vacanta() ) { as_schedule_single_action( mro_vacanta_din()->getTimestamp(), 'mro_awb_singur', array( $id ), 'magazin-ro' ); return; }
	$c = mro_curier_al( $o ); $err = $c ? $c->fa_awb( $o ) : mro_sameday_fa_awb( $id ); $o = wc_get_order( $id );
	if ( '' === $err ) { $o->add_order_note( 'AWB făcut singur: ' . mro_awb_deja( $o ) ); return; }
	$o->update_meta_data( '_mro_colet_problema', "AWB-ul nu s-a făcut singur: $err" ); $o->save(); $o->add_order_note( "AWB-ul nu s-a făcut singur: $err Fă-l din butonul „Generează AWB”." );
}
