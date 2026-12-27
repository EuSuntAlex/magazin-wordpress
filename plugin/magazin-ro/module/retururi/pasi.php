<?php
/**
 * Pasii unui retur: cerere, acceptare sau refuz, primirea produselor, banii. Fiecare intoarce true sau WP_Error, cu textul pentru cine a apasat butonul.
 * Banii ies intr-un singur loc, mro_retur_plateste(), sub lacat: doua apasari nu pot da banii de doua ori.
 */
defined( 'ABSPATH' ) || exit;
if ( function_exists( 'mro_retur_nou' ) ) { return; }

function mro_retur_nou( WC_Order $o, array $x ): array {
	$r = $x + array( 'nr' => count( mro_retururi( $o ) ) + 1, 'pas' => 'cerut', 'cerut' => time(), 'prin' => 'site', 'q' => array(), 'schimb' => array(), 'acc' => array(), 'pri' => array(), 'iban' => '', 'titular' => '', 'detalii' => '', 'drum' => array() );
	mro_retur_salveaza( $o, $r, 'cerere pentru ' . implode( '; ', mro_retur_lista( $o, $r['q'], $r['schimb'] ) ) . '.' . ( mro_retur_doar_schimb( $r ) ? '' : ' Banii înapoi până pe ' . mro_retur_zi( mro_retur_pana( $r ) ) . '.' ) ); return mro_retur_deschis( $o );
}

/** Verifica un IBAN scris de client sau de tine. Gol e permis: cererea nu se blocheaza din cauza lui. */
function mro_retur_iban_bun( string $x ) { $i = mro_retur_iban_curat( $x ); return '' === $i || mro_iban_valid( $i ) ? $i : new WP_Error( 'iban', 'IBAN-ul nu e scris corect. Verifică-l: în România începe cu RO și are 24 de caractere.' ); }

function mro_retur_inregistreaza( WC_Order $o, array $x ) {
	if ( mro_retur_deschis( $o ) ) { return new WP_Error( 'retur', 'Comanda are deja un retur deschis.' ); }
	$q = mro_retur_ales( $o, $x['n'] ?? array() ); if ( ! $q ) { return new WP_Error( 'retur', 'Scrie câte bucăți se întorc.' ); }
	$i = mro_retur_iban_bun( (string) ( $x['iban'] ?? '' ) ); if ( is_wp_error( $i ) ) { return $i; }
	$d = date_create_immutable( ( $x['data'] ?? '' ) . ' 12:00', wp_timezone() ) ?: new DateTimeImmutable( 'now', wp_timezone() );
	if ( $d->getTimestamp() > time() + DAY_IN_SECONDS || ( $o->get_date_created() && $d->getTimestamp() < $o->get_date_created()->getTimestamp() - DAY_IN_SECONDS ) ) { return new WP_Error( 'retur', 'Data cererii trebuie să fie între data comenzii și azi.' ); }
	$s = function_exists( 'mro_schimb_merge' ) && mro_schimb_merge() ? mro_schimb_verifica( $o, $q, (array) ( $x['schimb'] ?? array() ), true ) : array(); if ( is_wp_error( $s ) ) { return $s; }
	$r = mro_retur_nou( $o, array( 'prin' => 'magazin', 'cerut' => min( time(), $d->getTimestamp() ), 'q' => $q, 'schimb' => $s, 'iban' => $i, 'titular' => sanitize_text_field( $x['titular'] ?? '' ) ) );
	if ( ! empty( $x['email'] ) ) { mro_retur_email( $o, $r, 'inregistrat' ); } return true;
}

/** Produsele intra in stoc o singura data: WooCommerce tine minte, pe fiecare rand, cat a scazut. */
function mro_retur_stoc( WC_Order $o, array $q ): void {
	$l = array(); foreach ( $q as $id => $n ) { $i = $o->get_item( $id ); $n = $i ? min( $n, (int) $i->get_meta( '_reduced_stock' ) ) : 0; if ( $n > 0 ) { $l[ $id ] = array( 'qty' => $n ); } } if ( $l ) { wc_restock_refunded_items( $o, $l ); }
}

