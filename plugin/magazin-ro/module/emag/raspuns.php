<?php
/**
 * Ce faci tu in magazin, spus la eMAG: comanda trimisa cu alt AWB decat al lor, comanda anulata, factura. Fiecare pas citeste intai cum e comanda la ei, deci se
 * poate relua oricand fara sa se faca de doua ori. Tot de aici vine si adresa la care eMAG anunta o comanda noua.
 */
defined( 'ABSPATH' ) || exit;
if ( function_exists( 'mro_emag_comanda' ) ) { return; }

/** Comanda de pe platforma conectata acum, sau null. */
function mro_emag_a_noastra( int $id ): ?WC_Order { $o = wc_get_order( $id ); return $o instanceof WC_Order && mro_e_emag( $o ) && mro_emag_loc() === $o->get_meta( '_mro_emag_loc' ) && is_array( $o->get_meta( '_mro_emag' ) ) ? $o : null; }
function mro_emag_spune( int $id, int $peste = 60 ): void { if ( ! is_int( as_next_scheduled_action( 'mro_emag_comanda', array( $id ), 'magazin-ro' ) ) ) { as_schedule_single_action( time() + $peste, 'mro_emag_comanda', array( $id ), 'magazin-ro' ); } }

/** Trece pe eMAG starea la care ai adus comanda aici: plecata, anulata sau intoarsa. Da ce nu a mers, pentru cine a apasat butonul. */
function mro_emag_comanda( int $id ): string {
	$o = mro_emag_pornit() ? mro_emag_a_noastra( $id ) : null; $vrea = ! $o ? null : ( $o->has_status( array( 'expediata', 'completed' ) ) ? 4 : ( $o->has_status( 'cancelled' ) ? 0 : ( $o->has_status( 'returnata' ) ? 5 : null ) ) ); if ( null === $vrea ) { return ''; } $n = MRO_Emag::nume(); $nr = (int) $o->get_meta( '_mro_emag_id' ); $motiv = (int) $o->get_meta( '_mro_emag_motiv' );
	$spune = function ( string $t ) use ( &$o ): string { mro_emag_semnaleaza( $o, $t ); return $t; };
	try {
		$x = mro_emag_comanda_lor( $nr ); if ( ! $x ) { return $spune( "Comanda $nr nu mai e în contul de pe $n." ); } $s = (int) $x['status']; if ( $s === $vrea || 5 === $s ) { return ''; }
		if ( 5 === $vrea ) { return 0 === $s ? '' : $spune( "Coletul s-a întors, dar pe $n comanda e tot finalizată. Treci-o ca returnată din contul de vânzător, ca și banii și factura să se potrivească." ); }
		if ( 4 === $vrea && 0 === $s ) { return $spune( "Ai trimis comanda, dar pe $n e anulată. Oprește coletul sau reactiveaz-o din contul de vânzător, în cel mult 48 de ore de la anulare." ); }
		if ( 0 === $vrea && ! $motiv ) { return $spune( "Comanda e anulată aici, dar pe $n e încă activă. Alege motivul în caseta $n din comandă și apasă „Anulează comanda”." ); }
		if ( 1 === $s ) { MRO_Emag::confirma( $nr ); $x = mro_emag_comanda_lor( $nr ) ?: $x; } // din „noua” se iese doar prin confirmare
		MRO_Emag::trimite( 'order/save', array( array( 'status' => $vrea ) + ( $vrea ? array() : array( 'reason_cancellation' => $motiv ) ) + $x ) ); // eMAG cere inapoi toate campurile pe care le-a dat
	} catch ( MRO_Curier_Refuz $e ) { return $spune( ( $vrea ? "Comanda nu a putut fi trecută ca trimisă pe $n." : "Comanda nu a putut fi anulată pe $n." ) . " {$e->getMessage()} Rezolv-o din contul de vânzător." ); }
	catch ( MRO_Curier_Eroare $e ) { mro_emag_spune( $id, MRO_Emag::rau( $e, 'raspuns' ) ); return "{$e->getMessage()} Mai încercăm singuri peste câteva minute."; }
	MRO_Emag::bine( 'raspuns' ); $o->update_meta_data( '_mro_emag', array( 'stare' => $vrea ) + $o->get_meta( '_mro_emag' ) ); if ( ! $vrea ) { $o->delete_meta_data( '_mro_emag_problema' ); } $o->save(); $o->add_order_note( $vrea ? "Trecută ca finalizată pe $n." : "Anulată și pe $n: " . ( mro_emag_motive()[ $motiv ] ?? '' ) . '.' ); return '';
}
/** Anularea din caseta comenzii: cu motivul ales, aici si pe eMAG deodata. */
function mro_emag_anuleaza( WC_Order $o, int $motiv ): string {
	if ( ! isset( mro_emag_motive( true )[ $motiv ] ) ) { return 'Alege de ce anulezi comanda: eMAG îi spune motivul și clientului.'; } $o->update_meta_data( '_mro_emag_motiv', $motiv ); $o->save();
	if ( ! $o->has_status( 'cancelled' ) ) { mro_emag_lucreaza( true ); try { $o->update_status( 'cancelled', 'Anulată din caseta ' . MRO_Emag::nume() . '.' ); } finally { mro_emag_lucreaza( false ); } } return mro_emag_comanda( $o->get_id() );
}

