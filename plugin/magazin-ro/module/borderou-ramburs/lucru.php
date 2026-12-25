<?php
/** Banii de la curier: scrierea in comenzi, lista celor fara bani, istoricul borderourilor. */
defined( 'ABSPATH' ) || exit;
if ( function_exists( 'mro_borderouri' ) ) { return; }

/** Borderourile incarcate, cele noi intai: [id, nume (gol: scrise de mana), cand, cine, comenzi, suma, de, pana, necunoscute => [awb => bani]]. */
function mro_borderouri(): array { return array_values( array_filter( (array) get_option( 'mro_borderouri', array() ), 'is_array' ) ); }
/** Fisierul incarcat asteapta confirmarea: are numele si adresele clientilor, deci sta intr-un dosar cu nume de neghicit si se sterge dupa aceea. */
function mro_borderou_cale(): string { return mro_dosar( 'borderou' ) . '/' . get_current_user_id() . '.dat'; }
function mro_borderou_sterge_fisierul(): void { wp_delete_file( mro_borderou_cale() ); delete_transient( 'mro_borderou_' . get_current_user_id() ); }
/** Fisierele uitate dintr-o zi in alta. */
function mro_borderou_curat(): void { foreach ( glob( mro_dosar( 'borderou' ) . '/*.dat' ) ?: array() as $f ) { if ( filemtime( $f ) < time() - 20 * HOUR_IN_SECONDS ) { wp_delete_file( $f ); } } }

/** Banii unei comenzi, veniti. $dif: de ce trebuie lamurita, sau gol. */
function mro_borderou_pune( WC_Order $o, int $suma, string $zi, string $id, string $awb, string $dif, string $nota ): void {
	foreach ( array( '_mro_ramburs_primit' => $suma, '_mro_ramburs_data' => $zi, '_mro_ramburs_borderou' => $id, '_mro_ramburs_awb' => $awb, '_mro_ramburs_dif' => $dif ) as $k => $v ) { if ( '' === $v ) { $o->delete_meta_data( $k ); } else { $o->update_meta_data( $k, $v ); } } $o->save(); $o->add_order_note( $nota );
}
/** Trece in istoric ce s-a scris. Fara nume de fisier: scrise de mana. */
function mro_borderou_noteaza( string $id, string $nume, array $scrise, array $necunoscute = array() ): void {
	$zile = array_column( $scrise, 0 ); $l = mro_borderouri(); array_unshift( $l, array( 'id' => $id, 'nume' => $nume, 'cand' => time(), 'cine' => wp_get_current_user()->display_name, 'comenzi' => count( $scrise ), 'suma' => array_sum( array_column( $scrise, 1 ) ), 'de' => $zile ? min( $zile ) : '', 'pana' => $zile ? max( $zile ) : '', 'necunoscute' => array_slice( $necunoscute, 0, 100, true ) ) );
	update_option( 'mro_borderouri', array_slice( $l, 0, 100 ), false ); if ( function_exists( 'mro_jurnal' ) ) { mro_jurnal( 'comanda', 0, 'Banii de la curier, ' . ( $nume ?: 'scriși de mână' ) . ': ' . mro_cate( count( $scrise ), 'comandă', 'comenzi' ) . ', ' . mro_borderou_lei( (int) array_sum( array_column( $scrise, 1 ) ) ) ); }
}

