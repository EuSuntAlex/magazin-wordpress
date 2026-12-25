<?php
/** Furnizorii: ce coloana ce e, care produs e pe rand si ce s-ar schimba la el. Aici nu se scrie nimic in produse. */
defined( 'ABSPATH' ) || exit;
if ( function_exists( 'mro_furnizori' ) ) { return; }

/** id => nume, link, foaie, coloane (rol => numele coloanei si a cata cu numele asta), reguli. */
function mro_furnizori(): array { return array_filter( (array) get_option( 'mro_furnizori', array() ), 'is_array' ); }
function mro_furnizor_scrie( int $id, array $d ): void { $l = mro_furnizori(); $l[ $id ] = $d + ( $l[ $id ] ?? array() ); update_option( 'mro_furnizori', $l, false ); }
/** Ce s-a intamplat ultima data: cand, cate randuri avea fisierul, ce s-a schimbat, ce nu a mers. Separat de reguli, ca noaptea sa nu scrie peste ce salvezi tu. */
function mro_furnizor_stare( int $id, ?array $nou = null ): array { $s = (array) get_option( "mro_furnizor_stare_$id", array() ); if ( null !== $nou ) { $s = $nou + $s; update_option( "mro_furnizor_stare_$id", $s, false ); } return $s; }

function mro_furnizor_roluri(): array {
	return array( 'cod' => 'Cod produs', 'ean' => 'Cod de bare', 'nume' => 'Denumire', 'stoc' => 'Stoc', 'achizitie' => 'Cumpărare, fără TVA', 'achizitie_tva' => 'Cumpărare, cu TVA', 'vanzare_tva' => 'Vânzare, cu TVA', 'vanzare' => 'Vânzare, fără TVA' );
}
function mro_furnizor_rotunjiri(): array { return array( '' => 'La ban (117,98)', '99' => 'La ,99 (117,99)', '90' => 'La ,90 (117,90)', 'leu' => 'La leu (118)' ); }

/** Numele unei coloane, pentru comparat: fara diacritice, semne si data de azi („Stoc la 25.12.2026”). */
function mro_furnizor_curat( $v ): string { return trim( (string) preg_replace( '/[^a-z0-9%€$]+/u', ' ', preg_replace( '/\d{1,4}[.\-\/]\d{1,2}[.\-\/]\d{1,4}/', ' ', mb_strtolower( remove_accents( mro_foaie_text( $v ) ) ) ) ) ); }

/** Ce pare sa fie in fiecare coloana: index => rol. Un „Preț” fara alta lamurire e luat drept pretul de cumparare: gresit invers, ai vinde in pierdere. */
function mro_furnizor_ghiceste( array $antet ): array {
	$ce = array_map( fn( $v ) => mro_foaie_ce( mro_foaie_text( $v ) ), $antet ); $r = array(); $pune = function ( string $rol, array $fel ) use ( $ce, &$r ): bool { foreach ( $fel as $x ) { foreach ( array_keys( $ce, $x, true ) as $i ) { if ( ! isset( $r[ $i ] ) ) { $r[ $i ] = $rol; return true; } } } return false; };
	$pune( 'cod', array( 'cod', 'cod_furnizor' ) ); $pune( 'ean', array( 'ean' ) ); $pune( 'nume', array( 'nume' ) ); $pune( 'stoc', array( 'stoc' ) );
	$pune( 'vanzare_tva', array( 'vanzare_tva', 'vanzare' ) ) || $pune( 'vanzare', array( 'vanzare_fara' ) );
	$pune( 'achizitie', array( 'achizitie_fara', 'achizitie', 'pret_fara' ) ) || $pune( 'achizitie_tva', array( 'achizitie_tva', 'pret_tva' ) ) || $pune( 'achizitie', array( 'pret' ) );
	return $r;
}

