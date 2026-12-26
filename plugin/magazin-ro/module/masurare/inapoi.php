<?php
/**
 * Vanzarile intoarse, trimise la Google Analytics de pe server (Measurement Protocol): bani dati inapoi, comenzi anulate, colete refuzate sau returnate.
 * Cand se intampla asta, clientul nu mai e pe site, deci din browser nu se poate. Se trimit doar pentru comenzile numarate acolo: cele cu acordul clientului
 * pentru statistica. Pe comanda raman _mro_ga, vizitatorul asa cum il stie Google Analytics, si _mro_ga_dus, cat s-a trimis deja: [bani, bucati].
 */
defined( 'ABSPATH' ) || exit;
if ( function_exists( 'mro_ga_cont' ) ) { return; }

/** [codul GA4, cheia lui], asa cum sunt scrise in panou, unde cheia se tine criptata. */
function mro_ga_scris(): array { return array( strtoupper( trim( (string) mro_set( 'masurare', 'ga4' ) ) ), mro_dezvaluie( (string) mro_set( 'masurare', 'secret' ) ) ); }
function mro_ga_cod_bun( string $c ): bool { return (bool) preg_match( '/^G-[A-Z0-9]+$/', $c ); }
/** La fel, dar gol cat timp nu sunt bune amandoua. */
function mro_ga_cont(): array { list( $c, $s ) = mro_ga_scris(); return $s && mro_ga_cod_bun( $c ) ? array( $c, $s ) : array(); }
/** Vizitatorul din cookie-ul _ga: „GA1.1.111222333.1700000000” => „111222333.1700000000”. */
function mro_ga_vizitator(): string { return preg_match( '/^GA\d+\.[\d-]+\.(\d+\.\d+)$/', (string) ( $_COOKIE['_ga'] ?? '' ), $m ) ? $m[1] : ''; } // phpcs:ignore
/** Cat s-a intors pana acum din comanda, in total. Un produs schimbat cu altul ramane vandut, iar comanda noua nu s-a numarat niciodata acolo. */
function mro_ga_intors( WC_Order $o ): array {
	if ( $o->get_meta( '_mro_unita_in' ) ) { return array( 'bani' => 0, 'buc' => array() ); } // produsele ei s-au vandut, in comanda cu care s-a unit
	$tot = $o->has_status( array( 'cancelled', 'refuzata', 'returnata', 'refunded' ) ); $b = $s = array(); foreach ( $o->get_refunds() as $r ) { if ( mro_rambursare_schimb( $r ) ) { foreach ( $r->get_items() as $i ) { $k = (int) $i->get_meta( '_refunded_item_id' ); $s[ $k ] = ( $s[ $k ] ?? 0 ) + abs( (int) $i->get_quantity() ); } } }
	foreach ( $o->get_items() as $k => $i ) { $b[ $k ] = $tot ? (int) $i->get_quantity() : max( 0, abs( (int) $o->get_qty_refunded_for_item( $k ) ) - ( $s[ $k ] ?? 0 ) ); }
	return array( 'bani' => mro_bani( $tot ? $o->get_total() : mro_dat_inapoi( $o ) ), 'buc' => array_filter( $b ) );
}
/** Peste zece minute, ca o stare pusa din greseala si indreptata pe loc sa nu ajunga in rapoarte. */
function mro_ga_programeaza( $id ): void {
	$o = mro_ga_cont() ? wc_get_order( $id ) : null; if ( $o instanceof WC_Order && $o->get_meta( '_mro_ga' ) && ! as_has_scheduled_action( 'mro_ga_inapoi', array( $o->get_id() ), 'magazin-ro' ) ) { as_schedule_single_action( time() + 10 * MINUTE_IN_SECONDS, 'mro_ga_inapoi', array( $o->get_id() ), 'magazin-ro' ); }
}
/** Trimite diferenta dintre cat s-a intors si cat stie deja Google. */
function mro_ga_inapoi( $id, $a_cata = 1 ): void {
	$cont = mro_ga_cont(); $o = wc_get_order( $id ); if ( ! $cont || ! $o instanceof WC_Order || ! $o->get_meta( '_mro_ga' ) ) { return; }
	$dus = (array) ( $o->get_meta( '_mro_ga_dus' ) ?: array() ) + array( 'bani' => 0, 'buc' => array() ); $x = mro_ga_intors( $o ); $bani = $x['bani'] - $dus['bani']; if ( $bani <= 0 ) { return; }
	$buc = array(); foreach ( $x['buc'] as $k => $n ) { $buc[ $k ] = max( 0, $n - ( $dus['buc'][ $k ] ?? 0 ) ); }
	$r = wp_remote_post( 'https://region1.google-analytics.com/mp/collect?' . http_build_query( array( 'measurement_id' => $cont[0], 'api_secret' => $cont[1] ) ), array( 'timeout' => 10, 'headers' => array( 'Content-Type' => 'application/json' ), 'body' => wp_json_encode( array( 'client_id' => $o->get_meta( '_mro_ga' ), 'events' => array( array( 'name' => 'refund', 'params' => array( 'transaction_id' => $o->get_order_number(), 'value' => $bani / 100, 'currency' => $o->get_currency(), 'items' => mro_ga_articole( $o, $buc ) ) ) ) ) ) ) );
	// Google raspunde cu bine si la date gresite, deci aici se vede doar daca a primit cererea.
	if ( is_wp_error( $r ) || (int) wp_remote_retrieve_response_code( $r ) >= 400 ) { if ( $a_cata < 5 ) { as_schedule_single_action( time() + $a_cata * HOUR_IN_SECONDS, 'mro_ga_inapoi', array( (int) $id, $a_cata + 1 ), 'magazin-ro' ); } return; }
	$o->update_meta_data( '_mro_ga_dus', $x ); $o->save();
}
