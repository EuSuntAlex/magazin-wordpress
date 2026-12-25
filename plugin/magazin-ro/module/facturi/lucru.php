<?php
/**
 * Cand si cum pleaca un document. Nimic nu se trimite direct din comanda: schimbarile doar programeaza o lucrare, iar ea compara documentele facute cu
 * ce are nevoie comanda si il face pe urmatorul. De aceea o lucrare pornita de doua ori sau reluata dupa o eroare nu face doua facturi.
 *
 * Pe comanda: _mro_facturi (documentele), _mro_factura_nr (numerele, pentru cautare), _mro_factura_asteapta (de cand are ceva de trimis),
 * _mro_factura_trimite (documentul aflat pe drum), _mro_factura_problema (ce vede omul in „De făcut azi”).
 */
defined( 'ABSPATH' ) || exit;
if ( function_exists( 'mro_facturi_cheie' ) ) { return; }

function mro_facturi_cheie(): string { return defined( 'MRO_FACTURI_CHEIE' ) ? (string) MRO_FACTURI_CHEIE : mro_dezvaluie( (string) mro_set( 'facturi', 'cheie' ) ); }
function mro_facturi_cif(): string { return strtoupper( (string) preg_replace( '/\s+/', '', mro_firma( 'cui' ) ) ); }
/** Clasa programului de facturare ales in setari sau '' daca nu e ales niciunul. */
function mro_facturi_serviciu( string $s = '' ): string { return array( 'smartbill' => 'MRO_SmartBill', 'oblio' => 'MRO_Oblio' )[ $s ?: (string) mro_set( 'facturi', 'serviciu' ) ] ?? ''; }
/** Pe calculatorul tau nu pleaca facturi: o copie a magazinului clientului ar face facturi adevarate. */
function mro_facturi_merg(): bool { return mro_facturi_serviciu() && ( ! mro_local() || ( defined( 'MRO_FACTURI_LOCAL' ) && MRO_FACTURI_LOCAL ) ); }
/** Starile de la care pleaca factura: cea aleasa si cele de dupa ea. */
function mro_facturi_stari(): array { $s = array( 'processing', 'expediata', 'completed' ); $i = array_search( mro_set( 'facturi', 'stare' ), $s, true ); return array_slice( $s, false === $i ? 1 : $i ); }
function mro_facturi_alt_plugin(): string { foreach ( (array) get_option( 'active_plugins', array() ) as $p ) { if ( preg_match( '/smartbill|oblio/i', (string) $p, $m ) ) { return 'oblio' === strtolower( $m[0] ) ? 'Oblio' : 'SmartBill'; } } return ''; }
/** De ce nu poate pleca nicio factura. '' = poate. */
function mro_facturi_lipsa(): string {
	$a = mro_facturi_alt_plugin(); if ( $a ) { return "E pornit și pluginul $a, deci ar ieși facturi duble. Oprește unul dintre ele: pluginul sau funcția „Facturi”."; }
	$l = array_keys( array_filter( array( 'emailul contului' => ! mro_set( 'facturi', 'email' ), 'cheia' . ( mro_set( 'facturi', 'cheie' ) ? ' (cea salvată nu se mai poate citi, de exemplu după mutarea pe alt domeniu)' : '' ) => ! mro_facturi_cheie(), 'seria' => ! mro_set( 'facturi', 'serie' ), 'CUI-ul firmei, la „Date firmă”' => ! mro_facturi_cif() ) ) );
	return $l ? 'Completează în Magazin > Funcții > Facturi: ' . implode( ', ', $l ) . '.' : '';
}
function mro_facturi_text( string $t ): string { return mb_substr( trim( (string) preg_replace( array( '/<.*/s', '/\s+/' ), array( '', ' ' ), $t ) ), 0, 240 ); }
/** Un pret de 33.33 trebuie sa plece 33.33, nu 33.329999999999998, cum il scriu unele gazduiri. */
function mro_facturi_json( array $d ): string { $p = ini_set( 'serialize_precision', '-1' ); $j = (string) wp_json_encode( $d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ); if ( false !== $p ) { ini_set( 'serialize_precision', $p ); } return $j; } // phpcs:ignore

