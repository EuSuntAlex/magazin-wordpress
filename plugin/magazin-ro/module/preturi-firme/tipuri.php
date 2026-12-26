<?php
/**
 * Tipurile de client si pretul fiecaruia. Regulile sunt cele scrise in setari, una pe rand; pretul special al unui produs sta pe produs. Clientul plateste mereu
 * cel mai mic pret: al lui sau cel din magazin, cand e o promotie mai buna. Reducerile nu se aduna.
 */
defined( 'ABSPATH' ) || exit;
if ( function_exists( 'mro_tipuri' ) ) { return; }

/** Tipurile din setari: slug => [nume, reguli => [[categoriile, gol = tot magazinul], procentul], gresite => randurile neintelese]. */
function mro_tipuri(): array {
	static $tinute = array(); $text = (string) mro_set( 'preturi-firme', 'reguli' ); $k = md5( $text ); if ( isset( $tinute[ $k ] ) ) { return $tinute[ $k ]; } $r = array();
	foreach ( preg_split( '/\R/u', $text ) as $l ) {
		$c = array_map( 'trim', explode( '|', $l ) ); $s = sanitize_title( $c[0] ); if ( '' === $s ) { continue; } $r[ $s ] ??= array( 'nume' => $c[0], 'reguli' => array(), 'gresite' => array() );
		if ( count( $c ) < 2 ) { continue; } // doar numele: un tip care are numai preturile speciale de pe produse
		$p = mro_numar( str_replace( '%', '', $c[2] ?? '' ) ); $t = 'toate' === mb_strtolower( $c[1] ) ? 0 : ( get_term_by( 'slug', sanitize_title( $c[1] ), 'product_cat' ) ?: get_term_by( 'name', $c[1], 'product_cat' ) );
		if ( false === $t || null === $p || $p < 0 || $p > 95 ) { $r[ $s ]['gresite'][] = $l; continue; }
		$r[ $s ]['reguli'][] = array( $t ? array_merge( array( $t->term_id ), get_term_children( $t->term_id, 'product_cat' ) ) : array(), $p );
	}
	return $tinute[ $k ] = $r;
}
function mro_tip_nume( string $s ): string { return mro_tipuri()[ $s ]['nume'] ?? ''; }

/** Tipul scris in contul clientului; gol daca nu are sau daca tipul nu mai e in reguli. */
function mro_tip_client( int $u ): string { $s = $u ? (string) get_user_meta( $u, '_mro_tip_client', true ) : ''; return isset( mro_tipuri()[ $s ] ) ? $s : ''; }
/** Tipul celui care se uita acum. Istoricul preturilor si feedul (mro_ca_vitrina) vad mereu pretul tuturor; o comanda scrisa din panou, pe al clientului ei. */
function mro_tip_acum(): string {
	if ( ! mro_activ( 'preturi-firme' ) || ! empty( $GLOBALS['mro_fara_tip'] ) || ! empty( $GLOBALS['mro_ca_vitrina'] ) ) { return ''; }
	return mro_tip_client( (int) ( $GLOBALS['mro_tip_pentru'] ?? ( mro_vitrina() ? get_current_user_id() : 0 ) ) );
}
/** Ruleaza ceva cu preturile din magazin, ale tuturor. */
function mro_fara_tip( callable $f ) { $v = $GLOBALS['mro_fara_tip'] ?? false; $GLOBALS['mro_fara_tip'] = true; try { return $f(); } finally { $GLOBALS['mro_fara_tip'] = $v; } }
/** Ruleaza ceva cu preturile unui client anume, oriunde am fi. */
function mro_cu_tipul( int $client, callable $f ) { $v = $GLOBALS['mro_tip_pentru'] ?? null; $GLOBALS['mro_tip_pentru'] = $client; try { return $f(); } finally { $GLOBALS['mro_tip_pentru'] = $v; } }

function mro_tip_meta( string $tip ): string { return "_mro_pret_tip_$tip"; }
/**
 * Pretul unui tip, dupa reguli, in lei cu TVA; null cand nu are altul decat cel din magazin. Intai pretul scris pe produs, apoi regula pe categoria lui (cea mai
 * buna, daca sunt mai multe), apoi regula pentru tot magazinul. „0” la o categorie inseamna ca acolo tipul nu are reducere.
 */