/** Mai e ceva de dat inapoi pentru produsele astea: bani sau sold pe cardul cadou? */
function mro_retur_datorie( WC_Order $o, array $q ): bool { $s = mro_retur_socoteala( $o, $q ); return (bool) $o->get_date_paid() && ( $s['max'] > 0 || mro_retur_card_cadou( $o, $q ) > 0 ); }

function mro_retur_accepta( WC_Order $o, array $r, array $x ) {
	$q = mro_retur_ales( $o, $x['n'] ?? array() ); if ( ! $q ) { return new WP_Error( 'retur', 'Scrie câte bucăți accepți. Dacă nu accepți niciuna, refuză returul.' ); }
	$r['acc'] = $q; $mesaj = sanitize_textarea_field( $x['mesaj'] ?? '' ); $acasa = $o->has_status( 'returnata' ) || ( $o->has_status( array( 'on-hold', 'processing' ) ) && empty( $x['plecat'] ) );
	if ( ! $acasa ) {
		// Alte functii isi fac acum partea: produsele noi la un schimb, AWB-ul de retur. Daca una nu poate, returul ramane neacceptat si se vede de ce.
		$r = apply_filters( 'mro_retur_acceptat', $r, $o, $x ); if ( is_wp_error( $r ) ) { return $r; }
		$r['pas'] = 'acceptat'; mro_retur_salveaza( $o, $r, 'acceptat pentru ' . implode( '; ', mro_retur_lista( $o, $q, $r['schimb'] ?? array() ) ) . '.' ); mro_retur_email( $o, $r, 'acceptat', $mesaj ); return true;
	}
	// Produsele sunt la noi: comanda nu a plecat sau coletul s-a intors deja. Nu mai asteptam niciun colet si nu mai e nimic de schimbat.
	$lista = implode( ', ', mro_retur_lista( $o, $q ) ); $r['schimb'] = array(); $r['pri'] = $q; if ( ! mro_retur_datorie( $o, $q ) ) { return mro_retur_scoate( $o, $r, $q, $mesaj ); }
	mro_retur_stoc( $o, $q ); $r['pas'] = 'primit'; mro_retur_salveaza( $o, $r, "acceptat pentru $lista; produsele nu au plecat de la noi." ); mro_retur_email( $o, $r, 'oprit', $mesaj ); return true;
}

/** Nu s-a platit nimic, deci nu e nimic de dat inapoi: produsele ies din comanda, iar cea ramasa goala se anuleaza. */
function mro_retur_scoate( WC_Order $o, array $r, array $q, string $mesaj = '' ) {
	$r['pas'] = 'inchis'; $lista = implode( ', ', mro_retur_lista( $o, $q ) ); $tot = mro_retur_tot( $o, $q ) || $o->has_status( 'returnata' ); $r['lista'] = mro_retur_lista( $o, $q );
	if ( $tot ) {
		mro_retur_salveaza( $o, $r, "închis pentru $lista. Nu s-a plătit nimic, deci nu e nimic de dat înapoi." );
		if ( ! $o->has_status( 'returnata' ) ) { mro_retur_lucreaza( true ); $o->update_status( 'cancelled', 'Clientul s-a retras înainte să plece coletul. ' ); mro_retur_lucreaza( false ); mro_retur_email( $o, $r, 'anulat', $mesaj ); } return true;
	}
	mro_retur_card_pune( $o, mro_retur_card_parte( $o, $q ) );
	mro_retur_stoc( $o, $q );
	foreach ( $q as $id => $n ) {
		$i = $o->get_item( $id, false ); $era = $i->get_quantity(); $f = ( $era - $n ) / $era; if ( $f <= 0 ) { $o->remove_item( $id ); continue; }
		$scade = fn( $l ) => array_map( fn( $v ) => (float) $v * $f, (array) $l ); $tva = $i->get_taxes(); $i->set_quantity( $era - $n ); $i->set_subtotal( (float) $i->get_subtotal() * $f ); $i->set_total( (float) $i->get_total() * $f ); $i->set_taxes( array( 'total' => $scade( $tva['total'] ?? array() ), 'subtotal' => $scade( $tva['subtotal'] ?? array() ) ) ); $i->save();
	}
	$o->save(); $o->update_taxes(); $o->calculate_totals( false ); mro_retur_salveaza( $o, $r, "scos din comandă: $lista. Total nou: " . mro_lei( (float) $o->get_total(), $o->get_currency() ) . '.' ); mro_retur_email( $o, $r, 'scos', $mesaj );
	// Factura facuta deja nu se mai potriveste: se storneaza si se face alta, pe produsele ramase.
	if ( function_exists( 'mro_factura_acum' ) && mro_activ( 'facturi' ) && mro_facturi_merg() && mro_factura_activa( $o ) ) { mro_factura_acum( $o, array( 'refa', 'ceruta' ) ); } return true;
}