/**
 * O cerere catre programul de facturare: [cod, corp, JSON citit]. Erorile au trei feluri: „nesigur” (nu stim daca documentul s-a facut), „stai” (prea
 * multe cereri, il lasam in pace) si „definitiv” (nu trece de la sine, il repara omul). Cererile se raresc, ca sa nu ajungem la limita lor.
 */
function mro_facturi_http( string $nume, string $u, array $a ) {
	static $ultima = 0.0; $p = (float) apply_filters( 'mro_facturi_pauza', 0.4 ) - ( microtime( true ) - $ultima ); if ( $p > 0 ) { usleep( (int) ( $p * 1000000 ) ); }
	$r = wp_remote_request( $u, $a + array( 'timeout' => 25, 'redirection' => 0, 'user-agent' => 'Magazin RO' ) ); $ultima = microtime( true );
	if ( is_wp_error( $r ) ) { return new WP_Error( 'nesigur', "$nume nu a răspuns: " . mro_facturi_text( $r->get_error_message() ) ); } $cod = (int) wp_remote_retrieve_response_code( $r );
	if ( 429 === $cod ) { return new WP_Error( 'stai', "$nume a primit prea multe cereri deodată." ); } if ( $cod >= 500 ) { return new WP_Error( 'nesigur', "$nume are o problemă la el (eroarea $cod)." ); }
	$c = (string) wp_remote_retrieve_body( $r ); return array( $cod, $c, json_decode( $c, true ) );
}

function mro_factura_documente( WC_Order $o ): array { $d = $o->get_meta( '_mro_facturi' ); return is_array( $d ) ? array_values( $d ) : array(); }
/** Documentele de la ultima factura incoace: factura si stornourile ei. */
function mro_factura_ciclu( array $docs ): array { $k = array_keys( array_column( $docs, 'fel' ), 'factura', true ); return $k ? array_slice( $docs, end( $k ) ) : array(); }
/** Cat a ramas nestornat din ultima factura, pe cote de TVA. */
function mro_factura_rest( array $docs ): array { $r = array(); foreach ( mro_factura_ciclu( $docs ) as $d ) { foreach ( $d['cote'] as $k => $v ) { $r[ $k ] = ( $r[ $k ] ?? 0 ) + $v; } } return $r; }
/** Factura in vigoare, adica nestornata cu totul, sau null. */
function mro_factura_activa( WC_Order $o ): ?array { $c = mro_factura_ciclu( mro_factura_documente( $o ) ); return $c && array_sum( mro_factura_rest( $c ) ) > 0 ? $c[0] : null; }
/** Documentul din programul de facturare are suma de care are nevoie comanda? La storno nu conteaza semnul: nu e scris nicaieri daca programul il arata cu minus. */
function mro_factura_la_fel( array $x, array $d ): bool { return $x['total'] === $d['total'] || ( 'storno' === $d['fel'] && -$x['total'] === $d['total'] ); }
/** Numarul e deja legat de o comanda. „FCT 101” poate exista si in SmartBill, si in Oblio, deci conteaza si programul. */
function mro_factura_folosita( string $k ): bool {
	$l = wc_get_orders( array( 'type' => 'shop_order', 'limit' => 20, 'status' => array_merge( array_keys( wc_get_order_statuses() ), array( 'trash' ) ), 'meta_key' => '_mro_factura_nr', 'meta_value' => $k ) ); // phpcs:ignore
	foreach ( $l as $o ) { foreach ( mro_factura_documente( $o ) as $d ) { if ( "{$d['serie']} {$d['numar']}" === $k && mro_set( 'facturi', 'serviciu' ) === $d['serviciu'] ) { return true; } } } return false;
}

/**
 * Documentul care lipseste acum comenzii: factura, stornoul unei rambursari sau stornoul a tot ce a ramas. null = nu lipseste nimic, WP_Error = lipseste,
 * dar nu se poate face. $de_mana: omul are deja documentul si vrea doar sa il lege, deci nu conteaza starea comenzii si datele clientului.
 */
