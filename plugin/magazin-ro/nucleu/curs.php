<?php
/**
 * Cursul BNR si moneda in care vede clientul preturile. Magazinul lucreaza in lei: preturile, cosul, comanda, factura si rapoartele. Modulul „monede” schimba
 * doar ce se vede in pagina; fara el, mro_valuta() e mereu goala si toate sumele apar in lei.
 */
defined( 'ABSPATH' ) || exit;

/** Cursurile tinute minte: [ziua lor, [codul monedei => lei pentru o unitate]]. */
function mro_cursuri(): array { $c = get_option( 'mro_curs' ); return is_array( $c ) && is_array( $c['lei'] ?? null ) ? array( (string) $c['zi'], $c['lei'] ) : array( '', array() ); }
/** Cati lei costa o unitate, la BNR. 0 cand nu se stie. */
function mro_curs( string $cod ): float { return 'RON' === $cod ? 1.0 : (float) ( mro_cursuri()[1][ $cod ] ?? 0 ); }
/** „24 dec. 2026” */
function mro_curs_zi(): string { $z = mro_cursuri()[0]; return $z ? wp_date( 'j M Y', strtotime( "$z 12:00" ) ) : ''; }
/** Cere cursul de la BNR. Un raspuns gresit nu il strica pe cel de ieri. */
function mro_curs_ia(): bool {
	$r = wp_remote_get( 'https://www.bnr.ro/nbrfxrates.xml', array( 'timeout' => 8 ) ); $x = is_wp_error( $r ) || 200 !== wp_remote_retrieve_response_code( $r ) ? '' : wp_remote_retrieve_body( $r );
	if ( ! preg_match( '/<Cube date="(\d{4}-\d\d-\d\d)"/', $x, $zi ) || ! preg_match_all( '/<Rate currency="([A-Z]{3})"(?: multiplier="(\d+)")?>\s*([\d.]+)\s*</', $x, $m, PREG_SET_ORDER ) ) { return false; } // forintul e dat pentru 100
	$l = array(); foreach ( $m as $y ) { if ( (float) $y[3] > 0 ) { $l[ $y[1] ] = (float) $y[3] / max( 1, (int) $y[2] ); } } if ( ( $l['EUR'] ?? 0 ) < 1 ) { return false; } update_option( 'mro_curs', array( 'zi' => $zi[1], 'lei' => $l ) ); return true;
}
/** Il cheama functiile care au nevoie de curs. */
function mro_curs_porneste(): void {
	static $da = false; if ( $da ) { return; } $da = true; mro_cron( 'mro_bnr', 'twicedaily' ); add_action( 'mro_bnr', 'mro_curs_ia' );
	add_filter( 'mro_verificare', function ( $r ) { list( $zi, $l ) = mro_cursuri(); $v = $zi ? (int) ( ( time() - strtotime( $zi ) ) / DAY_IN_SECONDS ) : 0; $r[] = mro_rand( 'Cursul BNR', array( ! $l ? 'Nu a venit încă. Se cere singur de două ori pe zi; până atunci prețurile apar doar în lei.' : ( $v > 7 ? 'Ultimul e din ' . mro_curs_zi() . '. Găzduirea nu ajunge la bnr.ro sau sarcinile programate nu merg.' : '' ) ), 'E din ' . mro_curs_zi() . '.', 'lansare' ); return $r; } );
}
/** La pornirea functiei, daca nu e niciun curs, se cere peste cateva secunde. */
function mro_curs_la_nevoie(): void { delete_option( 'mro_bnr' ); if ( ! mro_cursuri()[1] ) { wp_schedule_single_event( time() + 5, 'mro_bnr' ); } } // mro_bnr: cursul tinut de versiunile vechi

/** Codul monedei in care vede clientul preturile; gol inseamna lei. In panou, in sarcinile programate si cat se scrie comanda e mereu gol. */
function mro_valuta(): string { return empty( $GLOBALS['mro_in_lei'] ) && function_exists( 'mro_monede_aleasa' ) ? mro_monede_aleasa() : ''; }
/** Ce ii trebuie scriptului (M.bani) ca sa scrie o suma in moneda aleasa. */
function mro_valuta_atribute(): string { $v = mro_valuta(); return 'data-moneda="' . esc_attr( html_entity_decode( get_woocommerce_currency_symbol( $v ) ) ) . '" data-curs="' . esc_attr( $v ? mro_curs( $v ) : 1 ) . '" data-zecimale="' . ( 'HUF' === $v ? 0 : 2 ) . '"'; }
/** Ruleaza ceva cu sumele in lei, orice moneda ar fi ales clientul. */
function mro_in_lei( callable $f ) { $v = $GLOBALS['mro_in_lei'] ?? false; $GLOBALS['mro_in_lei'] = true; try { return $f(); } finally { $GLOBALS['mro_in_lei'] = $v; } }