function mro_retur_refuza( WC_Order $o, array $r, array $x ) {
	$m = trim( sanitize_textarea_field( $x['motiv'] ?? '' ) ); if ( '' === $m ) { return new WP_Error( 'retur', 'Scrie motivul. Clientul îl primește pe email.' ); }
	$r['pas'] = 'refuzat'; $r['motiv'] = $m; mro_retur_salveaza( $o, $r, "închis fără bani înapoi: $m" ); mro_retur_email( $o, $r, 'refuzat' ); return true;
}

function mro_retur_primeste( WC_Order $o, array $r, array $x ) {
	$q = mro_retur_ales( $o, $x['n'] ?? array() ); if ( ! $q ) { return new WP_Error( 'retur', 'Scrie câte bucăți au ajuns. Dacă nu a ajuns nimic, închide returul fără bani înapoi.' ); } $r['pri'] = $q;
	// Intai schimbul: cele vechi ies din comanda si pornesc cele noi. Daca nu se poate, nimic nu s-a miscat inca.
	if ( ! empty( $r['schimb'] ) && function_exists( 'mro_schimb_primeste' ) ) { $r = mro_schimb_primeste( $o, $r, $x ); if ( is_wp_error( $r ) ) { return $r; } $o = wc_get_order( $o->get_id() ); $q = $r['pri']; }
	$in = array_intersect_key( $q, array_filter( (array) ( $x['stoc'] ?? array() ) ) ); mro_retur_stoc( $o, $in ); $nu = array_diff_key( $q, $in );
	$ce = 'au ajuns ' . implode( ', ', mro_retur_lista( $o, $q ) ) . '.' . ( $nu ? ' Nu intră în stoc: ' . implode( ', ', mro_retur_lista( $o, $nu ) ) . '.' : '' ); $bani = mro_retur_pe_bani( $r, $q );
	if ( ! $bani ) { $r['pas'] = 'schimbat'; mro_retur_salveaza( $o, $r, $ce ); mro_retur_email( $o, $r, 'schimbat' ); return true; }
	if ( ! mro_retur_datorie( $o, $bani ) ) { $r['pas'] = 'inchis'; mro_retur_salveaza( $o, $r, "$ce Nu e nimic de dat înapoi." ); return true; }
	$r['pas'] = 'primit'; mro_retur_salveaza( $o, $r, $ce ); mro_retur_email( $o, $r, 'primit' ); return true;
}

/** Returul platit acum, pentru emailul de rambursare al WooCommerce, care pleaca in timpul rambursarii. */
function mro_retur_acum( ?array $r = null ): ?array { static $x = null; if ( func_num_args() ) { $x = $r; } return $x; }