function mro_factura_urmatoarea( WC_Order $o, bool $de_mana = false ) {
	$docs = mro_factura_documente( $o ); $rest = mro_factura_rest( $docs ); $ramas = (int) array_sum( $rest ); $nr = $o->get_order_number(); $ids = fn( array $l ) => array_map( fn( $r ) => $r->get_id(), $l );
	$ramb = array_values( array_filter( array_reverse( $o->get_refunds() ), fn( $r ) => mro_factura_bani( $r->get_amount() ) > 0 ) );
	$d = array( 'serviciu' => (string) mro_set( 'facturi', 'serviciu' ), 'serie' => (string) mro_set( 'facturi', 'serie' ), 'data' => wp_date( 'Y-m-d' ), 'comanda' => $nr, 'randuri' => array(), 'client' => array(), 'intreg' => false, 'incasat' => '', 'initial' => array() );
	if ( $ramas > 0 ) {
		$c = mro_factura_ciclu( $docs ); $f = $c[0]; $facute = array_merge( array(), ...array_column( $docs, 'ramb' ) ); $noi = array_values( array_filter( $ramb, fn( $r ) => ! in_array( $r->get_id(), $facute, true ) ) );
		// Se storneaza tot: comanda anulata, colet intors cu rambursul neincasat sau factura refacuta. La un colet intors si platit, stornoul asteapta rambursarea, ca sa aiba suma ei.
		$tot = $o->has_status( 'cancelled' ) || ( $o->has_status( 'returnata' ) && ! $o->get_date_paid() ) || $o->get_meta( '_mro_factura_refa' ); if ( ! $tot && ! $noi ) { return null; }
		if ( $f['serviciu'] !== $d['serviciu'] ) { return new WP_Error( 'definitiv', "Factura {$f['serie']} {$f['numar']} e făcută în " . mro_facturi_serviciu( $f['serviciu'] )::NUME . ', nu în programul de acum. Storneaz-o acolo, apoi alege „Ascunde avertizarea despre factură”.' ); }
		$suma = $tot ? $ramas : min( $ramas, mro_factura_bani( $noi[0]->get_amount() ) ); $f_nr = "{$f['serie']} {$f['numar']}";
		$d = array( 'fel' => 'storno', 'total' => -$suma, 'ramb' => $ids( $tot ? $noi : array( $noi[0] ) ), 'initial' => array( $f['serie'], $f['numar'] ), 'intreg' => 1 === count( $c ) && $suma === $f['total'], 'mentiune' => "Storno pentru factura $f_nr din " . mro_factura_data( $f['data'] ) . ", comanda $nr." ) + $d;
		if ( $d['intreg'] ) { $d['serie'] = $f['serie']; } else { $d['randuri'] = $tot ? mro_factura_randuri_suma( -$ramas, $rest, "Storno factura $f_nr, ce a mai rămas" ) : mro_factura_randuri_storno( $o, $noi[0], $rest, "Rambursare, comanda $nr" ); }
		$d['cote'] = $d['intreg'] ? array_map( fn( $v ) => -$v, $rest ) : mro_factura_pe_cote( $d['randuri'] );
		if ( ! $d['intreg'] && ! $de_mana ) { $x = $o->get_meta( '_mro_factura_client' ); $d['client'] = is_array( $x ) ? $x : mro_factura_client( $o ); if ( is_wp_error( $d['client'] ) ) { return $d['client']; } }
	} else {
		if ( $o->has_status( array( 'cancelled', 'refunded', 'failed', 'refuzata', 'returnata', 'trash', 'checkout-draft' ) ) || ( ! $de_mana && ! $o->get_meta( '_mro_factura_ceruta' ) && ! $o->has_status( mro_facturi_stari() ) ) ) { return null; }
		$t = mro_factura_bani( $o->get_total() ) - array_sum( array_map( fn( $r ) => mro_factura_bani( $r->get_amount() ), $ramb ) ); if ( $t <= 0 ) { return null; }
		if ( 'RON' !== $o->get_currency() ) { return new WP_Error( 'definitiv', 'Comanda e în ' . $o->get_currency() . '. Magazinul face singur doar facturi în lei.' ); }
		$r = mro_factura_randuri( $o, $ramb ); if ( is_wp_error( $r ) ) { return $r; }
		$d = array( 'fel' => 'factura', 'total' => $t, 'randuri' => $r, 'cote' => mro_factura_pe_cote( $r ), 'ramb' => $ids( $ramb ), 'mentiune' => "Comanda $nr din " . wp_date( 'd.m.Y', $o->get_date_created() ? $o->get_date_created()->getTimestamp() : time() ) . '.' ) + $d; if ( $de_mana ) { return $d; }
		$d['client'] = mro_factura_client( $o ); if ( is_wp_error( $d['client'] ) ) { return $d['client']; }
		if ( mro_set( 'facturi', 'incasare' ) && $o->get_date_paid() ) { $d['incasat'] = array( 'bacs' => 'transfer', 'cod' => 'ramburs' )[ $o->get_payment_method() ] ?? 'card'; }
	}
	// 0% poate insemna scutit, taxare inversa sau in afara TVA. Asta o hotaraste contabilul, nu magazinul.
	$zero = array_values( array_filter( $d['randuri'], fn( $r ) => 0.0 === $r['cota'] ) ); if ( $zero && ! $de_mana && ! mro_set( 'facturi', 'tva_zero' ) ) { return new WP_Error( 'definitiv', "„{$zero[0]['nume']}” are TVA 0%. Întreabă contabilul ce cotă de 0% se folosește și scrie-i numele în Magazin > Funcții > Facturi." ); }
	return $d;
}

