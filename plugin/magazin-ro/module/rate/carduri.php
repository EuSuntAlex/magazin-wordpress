<?php
/** Ratele fara dobanda cu cardul. Nu le facem noi: pe pagina de plata, dupa numarul cardului, clientul alege in cate rate. Aici spunem dinainte cat ar fi una. */
defined( 'ABSPATH' ) || exit;
if ( function_exists( 'mro_rate_carduri' ) ) { return; }

/** Cardurile scrise in setari: [ [nume, cate rate, de la cati lei], … ]. Un rand gresit nu se arata; Verificarea spune care e. */
function mro_rate_carduri( ?array &$rele = null ): array {
	$l = array(); $rele = array();
	foreach ( preg_split( '/\R/u', (string) mro_set( 'rate', 'carduri' ) ) as $r ) {
		if ( '' === trim( $r ) ) { continue; } $x = array_map( 'trim', explode( '|', $r ) ); $n = (int) ( $x[1] ?? 0 ); $de = '' === ( $x[2] ?? '' ) ? (float) mro_set( 'rate', 'minim' ) : mro_numar( (string) preg_replace( '/\s*lei$/iu', '', $x[2] ) );
		if ( '' === $x[0] || (string) $n !== ( $x[1] ?? '' ) || $n < 2 || $n > 60 || null === $de || $de < 0 ) { $rele[] = trim( $r ); continue; } $l[] = array( $x[0], $n, $de );
	} return $l;
}
/** Merg ratele chiar acum? Au nevoie de o plata cu cardul pornita, la un procesator care le are. */
function mro_rate_cu_cardul(): bool {
	static $r = null; if ( null === $r || ( defined( 'WP_CLI' ) && WP_CLI ) ) { $p = mro_rate_carduri() ? mro_rate_procesator() : array(); $g = $p ? WC()->payment_gateways()->payment_gateways()[ $p['metoda'] ] ?? null : null; $r = $g && 'yes' === $g->enabled && false !== ( $p['rate'] ?? true ); } return $r;
}
/** Procesatorul ales la „Plata cu cardul” sau gol. Cu functia aceea oprita nu stim cine ia banii, deci nu promitem rate. */
function mro_rate_procesator(): array { return function_exists( 'mro_procesator' ) && mro_activ( 'plata-card' ) ? mro_procesator() : array(); }

/** Ce rate se pot la suma asta: [ cate rate => [nume, nume], … ], cele mai multe intai. Fiecare card apare o data, cu cele mai multe rate ale lui. */
function mro_rate_la( float $lei ): array {
	$c = array(); foreach ( $lei > 0 && mro_rate_cu_cardul() ? mro_rate_carduri() : array() as list( $n, $r, $de ) ) { if ( $lei >= $de ) { $c[ $n ] = max( $c[ $n ] ?? 0, $r ); } }
	$l = array(); foreach ( $c as $n => $r ) { $l[ $r ][] = (string) $n; } krsort( $l ); return $l;
}
/** O rata, rotunjita in sus la ban: nu promitem mai putin decat va fi. */
function mro_rata( float $lei, int $n ): float { return ceil( round( $lei * 100, 4 ) / $n ) / 100; }

/** Totalul cosului, fara taxa de ramburs: cine plateste cu cardul nu o are. */
function mro_rate_cos(): float { $c = WC()->cart; if ( ! $c ) { return 0; } $t = (float) $c->get_total( 'edit' ); foreach ( $c->get_fees() as $f ) { if ( 'Taxă ramburs' === $f->name ) { $t -= (float) $f->total + (float) $f->tax; } } return round( $t, 2 ); }

/** Randurile cu rate la o suma, urmate de ce cere legea. Sumele raman in lei, deci nu apar cand clientul se uita la preturi in alta moneda. */
function mro_rate_html( float $lei ): string {
	$l = mro_valuta() ? array() : mro_rate_la( $lei ); if ( ! $l ) { return ''; } $h = '';
	foreach ( $l as $n => $c ) { $u = array_pop( $c ); $h .= '<p><strong>' . esc_html( mro_cate( $n, 'rată', 'rate' ) ) . ' de ' . wc_price( mro_rata( $lei, $n ) ) . '</strong> <span class="notranslate">' . esc_html( ( $c ? implode( ', ', $c ) . ', ' : '' ) . $u ) . '</span></p>'; }
	return '<div class="mro-rate-l">' . $h . '</div><p>' . esc_html( trim( (string) mro_set( 'rate', 'nota' ) ) ) . ' Plătești în total ' . wc_price( $lei ) . '.</p><p>' . mro_rate_avertisment() . '</p>';
}
/** Avertismentul cerut oricarei reclame la credit, cu formularea din proiectul romanesc de ordonanta (ANPC, 2026). */
function mro_rate_avertisment(): string { return 'Atenție! Banii împrumutați costă bani.'; }