function mro_retur_plateste( WC_Order $o, array $r, array $x ) {
	$lacat = 'mro_retur_' . $o->get_id(); if ( ! mro_zavor( $lacat, 2 * MINUTE_IN_SECONDS ) ) { return new WP_Error( 'retur', 'Banii se dau înapoi chiar acum. Reîncarcă pagina peste un minut.' ); }
	mro_retur_lucreaza( true );
	try {
		mro_proaspat( $o->get_id() ); $o = wc_get_order( $o->get_id() ); $a = mro_retur_deschis( $o ); if ( ! $a || $a['nr'] !== $r['nr'] || 'primit' !== $a['pas'] ) { return new WP_Error( 'retur', 'Returul s-a schimbat între timp. Uită-te la starea lui înainte să dai banii.' ); }
		$i = mro_retur_iban_bun( (string) ( $x['iban'] ?? '' ) ); if ( is_wp_error( $i ) ) { return $i; } if ( $i ) { $a['iban'] = $i; $a['titular'] = sanitize_text_field( $x['titular'] ?? '' ); }
		$q = mro_retur_pe_bani( $a, $a['pri'] ); $s = mro_retur_socoteala( $o, $q ); $liv = ! empty( $x['livrare'] ); $tot = mro_retur_suma( $s, $liv ); $minus = max( 0, mro_retur_bani( str_replace( ',', '.', (string) ( $x['minus'] ?? '' ) ) ) ); $motiv = trim( sanitize_text_field( $x['motiv_minus'] ?? '' ) ); $parte = mro_retur_card_parte( $o, $q ); $cadou = (int) array_sum( $parte );
		if ( $minus && '' === $motiv ) { return new WP_Error( 'retur', 'Scrie de ce scazi din sumă. Clientul vede motivul în email.' ); }
		$suma = $tot - $minus; if ( $suma < 0 || ( ! $suma && ! $cadou ) ) { return new WP_Error( 'retur', 'Nu ar mai rămâne nimic de dat înapoi. Scade mai puțin sau închide returul fără bani înapoi.' ); }
		$prin = 'card' === ( $x['prin'] ?? '' ) && mro_retur_automat( $o ) ? 'card' : 'mana'; $a['bani'] = 'mana' === $prin && $a['iban'] ? 'cont' : mro_retur_cale( $o ); $a['suma'] = $suma; $a['cadou'] = $cadou; $a['minus'] = $minus; $a['motiv'] = $motiv; mro_retur_acum( $a );
		$intreg = fn( $p, $id ) => $id === $o->get_id() && ! $s['tot'] ? true : $p; add_filter( 'woocommerce_order_is_partially_refunded', $intreg, 10, 2 ); // un retur partial la o comanda platita toata cu un card cadou are suma 0
		$f = wc_create_refund( array( 'order_id' => $o->get_id(), 'amount' => $suma / 100, 'reason' => $minus ? 'Retur, am reținut ' . mro_lei( $minus / 100, $o->get_currency() ) . ": $motiv" : 'Retur', 'line_items' => mro_retur_randuri( $o, $q, $s, $liv, $suma ), 'refund_payment' => 'card' === $prin && $suma > 0, 'restock_items' => false ) );
		remove_filter( 'woocommerce_order_is_partially_refunded', $intreg, 10 ); if ( is_wp_error( $f ) ) { return new WP_Error( 'retur', 'Banii nu au plecat: ' . $f->get_error_message() . ' Returul rămâne deschis.' ); }
		// wc_create_refund a schimbat comanda in alt obiect.
		$o = wc_get_order( $o->get_id() ); if ( $cadou && ! $o->has_status( 'refunded' ) ) { mro_retur_card_pune( $o, $parte ); $o = wc_get_order( $o->get_id() ); }
		$a['pas'] = 'platit'; $a['ramb'] = $f->get_id(); $unde = mro_retur_unde( $o, $a ); $a['iban'] = substr( $a['iban'], -4 );
		mro_retur_salveaza( $o, $a, 'am dat înapoi ' . implode( ' și ', array_filter( array( $suma ? mro_lei( $suma / 100, $o->get_currency() ) . " $unde" . ( 'card' === $prin ? '' : ' (trimiși de tine)' ) : '', $cadou ? mro_lei( $cadou / 100, $o->get_currency() ) . ' pe cardul cadou' : '' ) ) ) . ( $minus ? ', cu ' . mro_lei( $minus / 100, $o->get_currency() ) . " mai puțin: $motiv" : '' ) . '.' );
		return true;
	} finally { mro_retur_acum( null ); mro_retur_lucreaza( false ); mro_descuie( $lacat ); }
}