/** Trimite documentul si il trece in comanda. Inainte de trimitere ramane un semn cu ce s-a trimis: daca raspunsul se pierde, data viitoare documentul se cauta, nu se face inca o data. */
function mro_factura_trimite( WC_Order $o, array $d ) {
	$l = mro_facturi_lipsa(); if ( $l ) { return new WP_Error( 'definitiv', $l ); } $s = mro_facturi_serviciu(); $semn = $o->get_meta( '_mro_factura_trimite' ); $cheie = wp_generate_uuid4();
	if ( is_array( $semn ) && $semn['serviciu'] === $d['serviciu'] ) {
		$g = $s::regaseste( $semn, 'mro_factura_folosita' ); if ( is_wp_error( $g ) ) { return $g; } if ( $g ) { mro_factura_scrie( $o, $semn, $g, 'Răspunsul se pierduse; am găsit documentul în ' . $s::NUME . '.' ); return true; }
		$cheie = $semn['cheie'];
	}
	$i = $s::inainte( $d ); if ( is_wp_error( $i ) ) { return $i; }
	$semn = $i + array( 'cheie' => $cheie ) + array_diff_key( $d, array( 'randuri' => 1 ) ); $o->update_meta_data( '_mro_factura_trimite', $semn ); $o->save();
	$r = $s::emite( $d, $cheie ); if ( is_wp_error( $r ) ) { if ( 'nesigur' !== $r->get_error_code() ) { $o->delete_meta_data( '_mro_factura_trimite' ); $o->save(); } return $r; }
	mro_factura_scrie( $o, $d, $r );
	// Totalul din programul de facturare e cel care conteaza. Daca difera de al nostru, omul trebuie sa stie.
	$x = $s::citeste( $r['serie'], $r['numar'] ); if ( is_array( $x ) && ! mro_factura_la_fel( $x, $d ) ) { mro_factura_problema( $o, "Verifică {$r['serie']} {$r['numar']}: în " . $s::NUME . ' are ' . mro_factura_lei( $x['total'] ) . ', iar în magazin ' . mro_factura_lei( $d['total'] ) . '. Dacă e în regulă, alege „Ascunde avertizarea despre factură”.', true ); }
	return true;
}

function mro_factura_scrie( WC_Order $o, array $d, array $r, string $nota = '' ): void {
	$docs = mro_factura_documente( $o ); $k = "{$r['serie']} {$r['numar']}"; $storno = 'storno' === $d['fel']; $s = mro_facturi_serviciu( $d['serviciu'] );
	$docs[] = array( 'fel' => $d['fel'], 'serviciu' => $d['serviciu'], 'serie' => $r['serie'], 'numar' => $r['numar'], 'data' => $d['data'], 'total' => $d['total'], 'cote' => $d['cote'], 'link' => $r['link'], 'ramb' => $d['ramb'], 'initial' => implode( ' ', $d['initial'] ) );
	$o->update_meta_data( '_mro_facturi', $docs ); $o->add_meta_data( '_mro_factura_nr', $k ); foreach ( array( 'trimite', 'incercari', $storno ? 'refa' : 'ceruta' ) as $x ) { $o->delete_meta_data( "_mro_factura_$x" ); }
	if ( ! $storno ) { if ( $d['client'] ) { $o->update_meta_data( '_mro_factura_client', $d['client'] ); } else { $o->delete_meta_data( '_mro_factura_client' ); } }
	if ( method_exists( $s, 'spv' ) ) { $o->update_meta_data( '_mro_efactura', time() ); } $o->save();
	$o->add_order_note( ( $storno ? 'Storno ' : 'Factura ' ) . "$k din " . $s::NUME . ', ' . mro_factura_lei( $d['total'] ) . '.' . ( $nota ? " $nota" : '' ) ); do_action( 'mro_factura_facuta', $o, end( $docs ) );
}

