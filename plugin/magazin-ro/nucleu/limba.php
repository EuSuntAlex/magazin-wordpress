<?php
/**
 * Limba in care se raspunde. Magazinul lucreaza in romana: produsele, comenzile, setarile si panoul raman asa. Traducerea se face la iesire, in pagina sau in
 * email, de modulul „limbi”; fara el, functiile de aici intorc textul neschimbat. De asta un modul nou nu are nimic de facut: scrie in romana, iar textele
 * lui se pun in module/limbi/texte/.
 */
defined( 'ABSPATH' ) || exit;

/** „ro” sau codul altei limbi pornite: „en”. In panou, in sarcinile programate si in WP-CLI e „ro”. */
function mro_limba(): string { return $GLOBALS['mro_limba'] ?? 'ro'; }

/** Ruleaza ceva intr-o limba anume, de exemplu un email catre un client care a comandat in engleza. Linkurile facute inauntru duc tot in limba aceea. */
function mro_in_limba( string $l, callable $f ) {
	$v = mro_limba(); if ( $l === $v || ! function_exists( 'mro_limbi_locale' ) || ! mro_limbi_locale( $l ) ) { return $f(); }
	$schimbat = switch_to_locale( mro_limbi_locale( $l ) ); $GLOBALS['mro_limba'] = $l; // in ordinea asta: dupa ce s-a schimbat limba, WordPress ar crede ca nu mai are ce schimba
	try { return $f(); } finally { $GLOBALS['mro_limba'] = $v; $schimbat && restore_previous_locale(); }
}

/** Limba in care a comandat clientul sau a cerut o alerta de stoc. „ro” si cand limba a fost oprita intre timp. */
function mro_limba_comenzii( $o ): string { $l = $o instanceof WC_Data ? (string) $o->get_meta( '_mro_limba' ) : ''; return $l && function_exists( 'mro_limbi_locale' ) && mro_limbi_locale( $l ) ? $l : 'ro'; }

/** Codurile celorlalte limbi in care se vede magazinul; niciunul cu modulul oprit. */
function mro_limbi_straine(): array { return function_exists( 'mro_limbi_active' ) ? array_keys( mro_limbi_active() ) : array(); }

/** Un text simplu sau o bucata de HTML, in limba paginii sau in cea ceruta. Fara traducere, ramane cum e. */
function mro_tradu( string $t, string $l = '' ): string { $l = $l ?: mro_limba(); return 'ro' !== $l && function_exists( 'mro_limbi_text' ) ? mro_limbi_text( $t, $l ) : $t; }
function mro_tradu_html( string $h, string $l = '' ): string { $l = $l ?: mro_limba(); return 'ro' !== $l && function_exists( 'mro_limbi_html' ) ? mro_limbi_html( $h, $l ) : $h; }
/** Mai multe texte dintr-o data, cu o singura citire din baza de date. */
function mro_tradu_lista( array $t, string $l = '' ): array {
	$l = $l ?: mro_limba(); if ( 'ro' === $l || ! $t || ! function_exists( 'mro_limbi_incarca' ) ) { return $t; }
	mro_limbi_incarca( $l, array_unique( array_merge( ...array_map( fn( $x ) => mro_limbi_candidati( (string) $x ), array_values( $t ) ) ) ) ); return array_map( fn( $x ) => mro_limbi_text( (string) $x, $l ), $t );
}