/** Unde sunt coloanele in fisierul asta: [randul cu numele lor, rol => index]. Se cauta dupa nume, deci furnizorul le poate muta. */
function mro_furnizor_unde( array $col, array $primele ): array {
	if ( ! $col ) { throw new MRO_Fisier_Gresit( 'Alege întâi ce e în fiecare coloană.' ); }
	if ( isset( current( $col )['i'] ) ) { return array( 0, array_map( fn( $c ) => (int) $c['i'], $col ) ); } $lipsa = $col;
	foreach ( $primele as $nr => $r ) {
		$n = array_map( 'mro_furnizor_curat', $r ); $u = array(); foreach ( $col as $rol => $c ) { $k = array_keys( $n, mro_furnizor_curat( $c['nume'] ), true ); if ( isset( $k[ $c['a_cata'] ] ) ) { $u[ $rol ] = $k[ $c['a_cata'] ]; } }
		if ( count( $u ) === count( $col ) ) { return array( $nr, $u ); } if ( count( $col ) - count( $u ) < count( $lipsa ) ) { $lipsa = array_diff_key( $col, $u ); }
	}
	$l = array_map( fn( $c ) => "„{$c['nume']}”", $lipsa ); throw new MRO_Fisier_Gresit( ( 1 === count( $l ) ? 'În fișier nu mai e coloana ' : 'În fișier nu mai sunt coloanele ' ) . implode( ', ', $l ) . '. Alege din nou ce e în fiecare coloană.' );
}

/** Bucatile din celula: 12, „> 10”, „peste 50”, „12 buc”, „în stoc”, „epuizat”. Null daca nu se intelege; atunci stocul din magazin ramane. */
function mro_furnizor_stoc( $v ): ?int {
	if ( is_int( $v ) || is_float( $v ) ) { return max( 0, (int) floor( $v ) ); } $t = trim( strtolower( remove_accents( (string) $v ) ) ); if ( '' === $t ) { return null; }
	if ( preg_match( '/^(nu|no|false|epuizat|indisponibil|fara|lipsa|stoc epuizat|out ?of ?stock|sold out)\b/', $t ) ) { return 0; }
	if ( preg_match( '/-?\d[\d.,]*/', str_replace( ' ', '', $t ), $m ) ) { return max( 0, (int) floor( (float) mro_numar( $m[0] ) ) ); }
	return preg_match( '/^(da|yes|true|ok|in stoc|disponibil|stoc|in ?stock|available|limitat)\b/', $t ) ? max( 1, (int) mro_set( 'furnizori', 'in_stoc' ) ) : null;
}

/** Cota de TVA a unei clase, in procente. O firma neplatitoare cumpara tot cu TVA, deci foloseste cota din setari. */
function mro_furnizor_cota( string $clasa ): float { return wc_tax_enabled() ? (float) array_sum( array_column( WC_Tax::get_base_tax_rates( $clasa ), 'rate' ) ) : (float) mro_set( 'furnizori', 'tva' ); }
function mro_furnizor_rotunjit( float $x, string $r ): float { $x = round( $x, 2 ); return max( 0.01, match ( $r ) { 'leu' => round( $x ), '99' => ceil( $x ) - 0.01, '90' => ceil( $x ) - 0.1, default => $x } ); }
/** [pretul scris in produs, pretul de achizitie] din preturile unui rand; null unde fisierul nu spune nimic. Cel de achizitie e fara TVA, dar cu TVA la o firma neplatitoare. */
function mro_furnizor_preturi( array $v, array $reg, float $cota ): array {
	$curs = (float) ( $reg['curs'] ?? 0 ) ?: 1.0; $k = 1 + $cota / 100; $n = fn( string $rol ) => ( $v[ $rol ] ?? 0 ) > 0 ? $v[ $rol ] * $curs : null;
	$cost = $n( 'achizitie' ) ?? ( null === $n( 'achizitie_tva' ) ? null : $n( 'achizitie_tva' ) / $k ); $brut = $n( 'vanzare_tva' ) ?? ( null === $n( 'vanzare' ) ? null : $n( 'vanzare' ) * $k );
	if ( null === $brut && null !== $cost && '' !== (string) ( $reg['adaos'] ?? '' ) ) { $brut = mro_furnizor_rotunjit( $cost * ( 1 + (float) $reg['adaos'] / 100 ) * $k, (string) ( $reg['rotunjire'] ?? '' ) ); }
	return array( null === $brut ? null : ( wc_tax_enabled() && ! wc_prices_include_tax() ? round( $brut / $k, 4 ) : round( $brut, 2 ) ), null === $cost ? null : round( wc_tax_enabled() ? $cost : $cost * $k, 4 ) );
}