/** Ce vede omul in comanda si in „De făcut azi”. $ramane: nu dispare singura, trebuie ascunsa de cineva care s-a uitat. */
function mro_factura_problema( WC_Order $o, string $t, bool $ramane = false ): void { $o->update_meta_data( '_mro_factura_problema', $t ); if ( $ramane ) { $o->update_meta_data( '_mro_factura_de_vazut', 1 ); } $o->save(); }

function mro_factura_programeaza( WC_Order $o, int $peste = 60 ): void {
	if ( ! $o->get_meta( '_mro_factura_asteapta' ) ) { $o->update_meta_data( '_mro_factura_asteapta', time() ); $o->save(); }
	$a = array( $o->get_id() ); $t = as_next_scheduled_action( 'mro_factura', $a, 'magazin-ro' ); if ( is_int( $t ) ) { if ( $t <= time() + $peste ) { return; } as_unschedule_all_actions( 'mro_factura', $a, 'magazin-ro' ); }
	as_schedule_single_action( time() + $peste, 'mro_factura', $a, 'magazin-ro' );
}
/** Un singur document deodata in tot magazinul. Lacatul expira singur, daca procesul moare. */
function mro_facturi_zavor(): bool {
	global $wpdb; $t = time(); $n = 'mro_facturi_zavor'; $w = $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'off')", $n, $t + 300 );
	return $wpdb->query( $w ) || $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value=%s WHERE option_name=%s AND CAST(option_value AS UNSIGNED) < %d", $t + 300, $n, $t ) ); // phpcs:ignore
}
function mro_facturi_descuie(): void { global $wpdb; $wpdb->delete( $wpdb->options, array( 'option_name' => 'mro_facturi_zavor' ) ); }

/** Lucrarea unei comenzi. Intoarce eroarea, pentru cine a apasat „Emite factura acum”; cea programata o scrie in comanda. */
function mro_factura_lucreaza( int $id ): ?WP_Error {
	global $wpdb; $o = wc_get_order( $id ); if ( ! $o instanceof WC_Order || ! mro_facturi_merg() || ! $o->get_meta( '_mro_factura_asteapta' ) ) { return null; }
	$stai = (int) get_transient( 'mro_facturi_stai' ) - time(); if ( $stai > 0 ) { mro_factura_programeaza( $o, $stai + wp_rand( 5, 600 ) ); return new WP_Error( 'stai', mro_facturi_serviciu()::NUME . ' a primit prea multe cereri deodată.' ); }
	if ( ! mro_facturi_zavor() ) { mro_factura_programeaza( $o, wp_rand( 60, 120 ) ); return new WP_Error( 'stai', 'Se trimite altă factură chiar acum.' ); }
	try {
		for ( $i = 0; $i < 6; $i++ ) {
			$o = wc_get_order( $id ); $d = mro_factura_urmatoarea( $o ); $semn = is_array( $o->get_meta( '_mro_factura_trimite' ) );
			// Nu mai lipseste nimic. Un document pe drum trebuie insa lamurit, chiar daca intre timp comanda s-a anulat.
			if ( null === $d && $semn ) { $g = mro_factura_lamureste( $o ); if ( is_wp_error( $g ) ) { return mro_factura_esec( $o, $g ); } continue; }
			if ( null === $d ) { foreach ( array( 'asteapta', 'incercari', 'ceruta', 'refa' ) as $x ) { $o->delete_meta_data( "_mro_factura_$x" ); } if ( ! $o->get_meta( '_mro_factura_de_vazut' ) ) { $o->delete_meta_data( '_mro_factura_problema' ); } $o->save(); as_unschedule_all_actions( 'mro_factura', array( $id ), 'magazin-ro' ); return null; }
			$r = is_wp_error( $d ) ? $d : mro_factura_trimite( $o, $d ); if ( is_wp_error( $r ) ) { return mro_factura_esec( $o, $r ); }
			$wpdb->update( $wpdb->options, array( 'option_value' => time() + 300 ), array( 'option_name' => 'mro_facturi_zavor' ) );
		}
	} finally { mro_facturi_descuie(); } return null;
}
/** Documentul aflat pe drum: il trece in comanda daca s-a facut, altfel uita de el. */
function mro_factura_lamureste( WC_Order $o ) {
	$semn = $o->get_meta( '_mro_factura_trimite' ); $s = mro_facturi_serviciu( $semn['serviciu'] ); $g = mro_set( 'facturi', 'serviciu' ) === $semn['serviciu'] ? $s::regaseste( $semn, 'mro_factura_folosita' ) : null; if ( is_wp_error( $g ) ) { return $g; }
	if ( $g ) { mro_factura_scrie( $o, $semn, $g, 'Răspunsul se pierduse; am găsit documentul în ' . $s::NUME . '.' ); } else { $o->delete_meta_data( '_mro_factura_trimite' ); $o->save(); } return true;
}
/** Ce nu trece de la sine se arata imediat; o pana la ei, abia dupa a treia incercare. */
function mro_factura_esec( WC_Order $o, WP_Error $e ): WP_Error {
	$s = mro_facturi_serviciu(); if ( 'stai' === $e->get_error_code() ) { set_transient( 'mro_facturi_stai', time() + $s::PAUZA, $s::PAUZA ); mro_factura_programeaza( $o, $s::PAUZA + wp_rand( 5, 600 ) ); return $e; }
	$n = (int) $o->get_meta( '_mro_factura_incercari' ) + 1; $o->update_meta_data( '_mro_factura_incercari', $n ); $o->save(); $om = 'definitiv' === $e->get_error_code();
	if ( $om || $n >= 3 ) { mro_factura_problema( $o, $e->get_error_message() . ( $om ? '' : ' Mai încerc singur.' ) ); }
	if ( ! $om ) { mro_factura_programeaza( $o, MINUTE_IN_SECONDS * ( array( 1 => 5, 15, 60, 180, 720 )[ $n ] ?? 1440 ) ); } return $e;
}