/* ---- Factura ---- */

/** Dosarul din care eMAG isi ia facturile. Trebuie sa se poata deschide de la ei, deci numele fisierelor sunt de neghicit si se sterg dupa trei zile. */
function mro_emag_dosar(): array {
	$k = (string) get_option( 'mro_emag_secret' ); if ( '' === $k ) { $k = mro_nou_token(); update_option( 'mro_emag_secret', $k ); } $u = wp_upload_dir( null, false ); $d = "magazin-ro/emag-$k"; if ( ! is_dir( "{$u['basedir']}/$d" ) && wp_mkdir_p( "{$u['basedir']}/$d" ) ) { file_put_contents( "{$u['basedir']}/$d/index.html", '' ); } return array( "{$u['basedir']}/$d", "{$u['baseurl']}/$d" ); // phpcs:ignore
}
function mro_emag_curata_dosarul( int $zile = 3 ): void { foreach ( glob( mro_emag_dosar()[0] . '/*.pdf' ) ?: array() as $f ) { if ( filemtime( $f ) < time() - $zile * DAY_IN_SECONDS ) { wp_delete_file( $f ); } } }
/** Pune factura sau stornoul in comanda de pe eMAG, unde o gaseste clientul. $nr e „serie numar”. */
function mro_emag_factura( int $id, string $nr, int $a_cata = 1 ): void {
	$o = mro_emag_pornit() && mro_set( 'emag', 'factura' ) && function_exists( 'mro_factura_documente' ) && mro_activ( 'facturi' ) ? mro_emag_a_noastra( $id ) : null; if ( ! $o ) { return; } $duse = (array) ( $o->get_meta( '_mro_emag_facturi' ) ?: array() ); $n = MRO_Emag::nume();
	$d = current( array_filter( mro_factura_documente( $o ), fn( $x ) => "{$x['serie']} {$x['numar']}" === $nr ) ); if ( ! $d || in_array( $nr, $duse, true ) ) { return; } $iar = fn( int $peste ) => as_schedule_single_action( time() + $peste, 'mro_emag_factura', array( $id, $nr, $a_cata + 1 ), 'magazin-ro' );
	$p = mro_set( 'facturi', 'serviciu' ) === $d['serviciu'] ? mro_facturi_serviciu( $d['serviciu'] )::pdf( $d ) : ''; if ( ! str_starts_with( $p, '%PDF' ) ) { if ( $a_cata < 5 ) { $iar( 30 * MINUTE_IN_SECONDS * $a_cata ); } else { mro_emag_semnaleaza( $o, "Factura $nr nu a ajuns pe $n: PDF-ul nu se poate lua din programul de facturare. Încarc-o din contul de vânzător." ); } return; }
	list( $c, $u ) = mro_emag_dosar(); $f = mro_nou_token() . '.pdf'; if ( false === file_put_contents( "$c/$f", $p ) ) { mro_emag_semnaleaza( $o, "Factura $nr nu a ajuns pe $n: dosarul de încărcări al site-ului nu se poate scrie." ); return; } // phpcs:ignore
	try { MRO_Emag::trimite( 'order/attachments/save', array( array( 'order_id' => (int) $o->get_meta( '_mro_emag_id' ), 'order_type' => 3, 'name' => mb_substr( ( 'storno' === $d['fel'] ? 'Storno ' : 'Factura ' ) . $nr, 0, 60 ), 'url' => "$u/$f", 'type' => 1 ) ) ); }
	catch ( MRO_Curier_Refuz $e ) { wp_delete_file( "$c/$f" ); mro_emag_semnaleaza( $o, "Factura $nr nu a ajuns pe $n. {$e->getMessage()} Încarc-o din contul de vânzător." ); return; } catch ( MRO_Curier_Eroare $e ) { wp_delete_file( "$c/$f" ); $iar( MRO_Emag::rau( $e, 'raspuns' ) ); return; }
	MRO_Emag::bine( 'raspuns' ); $o->update_meta_data( '_mro_emag_facturi', array_merge( $duse, array( $nr ) ) ); $o->save(); $o->add_order_note( ( 'storno' === $d['fel'] ? 'Stornoul' : 'Factura' ) . " $nr e în comanda de pe $n." );
}