/** Produsele si variantele, cu ce trebuie la potrivire. Citite din baza pe bucati, fara obiecte WooCommerce: zece mii incap usor in memorie. */
function mro_furnizor_produse(): array {
	global $wpdb; $l = array(); $u = 0; $ch = array( '_sku' => 'sku', '_global_unique_id' => 'ean', '_regular_price' => 'pret', '_stock' => 'stoc', '_manage_stock' => 'tine', '_stock_status' => 'stare', '_cogs_total_value' => 'cost', '_tax_class' => 'taxa', '_mro_furnizor' => 'furnizor', '_mro_cod_furnizor' => 'cod' ); $in = "'" . implode( "','", array_keys( $ch ) ) . "'";
	do {
		$r = $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_parent, post_type, post_title FROM {$wpdb->posts} WHERE ID>%d AND post_type IN ('product','product_variation') AND post_status IN ('publish','draft','private','pending','future') ORDER BY ID LIMIT 1000", $u ) );
		foreach ( $r as $x ) { $u = (int) $x->ID; $l[ $u ] = array( 'nume' => html_entity_decode( $x->post_title, ENT_QUOTES, 'UTF-8' ), 'parinte' => 'product_variation' === $x->post_type ? (int) $x->post_parent : 0 ); }
		if ( $r ) { foreach ( $wpdb->get_results( "SELECT post_id, meta_key, meta_value FROM {$wpdb->postmeta} WHERE meta_key IN ($in) AND post_id IN (" . implode( ',', array_map( fn( $x ) => (int) $x->ID, $r ) ) . ')' ) as $m ) { $l[ (int) $m->post_id ][ $ch[ $m->meta_key ] ] = $m->meta_value; } } // phpcs:ignore
	} while ( 1000 === count( $r ) );
	return array_filter( $l, fn( $x ) => ! $x['parinte'] || isset( $l[ $x['parinte'] ] ) ); // o varianta cu produsul in cos nu se atinge
}

/** Randurile cu produse din fisier: rol => valoare, cu preturile deja numere. */
function mro_furnizor_randuri( array $f, string $cale ): array {
	$foaie = (string) ( $f['foaie'] ?? '' ); list( $cap, $c ) = mro_furnizor_unde( (array) ( $f['coloane'] ?? array() ), mro_foaie_inceput( $cale, $foaie ) ); $pret = array_intersect( array_keys( $c ), array( 'achizitie', 'achizitie_tva', 'vanzare', 'vanzare_tva' ) ); $texte = array_fill_keys( $pret, array() ); $l = array();
	foreach ( mro_foaie_randuri( $cale, $foaie ) as $nr => $r ) {
		if ( $nr <= $cap ) { continue; } $v = array_map( fn( $i ) => $r[ $i ] ?? '', $c ); foreach ( array( 'cod', 'ean', 'nume' ) as $k ) { $v[ $k ] = trim( mro_foaie_text( $v[ $k ] ?? '' ) ); }
		if ( ( '' === $v['cod'] && '' === $v['ean'] ) || 1 === count( array_filter( $v, fn( $x ) => '' !== $x ) ) ) { continue; } // un titlu de sectiune, nu un produs
		foreach ( $pret as $k ) { if ( is_string( $v[ $k ] ) && count( $texte[ $k ] ) < 3000 ) { $texte[ $k ][] = $v[ $k ]; } } $l[] = $v;
	}
	$zec = array_map( 'mro_numar_zecimala', $texte ); foreach ( $l as &$v ) { foreach ( $pret as $k ) { $v[ $k ] = mro_numar( $v[ $k ], $zec[ $k ] ); } } return $l;
}

/**
 * Ce s-ar schimba in magazin daca aplici fisierul de acum. Se potriveste, pe rand, dupa codul de la furnizor scris in produs, codul produsului, codul de bare si
 * codul fara zerourile de la inceput, pe care Excel le pierde. Un produs tine de furnizorul care l-a actualizat primul; fisierele celorlalti nu il ating.
 */