/** O factura care asteapta de peste o zi inseamna ca sarcinile programate nu ruleaza, deci nici nu are cine sa spuna. O spune panoul, cand il deschizi. */
function mro_facturi_intarziate(): void {
	if ( ! mro_facturi_merg() ) { return; } $l = wc_get_orders( array( 'type' => 'shop_order', 'limit' => 100, 'meta_query' => array( array( 'key' => '_mro_factura_asteapta', 'value' => time() - DAY_IN_SECONDS, 'compare' => '<', 'type' => 'NUMERIC' ), array( 'key' => '_mro_factura_problema', 'compare' => 'NOT EXISTS' ) ) ) ); // phpcs:ignore
	foreach ( $l as $o ) { mro_factura_problema( $o, 'Factura așteaptă de peste o zi, deci sarcinile programate ale site-ului nu rulează. Vezi rândul „Sarcini programate” din Magazin > Verificare.' ); }
}

/** Comenzile care au ceva de trimis: o data pe zi si dupa ce se schimba setarile. */
function mro_facturi_reia(): void {
	if ( ! mro_facturi_merg() ) { return; }
	foreach ( wc_get_orders( array( 'type' => 'shop_order', 'limit' => 500, 'orderby' => 'id', 'order' => 'ASC', 'meta_key' => '_mro_factura_asteapta', 'meta_compare' => 'EXISTS' ) ) as $i => $o ) { mro_factura_programeaza( $o, 5 + 4 * $i ); } // phpcs:ignore
}