/** Scrie borderoul in comenzi. $ziua e pentru randurile fara data. Intoarce ce s-a intamplat, pentru om. */
function mro_borderou_scrie( array $l, string $nume, string $ziua, bool $finalizeaza ): string {
	wc_set_time_limit( 300 ); $id = wp_generate_password( 10, false ); $scrise = $nu = array(); $dif = 0; $gata = $finalizeaza ? mro_borderou_nefinalizate( $l ) : array(); add_filter( 'mro_jurnal_tacut', '__return_true' );
	foreach ( $l as $x ) {
		if ( 'necunoscut' === $x['fel'] ) { $nu[ $x['awb'] ] = $x['suma']; } if ( ! mro_borderou_se_scrie( $x ) ) { continue; } $zi = $x['zi'] ?: $ziua; $d = 'bun' === $x['fel'] ? '' : $x['fel']; $dif += $d ? count( $x['parti'] ) : 0;
		foreach ( $x['parti'] as $c => $s ) { $o = wc_get_order( $c ); if ( ! $o ) { continue; } mro_borderou_pune( $o, $s, $zi, $id, $x['awb'], $d, 'Curierul a virat ' . mro_borderou_lei( $s ) . ' pe ' . wp_date( 'j F Y', strtotime( "$zi 12:00" ) ) . " (borderoul $nume, AWB {$x['awb']})." . ( 'alta' === $d ? ' Așteptam ' . mro_borderou_lei( mro_borderou_sume( $o )[0] ) . '.' : '' ) ); $scrise[ $c ] = array( $zi, $s - ( 1 === count( $x['parti'] ) ? $x['era'] : 0 ) ); }
	}
	foreach ( $gata as $c ) { $o = wc_get_order( $c ); if ( $o ) { if ( ! $o->get_date_paid() && $o->get_meta( '_mro_ramburs_data' ) ) { $o->set_date_paid( ( new DateTimeImmutable( $o->get_meta( '_mro_ramburs_data' ) . ' 12:00', wp_timezone() ) )->getTimestamp() ); } $o->update_status( 'completed', 'Curierul a virat banii, deci coletul a ajuns.' ); } }
	remove_filter( 'mro_jurnal_tacut', '__return_true' ); mro_borderou_noteaza( $id, $nume, $scrise, $nu ); $n = count( $scrise );
	return ( 1 === $n ? 'O comandă are' : mro_cate( $n, '', 'comenzi' ) . ' au' ) . ' banii veniți: ' . mro_borderou_lei( (int) array_sum( array_column( $scrise, 1 ) ) ) . '.' . ( $dif ? ' ' . ( 1 === $dif ? 'Una e' : "$dif sunt" ) . ' de lămurit, mai jos.' : '' ) . ( $nu ? ' ' . ( 1 === count( $nu ) ? 'Un AWB nu e în nicio comandă.' : mro_cate( count( $nu ), '', 'AWB-uri' ) . ' nu sunt în nicio comandă.' ) : '' ) . ( $gata ? ' ' . ( 1 === count( $gata ) ? 'O comandă a trecut' : mro_cate( count( $gata ), '', 'comenzi' ) . ' au trecut' ) . ' în Finalizată.' : '' );
}
/** „Au venit banii”, bifat de om, pentru comenzile din lista. */
function mro_borderou_mana( array $ids, string $zi ): int {
	$id = wp_generate_password( 10, false ); $scrise = array(); add_filter( 'mro_jurnal_tacut', '__return_true' );
	foreach ( $ids as $c ) { $o = wc_get_order( $c ); if ( ! $o instanceof WC_Order || 'cod' !== $o->get_payment_method() || $o->get_meta( '_mro_ramburs_data' ) ) { continue; } $s = mro_borderou_sume( $o )[0]; mro_borderou_pune( $o, $s, $zi, $id, '', '', 'Banii de la livrare au venit pe ' . wp_date( 'j F Y', strtotime( "$zi 12:00" ) ) . ': ' . mro_borderou_lei( $s ) . '. Scris de mână.' ); $scrise[ $c ] = array( $zi, $s ); }
	remove_filter( 'mro_jurnal_tacut', '__return_true' ); if ( $scrise ) { mro_borderou_noteaza( $id, '', $scrise ); } return count( $scrise );
}
/** Scoate din evidenta un borderou incarcat gresit: comenzile lui asteapta din nou banii. */
function mro_borderou_anuleaza( string $id ): int {
	$n = 0; add_filter( 'mro_jurnal_tacut', '__return_true' ); foreach ( $id ? wc_get_orders( array( 'type' => 'shop_order', 'limit' => -1, 'meta_query' => array( array( 'key' => '_mro_ramburs_borderou', 'value' => $id ) ) ) ) : array() as $o ) { ++$n; foreach ( array( 'primit', 'data', 'borderou', 'awb', 'dif' ) as $k ) { $o->delete_meta_data( "_mro_ramburs_$k" ); } $o->save(); $o->add_order_note( 'Suma de la curier a fost scoasă din evidență. Comanda așteaptă din nou banii.' ); } // phpcs:ignore
	remove_filter( 'mro_jurnal_tacut', '__return_true' ); update_option( 'mro_borderouri', array_values( array_filter( mro_borderouri(), fn( $b ) => $b['id'] !== $id ) ), false ); return $n;
}

/** Din ce zi se urmaresc comenzile: cea din setari sau cu 30 de zile inainte sa fie pornita functia. */
function mro_borderou_de_la(): string { return (string) mro_set( 'borderou-ramburs', 'de_la' ) ?: (string) get_option( 'mro_borderou_de_la' ) ?: wp_date( 'Y-m-d', time() - 30 * DAY_IN_SECONDS ); }
/**
 * Comenzile cu plata la livrare pentru care trebuiau sa vina banii: livrate de peste atatea zile sau plecate de si mai mult, dar nefinalizate. Cele ridicate din magazin
 * s-au platit acolo. Cel mult 500, cele vechi intai.
 */
function mro_borderou_lipsa(): array {
	$z = max( 0, (int) mro_set( 'borderou-ramburs', 'zile' ) ); $de = ( new DateTimeImmutable( mro_borderou_de_la(), wp_timezone() ) )->getTimestamp(); $pana = time() - $z * DAY_IN_SECONDS; if ( $de > $pana ) { return array(); }
	$q = array( 'type' => 'shop_order', 'limit' => 500, 'payment_method' => 'cod', 'orderby' => 'ID', 'order' => 'ASC' ); $fara = array( 'key' => '_mro_ramburs_data', 'compare' => 'NOT EXISTS' );
	$l = array_merge( wc_get_orders( $q + array( 'status' => array( 'completed', 'refunded' ), 'date_completed' => "$de...$pana", 'meta_query' => array( $fara ) ) ), wc_get_orders( $q + array( 'status' => array( 'expediata' ), 'meta_query' => array( $fara, array( 'key' => '_mro_plecata', 'value' => array( $de, $pana - 7 * DAY_IN_SECONDS ), 'compare' => 'BETWEEN', 'type' => 'NUMERIC' ) ) ) ) ); // phpcs:ignore
	return array_slice( array_values( array_filter( $l, fn( $o ) => mro_borderou_sume( $o )[0] > 0 && ! mro_e_ridicare( $o ) ) ), 0, 500 );
}
/** Comenzile la care a venit altceva decat trebuia. */
function mro_borderou_dif(): array { return wc_get_orders( array( 'type' => 'shop_order', 'limit' => 200, 'meta_query' => array( array( 'key' => '_mro_ramburs_dif', 'compare' => 'EXISTS' ) ) ) ); } // phpcs:ignore