/** Randurile rambursarii, pentru storno si rapoarte: suma se imparte pe produse, apoi pe net si TVA, la ban. */
function mro_retur_randuri( WC_Order $o, array $q, array $s, bool $cu_livrarea, int $suma ): array {
	$p = $s['produse'] + $s['sgr'] + ( $cu_livrarea ? $s['taxe'] : array() ); $b = array_sum( $p ) ? mro_imparte( $suma, $p ) : array(); $r = array();
	foreach ( $p as $id => $v ) {
		$i = $o->get_item( $id ); $tva = array_map( 'mro_retur_bani', array_filter( $i->get_taxes()['total'] ?? array(), 'is_numeric' ) ); $x = mro_imparte( $b[ $id ] ?? 0, array( 'net' => mro_retur_bani( (float) $i->get_total() + (float) $i->get_total_tax() ) - array_sum( $tva ) ) + $tva );
		$r[ $id ] = array( 'qty' => $q[ $id ] ?? 0, 'refund_total' => ( $x['net'] ?? 0 ) / 100, 'refund_tax' => array_map( fn( $t ) => $t / 100, array_diff_key( $x, array( 'net' => 1 ) ) ) );
	}
	return $r;
}

/** Banii au iesit din butonul WooCommerce. Returul se inchide daca au acoperit produsele lui sau tot ce mai ramasese. */
function mro_retur_dupa_rambursare( int $id, int $rid ): void {
	$o = mro_retur_lucreaza() ? null : wc_get_order( $id ); $r = $o instanceof WC_Order ? mro_retur_deschis( $o ) : null; $f = $r ? wc_get_order( $rid ) : null; if ( ! $f ) { return; }
	$q = 'primit' === $r['pas'] ? mro_retur_pe_bani( $r, $r['pri'] ) : mro_retur_q( $r ); $ram = mro_retur_ramase( $o ); $dat = array(); foreach ( $f->get_items() as $i ) { $dat[ (int) $i->get_meta( '_refunded_item_id' ) ] = abs( $i->get_quantity() ); }
	$bun = (float) $o->get_remaining_refund_amount() <= 0 || ! array_filter( $q, fn( $n, $k ) => ( $dat[ $k ] ?? 0 ) < $n && isset( $ram[ $k ] ), ARRAY_FILTER_USE_BOTH ); if ( ! $bun ) { return; }
	$r['pas'] = 'platit'; $r['pri'] = $r['pri'] ?: $q; $r['bani'] = mro_retur_cale( $o ); $r['suma'] = mro_retur_bani( $f->get_amount() ); $r['ramb'] = $rid; $r['iban'] = substr( $r['iban'], -4 ); mro_retur_salveaza( $o, $r, 'închis odată cu rambursarea de ' . mro_lei( (float) $f->get_amount(), $o->get_currency() ) . ', făcută din butonul „Rambursează”.' );
}

/** Starea comenzii s-a schimbat cu un retur deschis: coletul s-a intors sau comanda s-a anulat. Atunci se intoarce tot, oricat ceruse clientul. */
function mro_retur_dupa_stare( int $id, string $din, string $in, WC_Order $o ): void {
	$r = mro_retur_lucreaza() || ! in_array( $in, array( 'returnata', 'cancelled' ), true ) ? null : mro_retur_deschis( $o ); if ( ! $r || 'primit' === $r['pas'] ) { return; }
	if ( ! empty( $r['schimb'] ) && function_exists( 'mro_schimb_renunta' ) ) { $r = mro_schimb_renunta( $o, $r, 'Coletul vechi s-a întors neridicat sau comanda lui s-a anulat.' ); }
	$r['acc'] = $r['pri'] = $q = mro_retur_ramase( $o ); $ce = 'returnata' === $in ? 'coletul s-a întors.' : 'comanda s-a anulat.'; $da = mro_retur_datorie( $o, $q ); $r['pas'] = $da ? 'primit' : 'inchis';
	$o->delete_meta_data( '_mro_de_rambursat' ); mro_retur_salveaza( $o, $r, $ce . ( $da ? ' Mai rămân banii de dat înapoi.' : ' Nu s-a plătit nimic, deci nu e nimic de dat înapoi.' ) ); if ( $da ) { mro_retur_email( $o, $r, 'returnata' === $in ? 'primit' : 'oprit' ); }
}