/** O factura facuta de mana in programul de facturare, trecuta la comanda: de aici inainte magazinul stie de ea si o poate storna. */
function mro_factura_leaga( WC_Order $o, string $nr ) {
	$nr = trim( $nr ); if ( ! preg_match( '/^(\S.*?)\s+(\d+)$/u', $nr, $m ) && ! preg_match( '/^(.*\D)(\d+)$/u', $nr, $m ) ) { return new WP_Error( 'scris', 'Scrie seria și numărul, de exemplu „FCT 123”.' ); }
	$s = mro_facturi_serviciu(); $l = $s ? mro_facturi_lipsa() : 'Alege întâi programul de facturare, în Magazin > Funcții > Facturi.'; if ( $l ) { return new WP_Error( 'setari', $l ); }
	$d = mro_factura_urmatoarea( $o, true ); if ( is_wp_error( $d ) ) { return $d; } if ( ! $d ) { return new WP_Error( 'complet', 'Comanda nu are nevoie de alt document.' ); }
	$x = $s::citeste( trim( $m[1] ), $m[2] ); if ( is_wp_error( $x ) ) { return $x; } if ( ! $x ) { return new WP_Error( 'lipsa', $s::NUME . " nu are factura $nr." ); } $k = "{$x['serie']} {$x['numar']}"; if ( mro_factura_folosita( $k ) ) { return new WP_Error( 'dubla', "$k e deja la altă comandă." ); }
	if ( ! mro_factura_la_fel( $x, $d ) ) { return new WP_Error( 'total', "$k are " . mro_factura_lei( $x['total'] ) . ', dar comenzii îi trebuie ' . ( 'storno' === $d['fel'] ? 'un storno' : 'o factură' ) . ' de ' . mro_factura_lei( $d['total'] ) . '.' ); }
	foreach ( array( '_mro_factura_problema', '_mro_factura_de_vazut' ) as $c ) { $o->delete_meta_data( $c ); } mro_factura_scrie( $o, $d, $x, 'Făcută de mână și legată de comandă.' ); return true;
}

/** Emailul cu factura: linkul si PDF-ul. */
function mro_factura_email( int $id, string $nr ): void {
	$o = wc_get_order( $id ); $d = $o ? current( array_filter( mro_factura_documente( $o ), fn( $x ) => "{$x['serie']} {$x['numar']}" === $nr ) ) : null; if ( ! $d || ! is_email( $o->get_billing_email() ) || ! mro_facturi_merg() ) { return; }
	$s = mro_facturi_serviciu( $d['serviciu'] ); $p = mro_set( 'facturi', 'serviciu' ) === $d['serviciu'] ? $s::pdf( $d ) : ''; $f = str_starts_with( $p, '%PDF' ) ? get_temp_dir() . 'mro-' . mro_nou_token() . '.pdf' : ''; if ( $f && false === file_put_contents( $f, $p ) ) { $f = ''; } // phpcs:ignore
	if ( ! $f && ! $d['link'] ) { $o->add_order_note( "Emailul cu $nr nu a plecat: nu am putut lua PDF-ul din " . $s::NUME . '. Încearcă din „Acțiuni comandă”.' ); return; }
	$storno = 'storno' === $d['fel']; $t = ( $storno ? 'Storno' : 'Factura' ) . ' pentru comanda ' . $o->get_order_number(); $cont = $o->get_customer_id() ? ' O găsești și în contul tău, la comanda ' . $o->get_order_number() . '.' : '';
	$h = '<p>Bună, ' . esc_html( $o->get_billing_first_name() ) . '!</p><p>' . esc_html( ( $storno ? "Factura de stornare $nr din " : "Factura $nr din " ) . mro_factura_data( $d['data'] ) . ', de ' . mro_factura_lei( $d['total'] ) . ', ' . ( $f ? 'e atașată.' : 'e gata.' ) . $cont ) . '</p>' . ( $d['link'] ? mro_buton_email( $d['link'], $storno ? 'Vezi stornoul' : 'Vezi factura' ) : '' );
	$ok = mro_email( $o->get_billing_email(), $t, $t, $h, array(), $f ? array( 'Factura-' . sanitize_file_name( str_replace( ' ', '-', $nr ) ) . '.pdf' => $f ) : array() ); if ( $f ) { wp_delete_file( $f ); }
	$o->add_order_note( $ok ? "Clientul a primit $nr pe email." : "Emailul cu $nr nu a plecat." );
}