function mro_furnizor_plan( int $id ): array {
	$f = mro_furnizori()[ $id ] ?? null; $cale = mro_furnizor_cale( $id ); if ( ! $f || ! is_file( $cale ) ) { throw new MRO_Fisier_Gresit( 'Încă nu ai adus niciun fișier.' ); }
	$r = mro_furnizor_randuri( $f, $cale ); if ( ! $r ) { throw new MRO_Fisier_Gresit( 'Fișierul nu are niciun rând cu un cod de produs.' ); }
	$reg = (array) ( $f['reguli'] ?? array() ); $p = mro_furnizor_produse(); $al = function ( int $i ) use ( &$p ) { $x = (int) ( $p[ $i ]['furnizor'] ?? 0 ) ?: (int) ( $p[ $p[ $i ]['parinte'] ]['furnizor'] ?? 0 ); return isset( mro_furnizori()[ $x ] ) ? $x : 0; };
	$norm = fn( $t ) => mb_strtoupper( (string) preg_replace( '/\s+/u', '', (string) $t ) ); $cifre = fn( $t ) => ltrim( (string) preg_replace( '/\D+/', '', (string) $t ), '0' ); $copii = array(); $idx = array( 'cod' => array(), 'sku' => array(), 'ean' => array(), 'zero' => array() );
	foreach ( $p as $i => $x ) {
		if ( $x['parinte'] ) { $copii[ $x['parinte'] ][] = $i; } if ( ! empty( $x['cod'] ) && in_array( $al( $i ), array( 0, $id ), true ) ) { $idx['cod'][ $norm( $x['cod'] ) ] = $i; }
		if ( ! empty( $x['sku'] ) ) { $s = $norm( $x['sku'] ); $idx['sku'][ $s ] = $i; $z = ltrim( $s, '0' ); if ( $z !== $s || ctype_digit( $s ) ) { $idx['zero'][ $z ] = isset( $idx['zero'][ $z ] ) ? 0 : $i; } } // 0: doua coduri se deosebesc doar prin zerouri
		if ( ! empty( $x['ean'] ) && strlen( $cifre( $x['ean'] ) ) > 6 ) { $idx['ean'][ $cifre( $x['ean'] ) ] = $i; }
	}
	$plan = array( 'rulare' => strtolower( wp_generate_password( 12, false ) ), 'cand' => time(), 'randuri' => count( $r ), 'gasite' => 0, 'cu_pret' => 0, 'cu_stoc' => 0, 'schimbari' => array(), 'noi' => array(), 'altul' => 0, 'duble' => array(), 'neintelese' => array(), 'pe_variante' => array(), 'poz' => 0 ); $ales = array();
	foreach ( $r as $v ) {
		$c = $norm( $v['cod'] ); $e = $cifre( $v['ean'] ); $i = ( '' !== $c ? $idx['cod'][ $c ] ?? $idx['sku'][ $c ] ?? null : null ) ?? ( strlen( $e ) > 6 ? $idx['ean'][ $e ] ?? null : null ) ?? ( ctype_digit( $c ) && strlen( $c ) > 7 ? $idx['ean'][ ltrim( $c, '0' ) ] ?? null : null ) ?? ( '' !== $c ? $idx['zero'][ ltrim( $c, '0' ) ] ?? null : null );
		if ( ! $i ) { if ( ! isset( $plan['noi'][ "c$c|$e" ] ) ) { $plan['noi'][ "c$c|$e" ] = $v; } continue; } if ( ! in_array( $al( $i ), array( 0, $id ), true ) ) { ++$plan['altul']; continue; } if ( isset( $ales[ $i ] ) ) { $plan['duble'][] = $v['cod'] ?: $v['ean']; continue; }
		$ales[ $i ] = $v; ++$plan['gasite'];
	}
	// Randul unui produs cu variante da pretul variantelor care nu au rand propriu.
	foreach ( $ales as $i => $v ) { foreach ( $copii[ $i ] ?? array() as $k ) { if ( ! isset( $ales[ $k ] ) && in_array( $al( $k ), array( 0, $id ), true ) ) { $ales[ $k ] = array( 'doar_pret' => 1, 'cod' => $v['cod'] ) + array_diff_key( $v, array( 'stoc' => 1 ) ); } } }
	$lim = (float) mro_set( 'furnizori', 'salt' ); $cota = array();
	foreach ( $ales as $i => $v ) {
		$x = $p[ $i ]; $tx = (string) ( $x['taxa'] ?? '' ); if ( 'parent' === $tx ) { $tx = (string) ( $p[ $x['parinte'] ]['taxa'] ?? '' ); } $cota[ $tx ] ??= mro_furnizor_cota( $tx ); list( $pret, $cost ) = mro_furnizor_preturi( $v, $reg, $cota[ $tx ] ); $s = array(); $are = (float) ( $x['pret'] ?? 0 );
		if ( null !== $pret && empty( $copii[ $i ] ) ) { ++$plan['cu_pret']; if ( abs( $are - $pret ) >= 0.005 ) { $s['pret'] = array( $are, $pret ); $d = $are > 0 ? round( ( $pret / $are - 1 ) * 100 ) : 0; if ( abs( $d ) > $lim ) { $s['mare'] = (int) $d; } } }
		if ( null !== $cost && empty( $v['doar_pret'] ) && abs( (float) ( $x['cost'] ?? 0 ) - $cost ) >= 0.0001 ) { $s['cost'] = array( (float) ( $x['cost'] ?? 0 ), $cost ); }
		$tine = 'yes' === ( $x['tine'] ?? '' ); $q = '' === ( $v['stoc'] ?? '' ) ? null : mro_furnizor_stoc( $v['stoc'] ); if ( null === $q && '' !== (string) ( $v['stoc'] ?? '' ) ) { $plan['neintelese'][] = (string) $v['stoc']; } $plan['cu_stoc'] += $tine && (int) ( $x['stoc'] ?? 0 ) > 0 ? 1 : 0;
		if ( null !== $q && ( $tine || empty( $copii[ $i ] ) ) && ( ! $tine || (int) ( $x['stoc'] ?? 0 ) !== $q ) ) { $s['stoc'] = array( $tine ? (int) ( $x['stoc'] ?? 0 ) : null, $q ); } if ( null !== $q && ! $tine && ! empty( $copii[ $i ] ) ) { $plan['pe_variante'][] = $x['nume']; } if ( ! $al( $i ) && empty( $v['doar_pret'] ) ) { $s['leaga'] = 1; }
		if ( $s ) { $plan['schimbari'][] = $s + array( 'id' => $i, 'nume' => $x['nume'], 'cod' => (string) $v['cod'] ); }
	}
	// Produsele furnizorului care nu mai sunt in fisier.
	if ( 'stoc0' === ( $reg['lipsa'] ?? '' ) && ( isset( $f['coloane']['stoc'] ) ) ) {
		foreach ( $p as $i => $x ) { if ( isset( $ales[ $i ] ) || $id !== $al( $i ) || ! empty( $copii[ $i ] ) || ( $x['parinte'] && isset( $ales[ $x['parinte'] ] ) ) ) { continue; } $tine = 'yes' === ( $x['tine'] ?? '' ); $q = (int) ( $x['stoc'] ?? 0 ); $plan['cu_stoc'] += $tine && $q > 0 ? 1 : 0; if ( $tine ? $q > 0 : 'outofstock' !== ( $x['stare'] ?? '' ) ) { $plan['schimbari'][] = array( 'stoc' => array( $tine ? $q : null, 0 ), 'lipsa' => 1, 'id' => $i, 'nume' => $x['nume'], 'cod' => (string) ( $x['sku'] ?? '' ) ); } }
	}
	usort( $plan['schimbari'], fn( $a, $b ) => abs( $b['mare'] ?? 0 ) <=> abs( $a['mare'] ?? 0 ) ); $plan['noi'] = array_values( $plan['noi'] ); $plan['neintelese'] = array_count_values( $plan['neintelese'] ); mro_furnizor_plan_scrie( $id, $plan ); return $plan;
}
function mro_furnizor_plan_scrie( int $id, array $plan ): void { file_put_contents( mro_furnizor_cale( $id, 'json' ), wp_json_encode( $plan, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE ) ); } // phpcs:ignore
function mro_furnizor_plan_citit( int $id ): array { $c = mro_furnizor_cale( $id, 'json' ); return is_file( $c ) ? (array) json_decode( (string) file_get_contents( $c ), true ) : array(); } // phpcs:ignore