/** Pe pagina produsului: pretul lui sau al celei mai ieftine variante; cand clientul alege una, scriptul pune ratele ei. */
function mro_rate_produs( $p ): void {
	if ( ! $p instanceof WC_Product || ! $p->is_purchasable() || ! $p->is_in_stock() || $p->is_type( array( 'grouped', 'external' ) ) || ! str_contains( $p->get_price_html(), 'amount' ) || ! mro_rate_carduri() ) { return; }
	$c = mro_pret_capete( $p ); $h = $c ? mro_rate_html( (float) $c[0] ) : ''; $v = $p->is_type( 'variable' ); if ( ! $h && ! $v ) { return; }
	echo '<div class="mro-rate" data-mro-rate' . ( $h ? '' : ' hidden' ) . '>' . ( $h && $c[1] > $c[0] ? '<p>Pentru varianta cea mai ieftină:</p>' : '' ) . $h . '</div>'; // phpcs:ignore
}
function mro_rate_porneste(): void {
	add_action( 'mro_zona_produs-pret', 'mro_rate_produs', 7 );
	add_filter( 'woocommerce_available_variation', fn( $d, $p, $v ) => mro_rate_carduri() && $v->is_in_stock() && $v->is_purchasable() ? $d + array( 'mro_rate' => mro_rate_html( (float) $d['display_price'] ) ) : $d, 20, 3 );
	// In cos, totalul de acum. La comanda sta langa plata cu cardul, singura cu care merg ratele.
	add_action( 'woocommerce_proceed_to_checkout', function () { $h = mro_rate_html( mro_rate_cos() ); if ( $h ) { echo '<div class="mro-rate">' . $h . '</div>'; } }, 25 ); // phpcs:ignore
	add_filter( 'woocommerce_gateway_description', function ( $d, $id ) {
		if ( $id !== ( mro_rate_procesator()['metoda'] ?? '' ) || is_admin() && ! wp_doing_ajax() ) { return $d; } global $wp; $o = is_wc_endpoint_url( 'order-pay' ) ? wc_get_order( absint( $wp->query_vars['order-pay'] ?? 0 ) ) : null;
		$h = mro_rate_html( $o instanceof WC_Order ? (float) $o->get_total() : mro_rate_cos() ); return $h ? "$d<div class=\"mro-rate\">$h<p>Numărul de rate îl alegi pe pagina de plată.</p></div>" : $d;
	}, 20, 2 );
	add_filter( 'mro_plati', function ( $l ) { $k = mro_rate_procesator()['metoda'] ?? ''; if ( isset( $l[ $k ] ) && mro_rate_cu_cardul() ) { $l[ $k ] .= ', și în rate'; } return $l; } );
}

/** In termeni: cine da ratele si ce se intampla cu ele la retur. */
function mro_rate_termeni(): string {
	$c = array_values( array_unique( array_column( mro_rate_cu_cardul() ? mro_rate_carduri() : array(), 0 ) ) );
	return ( $c ? '<p>Ratele fără dobândă le dă banca la care ai cardul, după contractul cu ea. Merg cu: <span class="notranslate">' . esc_html( implode( ', ', $c ) ) . '</span>.</p>' : '' ) . ( mro_set( 'rate', 'tbi' ) ? '<p>Dacă plătești în rate prin tbi bank, contractul de credit îl faci cu banca, iar ea hotărăște dacă îl aprobă. Comanda pornește după aprobare. Dacă te retragi din cumpărare, nu mai ești legat nici de credit: anunțăm noi banca.</p>' : '' );
}

function mro_rate_verifica( array $l ): array {
	$c = mro_rate_carduri( $rele ); $p = mro_rate_procesator(); $e = array(); $tbi = (bool) mro_set( 'rate', 'tbi' );
	if ( $rele ) { $e[] = 'Rânduri scrise greșit la carduri, deci ascunse: „' . implode( '”, „', $rele ) . '”. Se scriu așa: CardAvantaj | 12 | 300.'; }
	if ( ! $c && ! $rele && ! $tbi ) { $e[] = 'Funcția e pornită, dar nu ai scris niciun card și nu ai ales tbi bank, deci nu apare nicio rată.'; }
	if ( $c && ! $p ) { $e[] = 'Ratele cu cardul au nevoie de „Plata cu cardul” pornită, cu PayU sau Netopia. Până atunci nu apar.'; } elseif ( $c && false === ( $p['rate'] ?? true ) ) { $e[] = "{$p['nume']} nu are rate cu carduri din România, deci nu le arătăm. Au PayU și Netopia."; } elseif ( $c && ! mro_rate_cu_cardul() ) { $e[] = "Metoda {$p['nume']} e oprită, deci ratele nu apar."; }
	if ( $c && ! str_contains( (string) mro_set( 'rate', 'nota' ), 'DAE' ) ) { $e[] = 'Textul de lângă ratele cu cardul nu mai pomenește DAE, iar legea o cere lângă orice rată.'; }
	$l[] = mro_rand( 'Rate', array_merge( $e, $tbi ? mro_tbi_probleme() : array() ), implode( ' ', array_filter( array( $c ? 'Cu cardul: ' . implode( ', ', array_unique( array_column( $c, 0 ) ) ) . '.' : '', $tbi ? 'Prin tbi bank.' : '' ) ) ), 'lansare', 'admin.php?page=magazin-ro#modul-rate' );
	$t = get_option( 'mro_pagini', array() ); $lipsa = array_filter( array( 'termeni-si-conditii' => array( '/\[rate\]/', 'Termenii', '[rate]' ) ) + ( $tbi ? array( 'confidentialitate' => array( '/\[rate_date\]|tbi/i', 'Politica de confidențialitate', '[rate_date]' ) ) : array() ), fn( $x, $k ) => ( $q = get_post( (int) ( $t[ $k ] ?? 0 ) ) ) && ! preg_match( $x[0], $q->post_content ), ARRAY_FILTER_USE_BOTH );
	if ( $c || $tbi ) { $l[] = mro_rand( 'Ratele, în textele legale', array_map( fn( $x ) => "{$x[1]} nu spune nimic despre rate. Pune acolo codul {$x[2]}: textul se scrie singur, după setări.", array_values( $lipsa ) ), 'Sunt pomenite.', 'lansare', $lipsa ? get_edit_post_link( (int) $t[ array_key_first( $lipsa ) ], 'raw' ) ?? '' : '' ); } return $l;
}