/** Proba din Magazin > Verificare: doar citeste seriile si cotele de TVA, nu face nicio factura. */
function mro_facturi_amprenta(): string { return md5( wp_json_encode( array( mro_set( 'facturi', 'serviciu' ), mro_set( 'facturi', 'email' ), mro_facturi_cheie(), mro_set( 'facturi', 'serie' ), mro_facturi_cif() ) ) ); }
function mro_facturi_proba() {
	$s = mro_facturi_serviciu(); $l = $s ? mro_facturi_lipsa() : 'Nu ai ales programul de facturare.'; if ( $l ) { return new WP_Error( 'setari', $l ); } $p = $s::proba(); if ( is_wp_error( $p ) ) { return $p; } list( $serii, $cote ) = $p; $serie = (string) mro_set( 'facturi', 'serie' );
	if ( ! isset( $serii[ $serie ] ) ) { return new WP_Error( 'serie', 'Contul ' . $s::NUME . " nu are seria de facturi „{$serie}”. " . ( $serii ? 'Are: ' . implode( ', ', array_keys( $serii ) ) . '.' : 'Nu are nicio serie.' ) ); }
	$cote = array_map( 'floatval', array_values( $cote ) ); $lipsa = array(); foreach ( wc_tax_enabled() ? array_merge( array( '' ), WC_Tax::get_tax_class_slugs() ) : array() as $c ) { foreach ( WC_Tax::get_rates_for_tax_class( $c ) as $x ) { if ( 'RO' === $x->tax_rate_country && ! in_array( (float) $x->tax_rate, $cote, true ) ) { $lipsa[] = (float) $x->tax_rate . '%'; } } }
	if ( $lipsa ) { return new WP_Error( 'cote', 'Contul ' . $s::NUME . ' nu are cota de TVA de ' . implode( ' și ', array_unique( $lipsa ) ) . ', folosită în magazin.' ); }
	update_option( 'mro_facturi_proba', mro_facturi_amprenta(), false ); $c = array_unique( $cote ); rsort( $c );
	return 'Legătura cu ' . $s::NUME . " merge. Seria $serie, urmează {$serii[$serie]}." . ( $c ? ' Cote de TVA: ' . implode( ', ', array_map( fn( $x ) => "$x%", $c ) ) . '.' : ' Fără TVA.' );
}

/** e-Factura: 5 zile lucratoare de la emitere. Doar Oblio spune unde a ajuns factura; la SmartBill se vede numai in contul lor. */
function mro_efactura_verifica(): void {
	if ( ! mro_facturi_merg() || 'oblio' !== mro_set( 'facturi', 'serviciu' ) ) { return; } $l = wc_get_orders( array( 'type' => 'shop_order', 'limit' => 500, 'orderby' => 'id', 'order' => 'ASC', 'meta_key' => '_mro_efactura', 'meta_compare' => 'EXISTS' ) ); // phpcs:ignore
	$are = fn( $d ) => 'oblio' === $d['serviciu'] && empty( $d['spv'] ); $caut = array(); foreach ( $l as $o ) { foreach ( array_filter( mro_factura_documente( $o ), $are ) as $d ) { $caut[ "{$d['serie']} {$d['numar']}" ] = $d['data']; } } if ( ! $caut ) { return; }
	$s = MRO_Oblio::spv( min( $caut ), array_keys( $caut ) ); if ( is_wp_error( $s ) ) { return; } $azi = current_datetime()->format( 'Y-m-d' );
	foreach ( $l as $o ) {
		$docs = mro_factura_documente( $o ); $asteapta = false; $p = '';
		foreach ( $docs as $i => $d ) {
			if ( ! $are( $d ) ) { continue; } $k = "{$d['serie']} {$d['numar']}"; list( $cod, $t, $anulata ) = $s[ $k ] ?? array( -1, 'nu apare în Oblio', false ); if ( 1 === $cod || $anulata ) { $docs[ $i ]['spv'] = 1; continue; } $asteapta = true; $zi = new DateTimeImmutable( $d['data'], wp_timezone() );
			if ( 2 === $cod ) { $p = "ANAF a respins $k" . ( $t ? ": $t" : '' ) . '. Repar-o în Oblio și trimite-o din nou.'; } elseif ( ! $p && $azi >= mro_adauga_zile_lucratoare( $zi, 3 )->format( 'Y-m-d' ) ) { $p = "$k nu a ajuns în e-Factura" . ( $t ? " (Oblio spune: $t)" : '' ) . '. Termenul e ' . mro_adauga_zile_lucratoare( $zi, 5 )->format( 'd.m.Y' ) . '.'; }
		}
		$o->update_meta_data( '_mro_facturi', $docs ); if ( $p ) { $o->update_meta_data( '_mro_efactura_problema', $p ); } else { $o->delete_meta_data( '_mro_efactura_problema' ); } if ( ! $asteapta ) { $o->delete_meta_data( '_mro_efactura' ); } $o->save();
	}
}