function mro_pret_tip( WC_Product $p, string $tip ): ?float {
	if ( $p->is_type( array( 'variable', 'grouped' ) ) || ! isset( mro_tipuri()[ $tip ] ) ) { return null; } $id = $p->is_type( 'variation' ) ? $p->get_parent_id() : $p->get_id(); $m = mro_tip_meta( $tip );
	$x = mro_numar( (string) $p->get_meta( $m ) ) ?? ( $id !== $p->get_id() ? mro_numar( (string) get_post_meta( $id, $m, true ) ) : null ); if ( $x > 0 ) { return round( $x, wc_get_price_decimals() ); }
	$n = (float) $p->get_regular_price( 'edit' ); if ( $n <= 0 ) { return null; } $t = wc_get_product_term_ids( $id, 'product_cat' ); $cat = $tot = null;
	foreach ( mro_tipuri()[ $tip ]['reguli'] as list( $c, $proc ) ) { if ( ! $c ) { $tot = max( (float) $tot, $proc ); } elseif ( array_intersect( $c, $t ) ) { $cat = max( (float) $cat, $proc ); } }
	$proc = $cat ?? $tot; return $proc > 0 ? round( $n * ( 1 - $proc / 100 ), wc_get_price_decimals() ) : null;
}
/** Pretul tipului de acum, daca e sub cel din magazin; altfel null. */
function mro_tip_se_aplica( WC_Product $p ): ?float {
	$t = mro_tip_acum(); $x = $t ? mro_pret_tip( $p, $t ) : null; if ( null === $x ) { return null; } $v = (string) mro_fara_tip( fn() => $p->get_price() ); return '' === $v || $x < (float) $v - 0.004 ? $x : null;
}

/** „104,67 lei fără TVA”, dupa pretul din lista si de pe pagina produsului. */
function mro_tip_fara_tva( WC_Product $p ): string {
	if ( $p->is_type( 'grouped' ) || ! wc_tax_enabled() ) { return ''; } $net = fn( $x ) => (float) wc_get_price_excluding_tax( $p, array( 'price' => $x ) );
	$x = $p->is_type( 'variable' ) ? array( $net( $p->get_variation_price( 'min' ) ), $net( $p->get_variation_price( 'max' ) ) ) : ( '' === $p->get_price() ? array( 0, 0 ) : array_fill( 0, 2, $net( $p->get_price() ) ) );
	return $x[1] > 0 ? '<small class="mro-fara-tva">' . wc_price( $x[0] ) . ( $x[1] - $x[0] > 0.004 ? ' – ' . wc_price( $x[1] ) : '' ) . ' fără TVA</small>' : '';
}
/** De unde vine pretul: „Preț pentru Revânzători. În magazin: 149 lei.” La un produs cu variante, preturile din magazin sunt ale tuturor variantelor. */
function mro_tip_nota( WC_Product $p ): string {
	$t = mro_tip_acum(); if ( ! $t ) { return ''; } $l = $p->is_type( 'variable' ) ? array_filter( array_map( 'wc_get_product', $p->get_visible_children() ) ) : array( $p );
	if ( ! array_filter( $l, fn( $v ) => null !== mro_tip_se_aplica( $v ) ) ) { return ''; } $x = mro_fara_tip( fn() => mro_pret_capete( $p ) );
	return '<p class="mro-pret-tip">Preț pentru ' . esc_html( mro_tip_nume( $t ) ) . '.' . ( $x ? ' În magazin: ' . wc_price( $x[0] ) . ( $x[1] - $x[0] > 0.004 ? ' – ' . wc_price( $x[1] ) : '' ) . '.' : '' ) . '</p>';
}

/** Pune in comanda preturile clientului ei: la produsele adaugate acum sau, din „Acțiuni comandă”, la toate. Randurile cu pretul lor (set, personalizare, oferta) raman. */
function mro_tip_in_comanda( WC_Order $o ): int {
	$c = $o->get_customer_id(); if ( ! mro_tip_client( $c ) ) { return 0; } $n = 0;
	foreach ( $o->get_items() as $i ) {
		$p = $i->get_product(); if ( ! $p || $i->get_meta( '_mro_pers' ) || $i->get_meta( '_mro_oferta' ) ) { continue; } $q = (float) $i->get_quantity(); $x = (float) mro_cu_tipul( $c, fn() => wc_get_price_excluding_tax( $p, array( 'qty' => $q, 'order' => $o ) ) );
		if ( $x > 0 && $x < (float) $i->get_total() - 0.004 ) { $i->set_subtotal( $x ); $i->set_total( $x ); $i->save(); $n++; }
	}
	if ( $n ) { $o->calculate_totals(); } return $n;
}