/* ---- Comanda noua, anuntata de ei ---- */

/** Adresa pe care o scrii in contul de vanzator, ca o comanda noua sa intre mai repede decat la 15 minute. */
function mro_emag_semnal_url(): string { mro_emag_dosar(); return home_url( '/wc-api/mro_emag_' . get_option( 'mro_emag_secret' ) . '/' ); }

function mro_emag_porneste_raspunsul(): void {
	add_action( 'woocommerce_order_status_changed', function ( $id, $din, $in, $o ) { if ( ! mro_emag_lucreaza() && in_array( $in, array( 'expediata', 'completed', 'cancelled', 'returnata' ), true ) && mro_e_emag( $o ) && mro_emag_pornit() && mro_emag_a_noastra( (int) $id ) ) { mro_emag_spune( (int) $id ); } }, 30, 4 );
	add_action( 'mro_factura_facuta', function ( $o, $d ) { if ( mro_e_emag( $o ) && mro_set( 'emag', 'factura' ) ) { as_schedule_single_action( time() + 20, 'mro_emag_factura', array( $o->get_id(), "{$d['serie']} {$d['numar']}" ), 'magazin-ro' ); } }, 10, 2 );
	add_action( 'mro_emag_comanda', fn( $id ) => mro_emag_comanda( (int) $id ) ); add_action( 'mro_emag_factura', fn( $id, $nr, $a = 1 ) => mro_emag_factura( (int) $id, (string) $nr, (int) $a ), 10, 3 ); add_action( 'mro_emag_comenzi', fn() => mro_emag_comenzi() );
	$k = (string) get_option( 'mro_emag_secret' ); if ( '' !== $k ) { add_action( "woocommerce_api_mro_emag_$k", function () {
		// Unde serverul poate inchide raspunsul inainte sa termine, comanda intra chiar acum; altfel, la urmatoarea rulare a cronului.
		status_header( 200 ); echo 'ok'; if ( ! mro_emag_pornit() ) { exit; } $inchide = current( array_filter( array( 'fastcgi_finish_request', 'litespeed_finish_request' ), 'function_exists' ) ); if ( $inchide ) { $inchide(); mro_emag_comenzi(); } else { mro_emag_comenzi_iar( 1 ); } exit;
	} ); }
	add_action( 'woocommerce_before_delete_order', function ( $id, $o ) { if ( ! $o instanceof WC_Order || ! mro_e_emag( $o ) || ! is_array( $o->get_meta( '_mro_emag' ) ) ) { return; } mro_emag_nu_mai_aduce( $o->get_meta( '_mro_emag_loc' ) . $o->get_meta( '_mro_emag_id' ) ); }, 10, 2 );
}
