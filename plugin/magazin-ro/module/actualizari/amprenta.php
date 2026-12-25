<?php
/**
 * Amprenta unui folder (pluginul sau tema) si semnatura listei de versiuni. Nu foloseste nimic din WordPress: acelasi fisier il citesc magazinul, cand se
 * actualizeaza, si unelte/versiuni.php, cand face arhivele.
 */
defined( 'ABSPATH' ) || defined( 'MRO_UNELTE' ) || exit;
// Semnatura se pune pe textul exact al listei, cu un prefix al ei: o semnatura facuta pentru altceva nu e buna aici.
defined( 'MRO_VERSIUNI_SEMN' ) || define( 'MRO_VERSIUNI_SEMN', "magazin-ro-versiuni-v1\n" );
if ( function_exists( 'mro_amprenta' ) ) { return; }

/**
 * Fisierele folderului: cale => sha256. Ce lasa in urma calculatorul sau gazduirea nu conteaza, nici sfarsitul de rand schimbat de un program FTP, nici
 * sursa.json: pe ea o scriu uneltele (adresa si cheia), iar fiecare versiune o aduce pe a ei.
 */
function mro_amprenta( string $dir ): array {
	$r = array(); $dir = rtrim( $dir, '/\\' );
	foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS | FilesystemIterator::FOLLOW_SYMLINKS ) ) as $f ) {
		$c = str_replace( '\\', '/', substr( $f->getPathname(), strlen( $dir ) + 1 ) ); if ( ! $f->isFile() || 'amprenta.json' === $c || preg_match( '#^module/actualizari/sursa\.json$|(^|/)(\.DS_Store|\._[^/]*|\.gitkeep|Thumbs\.db|desktop\.ini|error_log|[^/]+\.log)$#i', $c ) ) { continue; }
		$t = (string) file_get_contents( $f->getPathname() ); $r[ $c ] = hash( 'sha256', preg_match( '/\.(php|js|css|json|html?|svg|txt|md|csv|po|pot|xml)$/i', $c ) ? str_replace( "\r\n", "\n", $t ) : $t );
	}
	ksort( $r, SORT_STRING ); return $r;
}
/** Lista de fisiere cu care a venit versiunea instalata. Null daca lipseste. */
function mro_amprenta_veche( string $dir ): ?array { $j = is_file( "$dir/amprenta.json" ) ? json_decode( (string) file_get_contents( "$dir/amprenta.json" ), true ) : null; return is_array( $j['fisiere'] ?? null ) ? $j : null; }

/**
 * Ce s-a schimbat in folder fata de versiunea cu care a venit: fisiere „schimbate” (sau sterse), fisiere „in_plus” (de exemplu un modul facut pentru clientul asta)
 * si „module” ale caror foldere au fost sterse cu totul, ceea ce are voie oricine. Null daca nu avem cu ce compara.
 */
function mro_amprenta_dif( string $dir ): ?array {
	$v = mro_amprenta_veche( $dir )['fisiere'] ?? null; if ( null === $v ) { return null; } $a = mro_amprenta( $dir ); $lipsa = array_diff_key( $v, $a ); $module = array();
	foreach ( array_keys( $lipsa ) as $c ) { if ( preg_match( '#^module/([^/]+)/#', $c, $m ) && ! preg_grep( '#^module/' . preg_quote( $m[1], '#' ) . '/#', array_keys( $a ) ) ) { $module[ $m[1] ] = 1; unset( $lipsa[ $c ] ); } }
	$alt = array_filter( array_intersect_key( $a, $v ), fn( $h, $c ) => $h !== $v[ $c ], ARRAY_FILTER_USE_BOTH );
	return array( 'schimbate' => array_merge( array_keys( $alt ), array_keys( $lipsa ) ), 'in_plus' => array_keys( array_diff_key( $a, $v ) ), 'module' => array_keys( $module ) );
}

/** Lista de versiuni, doar daca e semnata cu una dintre chei: [lista, ''] sau [null, ce nu e in regula]. */
function mro_versiuni_desface( string $t, array $chei ): array {
	$j = json_decode( $t, true ); $s = is_string( $j['semnatura'] ?? null ) ? base64_decode( $j['semnatura'], true ) : false; if ( ! is_string( $j['date'] ?? null ) || false === $s || SODIUM_CRYPTO_SIGN_BYTES !== strlen( $s ) ) { return array( null, 'La adresa versiunilor nu e lista pe care o așteptam.' ); }
	$bun = array_filter( $chei, function ( $c ) use ( $s, $j ) { $k = is_string( $c ) ? base64_decode( $c, true ) : false; return false !== $k && SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES === strlen( $k ) && sodium_crypto_sign_verify_detached( $s, MRO_VERSIUNI_SEMN . $j['date'], $k ); } );
	if ( ! $bun ) { return array( null, 'Lista de versiuni nu are semnătura pe care o cunoaște magazinul.' ); } $d = json_decode( $j['date'], true );
	foreach ( array( 'plugin', 'tema' ) as $x ) { $v = $d[ $x ] ?? array(); if ( ! preg_match( '/^\d+(\.\d+){1,3}$/', (string) ( $v['versiune'] ?? '' ) ) || ! preg_match( '/^[a-z0-9][a-z0-9.-]*\.zip$/', (string) ( $v['fisier'] ?? '' ) ) || ! preg_match( '/^[0-9a-f]{64}$/', (string) ( $v['sha256'] ?? '' ) ) ) { return array( null, 'Lista de versiuni e incompletă.' ); } }
	return array( $d, '' );
}
