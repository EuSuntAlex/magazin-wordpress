<?php
/**
 * Alegerile clientului din antet si din subsol: limba, moneda. O functie isi pune lista prin filtrul mro_alege: titlu, scurt (ce scrie pe buton), antet (se
 * vede si sus?) si linkuri, fiecare cu text, scurt, url, acum si atribute. In antet, doua linkuri stau direct acolo; mai multe intra intr-o singura lista.
 */
defined( 'ABSPATH' ) || exit;

/** Adresa paginii de acum, fara parametrii care ar face ceva a doua oara: pusul in cos, scosul din cos, alegerea monedei. */
function mro_aici(): string { return '/' . ltrim( remove_query_arg( array( 'add-to-cart', '_wpnonce', 'removed_item', 'undo_item', 'remove_item', 'moneda' ), (string) ( $_SERVER['REQUEST_URI'] ?? '/' ) ), '/' ); } // phpcs:ignore

/** Listele din care clientul chiar are ce alege. */
function mro_alege( bool $antet ): array { return array_filter( apply_filters( 'mro_alege', array() ), fn( $x ) => count( $x['linkuri'] ) > 1 && ( ! $antet || $x['antet'] ) ); }
function mro_alege_linkuri( array $l, bool $scurt = false ): string {
	return implode( '', array_map( fn( $x ) => '<a href="' . esc_url( $x['url'] ) . '"' . ( $x['atribute'] ?? '' ) . ( $x['acum'] ? ' aria-current="true"' : '' ) . ( $scurt ? ' aria-label="' . esc_attr( $x['text'] ) . '" title="' . esc_attr( $x['text'] ) . '"' : '' ) . '>' . esc_html( $scurt ? $x['scurt'] : $x['text'] ) . '</a>', $l ) );
}
// Numele limbilor si ale monedelor sunt deja cum trebuie, deci traducerea paginii sare peste ele.
add_action( 'mro_zona_cont', function () {
	$g = array_values( mro_alege( true ) ); if ( ! $g ) { return; }
	if ( 1 === count( $g ) && 2 === count( $g[0]['linkuri'] ) ) { echo '<nav class="mro-alege mro-alege--antet doua" translate="no" aria-label="' . esc_attr( $g[0]['titlu'] ) . '">' . mro_alege_linkuri( $g[0]['linkuri'], true ) . '</nav>'; return; } // phpcs:ignore
	$e = implode( ', ', array_map( fn( $x ) => $x['titlu'] . ': ' . implode( '', array_map( fn( $y ) => $y['acum'] ? $y['text'] : '', $x['linkuri'] ) ), $g ) ); $h = '';
	foreach ( $g as $x ) { $h .= '<nav aria-label="' . esc_attr( $x['titlu'] ) . '">' . ( count( $g ) > 1 ? '<p aria-hidden="true">' . esc_html( $x['titlu'] ) . '</p>' : '' ) . mro_alege_linkuri( $x['linkuri'] ) . '</nav>'; }
	echo '<details class="mro-alege mro-alege--antet" translate="no"><summary aria-label="' . esc_attr( $e ) . '">' . esc_html( implode( ' ', array_column( $g, 'scurt' ) ) ) . '</summary><div>' . $h . '</div></details>'; // phpcs:ignore
}, 1 );
add_action( 'mro_zona_subsol', function () { foreach ( mro_alege( false ) as $x ) { echo '<nav class="mro-alege mro-alege--subsol" translate="no" aria-label="' . esc_attr( $x['titlu'] ) . '">' . mro_alege_linkuri( $x['linkuri'] ) . '</nav>'; } }, 5 ); // phpcs:ignore