/** De ce fisierul nu se aplica singur, noaptea. Gol cand arata ca de obicei. */
function mro_furnizor_oprire( array $plan, array $stare ): string {
	$bun = (int) ( $stare['randuri'] ?? 0 ); if ( $bun >= 8 && $plan['randuri'] < $bun / 2 ) { return 'Fișierul are doar ' . mro_cate( $plan['randuri'], 'rând', 'rânduri' ) . ", iar data trecută avea $bun."; }
	$n = count( array_filter( $plan['schimbari'], fn( $x ) => isset( $x['mare'] ) ) ); if ( $n >= 5 && $n > $plan['cu_pret'] / 4 ) { return mro_cate( $n, 'preț', 'prețuri' ) . ' din ' . $plan['cu_pret'] . ' s-ar schimba cu peste ' . (float) mro_set( 'furnizori', 'salt' ) . '%. Poate fișierul e în altă monedă.'; }
	$n = count( array_filter( $plan['schimbari'], fn( $x ) => isset( $x['stoc'] ) && $x['stoc'][0] > 0 && 0 === $x['stoc'][1] ) ); return $n >= 5 && $n > $plan['cu_stoc'] / 2 ? "Peste jumătate din produse ar rămâne fără stoc: $n din {$plan['cu_stoc']}." : '';
}
