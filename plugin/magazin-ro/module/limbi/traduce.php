<?php
/**
 * Traducerea la iesire. Un text se cauta dupa el insusi, nu dupa locul in care sta: „Adaugă în coș” se traduce o data, oriunde apare. Cand originalul se
 * schimba, traducerea veche nu i se mai potriveste, deci clientul vede textul nou, in romana, nu unul gresit in limba lui.
 *
 * Intai se cauta in traducerile magazinului (tabelul mro_traduceri), apoi in cele venite cu sablonul (texte/<limba>.php). In ele, {1} tine locul unui text care
 * se schimba, {n1} al unui numar, {n1} lei al unui pret, in orice moneda ar fi afisat, {c1} al unui cod (numarul comenzii, al facturii), iar <1>…</1> al unei
 * etichete din mijlocul frazei, ca <a> sau <strong>; <1/> e un pret, o poza sau un rand nou. O traducere e text simplu: nu poate aduce HTML in pagina.
 */
defined( 'ABSPATH' ) || exit;

/** Limbile care se pot porni: codul => [numele ei, numele in romana, codul WordPress]. */
function mro_limbi_toate(): array {
	return array(
		'en' => array( 'English', 'Engleză', 'en_US' ), 'hu' => array( 'Magyar', 'Maghiară', 'hu_HU' ), 'de' => array( 'Deutsch', 'Germană', 'de_DE' ), 'fr' => array( 'Français', 'Franceză', 'fr_FR' ), 'it' => array( 'Italiano', 'Italiană', 'it_IT' ),
		'es' => array( 'Español', 'Spaniolă', 'es_ES' ), 'bg' => array( 'Български', 'Bulgară', 'bg_BG' ), 'pl' => array( 'Polski', 'Poloneză', 'pl_PL' ), 'uk' => array( 'Українська', 'Ucraineană', 'uk' ), 'ru' => array( 'Русский', 'Rusă', 'ru_RU' ),
	);
}
/** Cele pornite de magazin; niciuna cu functia oprita, ca si comenzile vechi in engleza sa isi primeasca emailurile in romana, ca inainte. */
function mro_limbi_active(): array { return mro_activ( 'limbi' ) ? array_filter( mro_limbi_toate(), fn( $k ) => (bool) (int) mro_set( 'limbi', $k ), ARRAY_FILTER_USE_KEY ) : array(); }
/** Codul WordPress al unei limbi pornite; gol daca nu e pornita. Pentru romana, limba site-ului, citita inainte sa o schimbam noi (optiunea WPLANG lipseste cand WordPress a fost descarcat direct in romana). */
function mro_limbi_locale( string $l ): string { return 'ro' === $l ? ( $GLOBALS['mro_limbi_baza'] ?? get_locale() ) : ( mro_limbi_active()[ $l ][2] ?? '' ); }

/**
 * Linkul catre aceeasi pagina in limba $l: /produs/vaza/ devine /en/produs/vaza/. Alte site-uri, panoul si fisierele raman cum sunt.
 */
function mro_limbi_adresa( string $u, string $l ): string {
	static $x = null; $x ??= '~^((?:https?:)?//' . preg_quote( (string) preg_replace( '~^https?://([^/]+).*$~i', '$1', get_option( 'home' ) ), '~' ) . ')?(' . preg_quote( rtrim( (string) wp_parse_url( get_option( 'home' ), PHP_URL_PATH ), '/' ), '~' ) . ')(/[^?#]*|(?=[?#])|$)(.*)$~is';
	if ( '' === $u || in_array( $u[0], array( '#', '?' ), true ) || ! preg_match( $x, $u, $m ) ) { return $u; }
	$c = (string) preg_replace( '~^/(?:' . implode( '|', array_keys( mro_limbi_active() ) ?: array( '-' ) ) . ')(?=/|$)~', '', $m[3] );
	return preg_match( '~^/(?:wp-(?:admin|content|includes|login|cron)|xmlrpc\.php)|\.(?!xml$|html?$)[a-z0-9]{2,5}$~i', $c ) ? $u : $m[1] . $m[2] . ( 'ro' === $l ? '' : "/$l" ) . ( '' === $c ? '/' : $c ) . $m[4];
}

function mro_limbi_curat( string $t ): string { return trim( (string) preg_replace( '/\s+/u', ' ', html_entity_decode( $t, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) ); }
/** Cheia unui text: ca el, dar fara diferentele care nu se vad (spatii, ghilimele, liniute, ş in loc de ș). */
function mro_limbi_cheie( string $t ): string {
	static $la = array( 'ş' => 'ș', 'ţ' => 'ț', 'Ş' => 'Ș', 'Ţ' => 'Ț', '„' => '"', '”' => '"', '“' => '"', '″' => '"', '’' => "'", '‘' => "'", '′' => "'", '…' => '...', '–' => '-', '—' => '-', '−' => '-', "\u{ad}" => '' );
	return strtr( mro_limbi_curat( $t ), $la );
}
/** Nu are ce sa se traduca in el: preturi, coduri, adrese de email, linkuri. */
function mro_limbi_neutru( string $k ): bool { return ! preg_match( '/\p{L}{2}/u', $k ) || preg_match( '~^(?:\S+@\S+\.\S+|(?:https?://|www\.)\S+|[A-Z0-9][A-Z0-9 ./_-]*\d[A-Z0-9 ./_-]*|#[0-9a-f]{3,8}|\[[^\]]+\]|(?:\{\w+\}\s*)+|[\d\s.,-]+(?:lei|ml|cl|l|cm|mm|m|kg|g|w|kw|v)\.?)$~u', $k ); }

/** Un text cu locuri libere, ca expresie de cautare: [expresia, numele locurilor, traducerea]. Se potriveste si pe textul cu ghilimele si liniute adevarate, ca ele sa ramana in traducere. */
function mro_limbi_tipar( string $k, string $t ): array {
	static $la = array( '"' => '["„”“″]', "'" => "['’‘′]", '\-' => '[-–—−]', '\.\.\.' => '(?:\.\.\.|…)', 'ș' => '[șş]', 'ț' => '[țţ]', 'Ș' => '[ȘŞ]', 'Ț' => '[ȚŢ]' );
	static $pret = '(\d[\d.,]*\s?(?:lei|\p{Sc}|Ft|zł|Kč|CHF|RSD|MDL|RON|EUR)|\p{Sc}\s?\d[\d.,]*)'; list( $k, $t ) = preg_replace( '/\{n(\d)\} lei\b/', '{p$1}', array( $k, $t ) );
	$n = array(); $r = preg_replace_callback( '/\\\\\{([ncp]?\d)\\\\\}/', function ( $m ) use ( &$n, $pret ) { $i = array_search( $m[1], $n, true ); if ( false !== $i ) { return '\\' . ( $i + 1 ); } $n[] = $m[1]; return array( 'n' => '(\d[\d.,: ]*)', 'c' => '([^\s<>]*\d[^\s<>]*)', 'p' => $pret )[ $m[1][0] ] ?? '([^·]+?)'; }, strtr( preg_quote( $k, '~' ), $la ) );
	return array( "~^$r$~us", $n, $t );
}
/** Tiparele, dupa primul lor cuvant, cu cel mai lung text fix intai: „Comanda {1} a plecat” inaintea lui „Comanda {1}”. */
function mro_limbi_tipare( array $l ): array {
	$lung = fn( $k ) => strlen( (string) preg_replace( '/\{[nc]?\d\}/', '', $k ) ); uksort( $l, fn( $a, $b ) => $lung( $b ) <=> $lung( $a ) ); $r = array();
	foreach ( $l as $k => $t ) { $w = (string) strtok( $k, ' ' ); $r[ strpbrk( $w, '{<' ) ? '*' : $w ][] = mro_limbi_tipar( $k, $t ); } return $r;
}
/** Textele venite cu sablonul pentru o limba: cele intregi, tiparele si toate cheile lor. */
function mro_limbi_sablon( string $l ): array {
	static $g = array(); if ( isset( $g[ $l ] ) ) { return $g[ $l ]; }
	$f = __DIR__ . "/texte/$l.php"; $x = is_file( $f ) ? (array) include $f : array(); $t = $tip = array();
	foreach ( $x as $k => $v ) { $k = mro_limbi_cheie( (string) $k ); if ( str_contains( $k, '{' ) ) { $tip[ $k ] = $v; } else { $t[ $k ] = $v; } }
	return $g[ $l ] = array( 'texte' => $t, 'tipare' => mro_limbi_tipare( $tip ), 'chei' => $t + $tip, 'iesite' => array_fill_keys( array_map( 'mro_limbi_cheie', $x ), 1 ) );
}

/** Citeste dintr-o data traducerile magazinului pentru cheile date. Ce s-a cautat o data nu se mai cauta in aceeasi cerere. */
function mro_limbi_incarca( string $l, array $chei ): void {
	if ( ! empty( $GLOBALS['mro_limbi_strict'] ) ) { return; } global $wpdb; $st = &$GLOBALS['mro_limbi_stiute'][ $l ]; $st = $st ?? array(); $cer = array();
	foreach ( $chei as $k ) { $a = md5( $k ); if ( ! array_key_exists( $a, $st ) ) { $st[ $a ] = null; $cer[] = $a; } }
	$tacut = $wpdb->suppress_errors(); // la prima pornire, alte functii pot intreba inainte sa existe tabelul
	foreach ( array_chunk( $cer, 500 ) as $x ) { foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT amprenta, tradus FROM {$wpdb->prefix}mro_traduceri WHERE limba = %s AND amprenta IN ('" . implode( "','", $x ) . "')", $l ), ARRAY_N ) ?: array() as $r ) { $st[ $r[0] ] = $r[1]; } } $wpdb->suppress_errors( $tacut ); // phpcs:ignore
}
/** Tiparele scrise de magazin. */
function mro_limbi_tipare_magazin( string $l ): array {
	if ( ! empty( $GLOBALS['mro_limbi_strict'] ) ) { return array(); } global $wpdb; $g = &$GLOBALS['mro_limbi_tipare'][ $l ]; if ( null !== $g ) { return $g; } $tacut = $wpdb->suppress_errors();
	$g = mro_limbi_tipare( array_column( $wpdb->get_results( $wpdb->prepare( "SELECT sursa, tradus FROM {$wpdb->prefix}mro_traduceri WHERE limba = %s AND tipar = 1", $l ), ARRAY_N ) ?: array(), 1, 0 ) ); $wpdb->suppress_errors( $tacut ); return $g; // phpcs:ignore
}
/** Dupa o traducere noua: se citeste totul din nou. */
function mro_limbi_uita(): void { unset( $GLOBALS['mro_limbi_stiute'], $GLOBALS['mro_limbi_tipare'], $GLOBALS['mro_limbi_gasite'] ); }

/** Textul dintre semnele si cifrele de la capete: „Cantitate:” si „12 recenzii” se cauta fara ele. */
function mro_limbi_miez( string $t ): ?array {
	if ( ! preg_match( '/^([^\p{L}<{\[]*)(\p{L}.*?)([^\p{L}>}\]]*)$/us', $t, $m ) || preg_match( '/\d\s?\p{Sc}/u', $m[3] ) ) { return null; } // „gratuit de la 60 €” se cauta intreg, ca „gratuit de la 300 lei”
	if ( str_starts_with( $m[3], ')' ) && substr_count( $m[2], '(' ) > substr_count( $m[2], ')' ) ) { $m[2] .= ')'; $m[3] = substr( $m[3], 1 ); } return '' !== $m[1] . $m[3] ? array_slice( $m, 1 ) : null;
}
/** Un text din mai multe bucati: „Vază Sferă - Alb, Mare”, „Culoare: Alb”. Bucatile si despartitorii, pe rand. */
function mro_limbi_bucati_text( string $t ): array {
	if ( strlen( $t ) < 200 ) { foreach ( array( '-' => '~(\s+[|–—\-»›·•×]\s+)~u', ':' => '~(:\s+)~u', ',' => '~(,\s+)~u' ) as $s => $x ) { $p = preg_split( $x, $t, -1, PREG_SPLIT_DELIM_CAPTURE ); if ( count( $p ) > 2 ) { return array( $s, $p ); } } } return array( '', array() );
}
/** Propozitiile unui text care are intre 2 si 12, ca sa se poata cauta si pe rand. Una cu o eticheta deschisa tine pana se inchide. */
function mro_limbi_propozitii( string $t ): array {
	if ( ! preg_match( '/[.!?]\s/', $t ) ) { return array(); } $r = array(); $x = '';
	foreach ( preg_split( '~(?<=[.!?])\s+(?=[\p{Lu}<„"{])~u', $t ) as $y ) { $x = '' === $x ? $y : "$x $y"; if ( preg_match_all( '~<\d+>~', $x ) === preg_match_all( '~</\d+>~', $x ) ) { $r[] = $x; $x = ''; } } if ( '' !== $x ) { $r[] = $x; } return count( $r ) > 1 && count( $r ) < 13 ? $r : array();
}
/** Etichetele unei parti dintr-o fraza, numerotate din nou de la 1, ca in dictionar: [textul, [numarul nou => cel vechi]]. */
function mro_limbi_numara( string $t ): array {
	$n = array(); $t = (string) preg_replace_callback( '~<(/?)(\d+)(/?)>~', function ( $m ) use ( &$n ) { $i = array_search( $m[2], $n, true ); if ( false === $i ) { $i = count( $n ) + 1; $n[ $i ] = $m[2]; } return "<$m[1]$i$m[3]>"; }, $t ); return array( $t, $n );
}
/** Toate cheile sub care s-ar putea gasi un text, ca sa fie citite dintr-o data. */
function mro_limbi_candidati( string $t ): array {
	$t = mro_limbi_curat( $t ); $r = array( mro_limbi_cheie( $t ) ); $m = mro_limbi_miez( $t ); if ( $m ) { $r[] = mro_limbi_cheie( $m[1] ); }
	foreach ( mro_limbi_bucati_text( $t )[1] as $i => $x ) { if ( 0 === $i % 2 ) { $r = array_merge( $r, mro_limbi_candidati( $x ) ); } }
	$p = mro_limbi_propozitii( $t ); foreach ( array_keys( $p ) as $i ) { for ( $j = count( $p ); $j > $i; $j-- ) { $r[] = mro_limbi_cheie( mro_limbi_numara( implode( ' ', array_slice( $p, $i, $j - $i ) ) )[0] ); } } return $r;
}

/**
 * O data scrisa in romana si tinuta minte asa (pe comanda, in program): „luni, 28 decembrie”, „24 dec. 2026, 19:20”, „Luni – vineri, 9:00 – 17:00”.
 * Numele vin din limba de acum a WordPress-ului. „mai” sau „vin” singure nu sunt date.
 */
function mro_limbi_data( string $t ): ?string {
	static $ro = null; global $wp_locale;
	if ( null === $ro ) { foreach ( array( 'F' => 'ianuarie februarie martie aprilie mai iunie iulie august septembrie octombrie noiembrie decembrie', 'M' => 'ian. feb. mart. apr. mai iun. iul. aug. sept. oct. nov. dec.', 'l' => 'duminică luni marți miercuri joi vineri sâmbătă', 'D' => 'dum lun mar mie joi vin sâm' ) as $f => $x ) { foreach ( explode( ' ', $x ) as $i => $n ) { $ro[ $n ] ??= array( $f, $i ); } } }
	if ( strlen( $t ) > 120 || ! $wp_locale ) { return null; } $p = preg_split( '/(\p{L}+)/u', strtr( $t, array( 'ţ' => 'ț', 'ş' => 'ș' ) ), -1, PREG_SPLIT_DELIM_CAPTURE ); $are = array();
	for ( $i = 1, $n = count( $p ); $i < $n; $i += 2 ) {
		$c = mb_strtolower( $p[ $i ] ); $x = $ro[ "$c." ] ?? null; $punct = $x && str_starts_with( $p[ $i + 1 ], '.' ); $x = $punct ? $x : ( $ro[ $c ] ?? $x ); if ( ! $x ) { return null; } $are[ $x[0] ] = 1;
		$nou = in_array( $x[0], array( 'F', 'M' ), true ) ? $wp_locale->get_month( $x[1] + 1 ) : $wp_locale->get_weekday( $x[1] ); $nou = 'M' === $x[0] ? $wp_locale->get_month_abbrev( $nou ) : ( 'D' === $x[0] ? $wp_locale->get_weekday_abbrev( $nou ) : $nou );
		if ( $punct && 'mai' !== $c ) { $p[ $i + 1 ] = substr( $p[ $i + 1 ], 1 ); } $p[ $i ] = $c === $p[ $i ] ? $nou : mb_strtoupper( mb_substr( $nou, 0, 1 ) ) . mb_substr( $nou, 1 );
	}
	$luna = isset( $are['F'] ) || isset( $are['M'] ); if ( ! $are || ( $luna && ! preg_match( '/\d/', $t ) ) || ( isset( $are['D'] ) && ! $luna && ! isset( $are['l'] ) ) ) { return null; } $r = wp_maybe_decline_date( implode( '', $p ) ); return $r === $t && empty( $GLOBALS['mro_limbi_strict'] ) ? null : $r;
}

/** Traducerea dupa un tipar. Una care iese la fel ca originalul nu e o traducere: „{1} {n1} lei”, cu un judet in fata. */
function mro_limbi_din_tipare( string $t, string $l, array $tip ): ?string {
	foreach ( array_merge( $tip[ (string) strtok( mro_limbi_cheie( $t ), ' ' ) ] ?? array(), $tip['*'] ?? array() ) as list( $x, $n, $v ) ) {
		if ( ! preg_match( $x, $t, $m ) ) { continue; } $la = array(); foreach ( $n as $i => $c ) { $la[ '{' . $c . '}' ] = isset( $c[1] ) ? $m[ $i + 1 ] : ( mro_limbi_gaseste( $m[ $i + 1 ], $l ) ?? $m[ $i + 1 ] ); }
		$r = strtr( $v, $la ); if ( $r !== $t ) { return $r; }
	} return null;
}

/** Traducerea unui text, fara spatiile de la capete. Null cand nu se stie. */
function mro_limbi_gaseste( string $t, string $l, bool $fraza = false ): ?string {
	$t = mro_limbi_curat( $t ); $k = mro_limbi_cheie( $t ); if ( '' === $k || ! preg_match( '/\p{L}/u', $k ) ) { return null; } $g = &$GLOBALS['mro_limbi_gasite'][ $l . ( $fraza ? '+' : '' ) ]; if ( $g && array_key_exists( $k, $g ) ) { return $g[ $k ]; } // ca parte dintr-o fraza se cauta mai strict, deci raspunsul se tine minte separat
	mro_limbi_incarca( $l, array( $k ) ); $s = mro_limbi_sablon( $l ); $g[ $k ] = null; $r = $GLOBALS['mro_limbi_stiute'][ $l ][ md5( $k ) ] ?? $s['texte'][ $k ] ?? mro_limbi_din_tipare( $t, $l, mro_limbi_tipare_magazin( $l ) ); if ( null !== $r ) { return $g[ $k ] = $r; }
	// Mai multe propozitii puse cap la cap de un modul: se iau cele mai lungi siruri cunoscute, iar daca dupa ele nu se potriveste restul, altele mai scurte („Str.” dintr-o adresa nu
	// incheie propozitia). Daca una lipseste, se incearca textul intreg, ca el sa nu iasa pe jumatate tradus.
	$p = mro_limbi_propozitii( $t ); $n = count( $p ); $de_la = array( $n => array() );
	$bucata = function ( int $i, int $j ) use ( $p, $l, $s ): ?string { list( $x, $nr ) = mro_limbi_numara( implode( ' ', array_slice( $p, $i, $j - $i ) ) ); $y = mro_limbi_gaseste( $x, $l, true ) ?? ( mro_limbi_neutru( $z = trim( (string) preg_replace( '~</?\d+/?>~', '', $x ) ) ) || isset( $s['iesite'][ mro_limbi_cheie( $z ) ] ) ? $x : null ); return null === $y ? null : (string) preg_replace_callback( '~<(/?)(\d+)(/?)>~', fn( $m ) => "<$m[1]" . ( $nr[ (int) $m[2] ] ?? 0 ) . "$m[3]>", $y ); };
	$sir = function ( int $i ) use ( &$sir, &$de_la, $n, $bucata ): ?array {
		if ( array_key_exists( $i, $de_la ) ) { return $de_la[ $i ]; } $de_la[ $i ] = null;
		for ( $j = $i ? $n : $n - 1; $j > $i; $j-- ) { $y = $bucata( $i, $j ); $x = null === $y ? null : $sir( $j ); if ( null !== $x ) { return $de_la[ $i ] = array_merge( array( $y ), $x ); } } return null;
	};
	$r = $n ? $sir( 0 ) : null; $r = $r ? implode( ' ', $r ) : null; $r = $r === $t ? null : $r; $r ??= mro_limbi_din_tipare( $t, $l, $s['tipare'] ) ?? mro_limbi_data( $t ); if ( null !== $r ) { return $g[ $k ] = $r; }
	$m = mro_limbi_miez( $t ); if ( $m && null !== ( $x = mro_limbi_gaseste( $m[1], $l, $fraza ) ) ) { return $g[ $k ] = $m[0] . $x . $m[2]; }
	if ( $fraza ) { return preg_match( '~^<(\d+)>([^<]+)</\1>$~', $t, $m ) && null !== ( $x = mro_limbi_gaseste( $m[2], $l ) ) ? $g[ $k ] = "<$m[1]>$x</$m[1]>" : null; } // o propozitie care e toata un link
	// „Vază Sferă - Alb”: ajunge sa se stie o bucata. „Culoare: Alb”: macar eticheta. La virgula, toate, ca o fraza sa nu iasa pe jumatate tradusa.
	list( $s, $p ) = mro_limbi_bucati_text( $t ); $bun = $lipsa = 0;
	foreach ( $p as $i => $x ) { if ( $i % 2 || mro_limbi_neutru( mro_limbi_cheie( $x ) ) ) { continue; } $y = mro_limbi_gaseste( $x, $l ); if ( null === $y ) { ++$lipsa; if ( ':' === $s && 0 === $i ) { $bun = 0; break; } } else { ++$bun; $p[ $i ] = $y; } }
	return $g[ $k ] = $bun && ! $lipsa ? implode( '', $p ) : ( mro_limbi_cu_nume( $t, $k, $l ) ?? ( $bun && ',' !== $s && empty( $GLOBALS['mro_limbi_strict'] ) ? implode( '', $p ) : null ) );
}
/**
 * WooCommerce pune numele produsului in frazele lui: „Remove Vază Sferă from cart”. Fraza e deja in limba clientului, deci se schimba doar numele aflate in cererea
 * asta (mro_limbi_leaga). Un text al magazinului, netradus inca, ramane intreg in romana.
 */
function mro_limbi_cu_nume( string $t, string $k, string $l ): ?string {
	global $wpdb; if ( ! empty( $GLOBALS['mro_limbi_strict'] ) ) { return null; } $la = array();
	foreach ( array_keys( $GLOBALS['mro_limbi_nume'] ?? array() ) as $x ) { $x = mro_limbi_curat( (string) $x ); foreach ( array_unique( array( $x, str_replace( ' - ', ' – ', $x ) ) ) as $x ) { if ( mb_strlen( $x ) > 2 && $x !== $t && str_contains( $t, $x ) && null !== ( $y = mro_limbi_gaseste( $x, $l ) ) ) { $la[ $x ] = $y; } } } // in mesaje, liniuta variantei e lunga
	return $la && ! $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM {$wpdb->prefix}mro_texte WHERE amprenta = %s LIMIT 1", md5( $k ) ) ) ? strtr( $t, $la ) : null; // phpcs:ignore
}
/** Se descurca sablonul singur cu textul asta? Raspunde fara traducerile magazinului si doar daca iese tradus cu totul. */
function mro_limbi_acoperit( string $k, string $l ): bool {
	$v = array(); foreach ( array( 'mro_limbi_stiute', 'mro_limbi_gasite' ) as $n ) { $v[ $n ] = $GLOBALS[ $n ] ?? null; unset( $GLOBALS[ $n ] ); } $GLOBALS['mro_limbi_strict'] = true;
	try { return isset( mro_limbi_sablon( $l )['chei'][ $k ] ) || ( ! str_contains( $k, '{' ) && null !== mro_limbi_gaseste( $k, $l, (bool) preg_match( '~<\d+/?>~', $k ) ) ); }
	finally { unset( $GLOBALS['mro_limbi_strict'], $GLOBALS['mro_limbi_gasite'], $GLOBALS['mro_limbi_stiute'] ); foreach ( $v as $n => $x ) { if ( null !== $x ) { $GLOBALS[ $n ] = $x; } } }
}
/** Un text simplu, cu mai multe randuri daca are: subiectul unui email, un mesaj. */
function mro_limbi_text( string $t, ?string $l = null ): string {
	$l ??= mro_limba(); if ( 'ro' === $l ) { return $t; }
	return (string) preg_replace_callback( '/^([^\S\n]*)(\S[^\n]*?)([^\S\n]*)$/mu', fn( $m ) => $m[1] . ( mro_limbi_gaseste( $m[2], $l ) ?? $m[2] ) . $m[3], $t );
}

/** Text pentru pagina. Suma ramane lipita de moneda ei, ca semnul sa nu cada pe randul urmator. */
function mro_limbi_scapa( string $t ): string { return (string) preg_replace( '/(?<=\d) (?=(?:lei|\p{Sc}|Ft|zł|CHF|MDL)(?![\p{L}\d]))/u', "\u{a0}", htmlspecialchars( $t, ENT_NOQUOTES, 'UTF-8', false ) ); }

/**
 * Desface HTML-ul in bucati: [felul, textul brut, numele, se inchide]. Felul: t = text, e = eticheta care poate sta in mijlocul unei fraze, g = una fara
 * continut (br, img, svg), p = un pret intreg, scris de WooCommerce, s = script, m = margine de fraza (orice altceva).
 */
function mro_limbi_desface( string $h ): array {
	static $rand = array( 'a' => 'e', 'abbr' => 'e', 'b' => 'e', 'bdi' => 'e', 'bdo' => 'e', 'cite' => 'e', 'data' => 'e', 'del' => 'e', 'dfn' => 'e', 'em' => 'e', 'font' => 'e', 'i' => 'e', 'ins' => 'e', 'kbd' => 'e', 'mark' => 'e', 'q' => 'e', 's' => 'e', 'small' => 'e', 'span' => 'e', 'strong' => 'e', 'sub' => 'e', 'sup' => 'e', 'time' => 'e', 'u' => 'e', 'var' => 'e', 'br' => 'g', 'wbr' => 'g', 'img' => 'g' );
	static $intreg = array( 'script' => 's', 'svg' => 'g', 'style' => 'm', 'textarea' => 'm', 'template' => 'm', 'noscript' => 'm', 'iframe' => 'm', 'math' => 'm', 'code' => 'm', 'pre' => 'm' );
	$l = array(); $n = strlen( $h ); $i = 0;
	while ( $i < $n ) {
		if ( '<' !== $h[ $i ] ) { $j = strpos( $h, '<', $i ); $j = false === $j ? $n : $j; $l[] = array( 't', substr( $h, $i, $j - $i ), '', false ); $i = $j; continue; }
		if ( '<!--' === substr( $h, $i, 4 ) ) { $j = strpos( $h, '-->', $i + 4 ); $j = false === $j ? $n : $j + 3; $l[] = array( 'm', substr( $h, $i, $j - $i ), '', false ); $i = $j; continue; }
		if ( ! preg_match( '~<(/?)([a-zA-Z][a-zA-Z0-9:-]*)(?:[^>"\']++|"[^"]*"|\'[^\']*\')*+>~A', $h, $m, 0, $i ) ) { $j = strpos( $h, '<', $i + 1 ); $j = false === $j ? $n : $j; $l[] = array( 'm', substr( $h, $i, $j - $i ), '', false ); $i = $j; continue; }
		$e = strtolower( $m[2] ); $j = $i + strlen( $m[0] ); $inchis = '' !== $m[1]; $fel = $rand[ $e ] ?? 'm';
		$pret = 'span' === $e && ! $inchis && str_contains( $m[0], 'woocommerce-Price-amount' );
		if ( ! $inchis && ! str_ends_with( $m[0], '/>' ) && ( $pret || isset( $intreg[ $e ] ) || preg_match( '/\stranslate\s*=\s*["\']?no\b|\sclass\s*=\s*["\'][^"\']*\bnotranslate\b/i', $m[0] ) ) ) { // se sare cu tot cu continut
			$fel = $pret ? 'p' : ( $intreg[ $e ] ?? 'm' ); $ad = 1; $p = $j; while ( $ad && preg_match( "~<(/?)$e(?=[\s>/])[^>]*>~i", $h, $y, PREG_OFFSET_CAPTURE, $p ) ) { $ad += '' !== $y[1][0] ? -1 : ( 'script' === $e ? 0 : 1 ); $p = $y[0][1] + strlen( $y[0][0] ); } $j = $ad ? $n : $p;
		}
		$l[] = array( $fel, substr( $h, $i, $j - $i ), $e, $inchis ); $i = $j;
	}
	return $l;
}

/** Fraza cu etichete sau preturi in mijloc dintr-un sir de bucati ($de…$la): [prima, ultima, textul cu <1>…</1>, etichetele]. Null cand e un singur text sau etichetele nu se inchid. */
function mro_limbi_fraza( array $l, int $de, int $la ): ?array {
	$cu = array(); $st = array(); $per = array();
	for ( $i = $de; $i <= $la; $i++ ) {
		if ( 'p' === $l[ $i ][0] || ( 't' === $l[ $i ][0] && preg_match( '/\p{L}|\d\s?\p{Sc}/u', $l[ $i ][1] ) ) ) { $cu[] = $i; } elseif ( 'e' === $l[ $i ][0] ) { if ( ! $l[ $i ][3] ) { $st[] = $i; } elseif ( $st && $l[ end( $st ) ][2] === $l[ $i ][2] ) { $d = array_pop( $st ); $per[ $d ] = $i; $per[ $i ] = $d; } else { return null; } }
	}
	if ( count( $cu ) < 2 || $st ) { return null; } $a = $cu[0]; $b = end( $cu );
	do { $x = array( $a, $b ); for ( $i = $a; $i <= $b; $i++ ) { if ( isset( $per[ $i ] ) ) { $a = min( $a, $per[ $i ] ); $b = max( $b, $per[ $i ] ); } } } while ( array( $a, $b ) !== $x );
	if ( $b < $la && 't' === $l[ $b + 1 ][0] && preg_match( '/^[.,;:!?…)”"]+\s*$/u', $l[ $b + 1 ][1] ) ) { ++$b; } // punctul de dupa ultima eticheta e al frazei
	$k = ''; $et = array(); $nr = 0; $al = array();
	for ( $i = $a; $i <= $b; $i++ ) { if ( 't' === $l[ $i ][0] ) { $k .= $l[ $i ][1]; continue; } if ( 'g' === $l[ $i ][0] || 'p' === $l[ $i ][0] ) { ++$nr; $x = "<$nr/>"; } elseif ( $l[ $i ][3] ) { $x = '</' . $al[ $per[ $i ] ] . '>'; } else { $al[ $i ] = ++$nr; $x = "<$nr>"; } $k .= $x; $et[ $x ] = $i; }
	return array( $a, $b, $k, $et );
}
/** Pune etichetele adevarate in traducerea unei fraze. Null daca traducerea a pierdut sau a dublat vreuna. */
function mro_limbi_pune( string $t, array $et, array $l ): ?string {
	$r = ''; $are = array(); foreach ( preg_split( '~(</?\d+/?>)~', $t, -1, PREG_SPLIT_DELIM_CAPTURE ) as $i => $x ) { if ( 0 === $i % 2 ) { $r .= mro_limbi_scapa( $x ); continue; } if ( ! isset( $et[ $x ] ) || isset( $are[ $x ] ) ) { return null; } $are[ $x ] = 1; $r .= $l[ $et[ $x ] ][1]; }
	return count( $are ) === count( $et ) ? $r : null;
}
/** Sirurile de bucati care pot fi o fraza: [prima, ultima], doar cele cu un text de citit. */
function mro_limbi_randuri( array $l ): array {
	$r = array(); $de = null; $are = false; $l[] = array( 'm', '', '', false );
	foreach ( $l as $i => $x ) { if ( 'm' === $x[0] || 's' === $x[0] ) { if ( null !== $de && $are ) { $r[] = array( $de, $i - 1 ); } $de = null; $are = false; continue; } $de ??= $i; $are = $are || ( 't' === $x[0] && preg_match( '/\p{L}/u', $x[1] ) ); } return $r;
}

/** Atributele de citit dintr-o eticheta: [ca in HTML => valoarea]. */
function mro_limbi_atribute( array $x ): array {
	if ( $x[3] || ! in_array( $x[0], array( 'e', 'g', 'm' ), true ) || ! str_contains( $x[1], '=' ) || 'svg' === $x[2] ) { return array(); }
	$a = 'placeholder|aria-label|aria-description|title|alt|label|data-title|data-label|data-placeholder|data-titlu|data-gol'; if ( 'meta' === $x[2] ) { $a = preg_match( '~(?:name|property)=["\'](?:description|(?:og|twitter):(?:title|description|image:alt))["\']~i', $x[1] ) ? 'content' : ''; } elseif ( 'input' === $x[2] && preg_match( '~type=["\']?(?:submit|button|reset)~i', $x[1] ) ) { $a .= '|value'; } elseif ( 'button' === $x[2] ) { $a .= '|data-value'; } // din data-value isi ia WooCommerce textul butonului de comanda, dupa ce se alege plata
	$r = array(); if ( $a && preg_match_all( "~\s(?:$a)\s*=\s*(\"[^\"]*\"|'[^']*')~i", $x[1], $m, PREG_SET_ORDER ) ) { foreach ( $m as $y ) { $v = substr( $y[1], 1, -1 ); if ( preg_match( '/\p{L}/u', $v ) ) { $r[ $y[0] ] = $v; } } } return $r;
}

/** HTML-ul tradus. $l e limba; fara ea, cea a paginii. */
function mro_limbi_html( string $h, ?string $l = null ): string {
	$l ??= mro_limba(); if ( 'ro' === $l || '' === trim( $h ) ) { return $h; }
	$b = mro_limbi_desface( $h ); $r = mro_limbi_randuri( $b ); $chei = array(); $fraze = array(); $atr = array();
	foreach ( $r as $j => list( $de, $la ) ) { $f = mro_limbi_fraza( $b, $de, $la ); if ( $f ) { $fraze[ $j ] = $f; array_push( $chei, ...mro_limbi_candidati( $f[2] ) ); } for ( $i = $de; $i <= $la; $i++ ) { if ( 't' === $b[ $i ][0] ) { array_push( $chei, ...mro_limbi_candidati( $b[ $i ][1] ) ); } } }
	foreach ( $b as $i => $x ) { $a = mro_limbi_atribute( $x ); if ( $a ) { $atr[ $i ] = $a; foreach ( $a as $v ) { array_push( $chei, ...mro_limbi_candidati( $v ) ); } } } mro_limbi_incarca( $l, array_unique( $chei ) );
	foreach ( $atr as $i => $a ) { foreach ( $a as $brut => $v ) { $t = mro_limbi_gaseste( $v, $l ); if ( null !== $t ) { $g = substr( $brut, -1 ); $b[ $i ][1] = str_replace( $brut, substr( $brut, 0, -strlen( $v ) - 2 ) . $g . htmlspecialchars( $t, ENT_QUOTES, 'UTF-8', false ) . $g, $b[ $i ][1] ); } } }
	foreach ( $b as $i => $x ) {
		if ( str_contains( $x[1], 'data-wp-context' ) ) { $b[ $i ][1] = $x[1] = (string) preg_replace_callback( '~(\sdata-wp-context[\w-]*\s*=\s*)("[^"]*"|\'[^\']*\')~', function ( $m ) use ( $l ) { $v = html_entity_decode( substr( $m[2], 1, -1 ), ENT_QUOTES, 'UTF-8' ); $p = strcspn( $v, '{' ); $j = json_decode( substr( $v, $p ) ); return is_object( $j ) ? $m[1] . '"' . htmlspecialchars( substr( $v, 0, $p ) . wp_json_encode( mro_limbi_date( $j, $l ), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP ), ENT_QUOTES, 'UTF-8' ) . '"' : $m[0]; }, $x[1] ); }
		if ( 's' === $x[0] && str_contains( substr( $x[1], 0, 120 ), 'data-@wordpress/interactivity"' ) ) { $b[ $i ][1] = (string) preg_replace_callback( '~^(<[^>]*>\s*)(.*?)(\s*</script\s*>)$~is', function ( $m ) use ( $l ) { $j = json_decode( $m[2] ); return is_object( $j ) ? $m[1] . wp_json_encode( mro_limbi_date( $j, $l ), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES ) . $m[3] : $m[0]; }, $x[1] ); continue; }
		if ( 's' === $x[0] ) { if ( str_contains( substr( $x[1], 0, 120 ), 'application/ld+json' ) ) { $b[ $i ][1] = (string) preg_replace_callback( '~^(<[^>]*>)(.*)(</script\s*>)$~is', function ( $m ) use ( $l ) { $j = json_decode( $m[2] ); return null === $j ? $m[0] : $m[1] . wp_json_encode( mro_limbi_valori( $j, $l ), JSON_HEX_TAG | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) . $m[3]; }, $x[1] ); } continue; }
		if ( $x[3] || 't' === $x[0] ) { continue; }
		// Un link scris de mana in continut sau in meniu duce la pagina in romana; il ducem la cea in limba clientului. Cele cu hreflang sunt alese dinadins.
		if ( ( 'a' === $x[2] || 'form' === $x[2] ) && ! str_contains( $x[1], 'hreflang' ) ) { $b[ $i ][1] = (string) preg_replace_callback( '~(\s(?:href|action)\s*=\s*)("[^"]*"|\'[^\']*\')~i', fn( $m ) => $m[1] . $m[2][0] . mro_limbi_adresa( substr( $m[2], 1, -1 ), $l ) . $m[2][0], $b[ $i ][1], 1 ); }
		if ( str_contains( $x[1], 'data-product_variations=' ) ) { $b[ $i ][1] = (string) preg_replace_callback( '~(\sdata-product_variations=")([^"]*)"~', function ( $m ) use ( $l ) { $j = json_decode( html_entity_decode( $m[2], ENT_QUOTES, 'UTF-8' ) ); return is_array( $j ) ? $m[1] . wc_esc_json( wp_json_encode( mro_limbi_valori( $j, $l ) ) ) . '"' : $m[0]; }, $b[ $i ][1] ); }
	}
	foreach ( $r as $j => list( $de, $la ) ) {
		if ( isset( $fraze[ $j ] ) ) { list( $a, $z, $k, $et ) = $fraze[ $j ]; $t = mro_limbi_gaseste( $k, $l, true ); $t = null === $t ? null : mro_limbi_pune( $t, $et, $b ); if ( null !== $t ) { preg_match( '/^((?:\s|&nbsp;|&#160;)*).*?((?:\s|&nbsp;|&#160;)*)$/us', $k, $m ); for ( $i = $a; $i <= $z; $i++ ) { $b[ $i ][1] = ''; } $b[ $a ][1] = ( $m[1] ?? '' ) . $t . ( $m[2] ?? '' ); continue; } if ( str_contains( $b[ $de - 1 ][1] ?? '', 'data-mro-intreg' ) ) { continue; } }
		for ( $i = $de; $i <= $la; $i++ ) { if ( 't' !== $b[ $i ][0] ) { continue; } $t = mro_limbi_gaseste( $b[ $i ][1], $l ); if ( null !== $t && preg_match( '/^((?:\s|&nbsp;|&#160;)*).*?((?:\s|&nbsp;|&#160;)*)$/us', $b[ $i ][1], $m ) ) { $b[ $i ][1] = $m[1] . mro_limbi_scapa( trim( $t ) ) . $m[2]; } }
	}
	return implode( '', array_column( $b, 1 ) );
}

/** Valorile unui raspuns pentru script (cosul lateral, variantele, datele structurate). Slugurile si codurile raman cum sunt. */
function mro_limbi_valori( $v, string $l, bool $citite = false ) {
	if ( ! $citite ) { $c = array(); $u = function ( $x ) use ( &$u, &$c ) { foreach ( is_iterable( $x ) || is_object( $x ) ? (array) $x : array( $x ) as $y ) { if ( is_string( $y ) ) { if ( ! str_contains( $y, '<' ) && preg_match( '/\p{L}{2}/u', $y ) ) { array_push( $c, ...mro_limbi_candidati( $y ) ); } } elseif ( is_array( $y ) || is_object( $y ) ) { $u( $y ); } } }; $u( $v ); mro_limbi_incarca( $l, array_unique( $c ) ); }
	if ( is_array( $v ) || is_object( $v ) ) {
		foreach ( $v as $k => $x ) { if ( in_array( $k, array( 'attributes', 'sku', 'slug', 'url', 'src', 'srcset', 'cod', '@type', '@id', '@context' ), true ) && ! is_int( $k ) ) { continue; } $y = mro_limbi_valori( $x, $l, true ); if ( is_object( $v ) ) { $v->$k = $y; } else { $v[ $k ] = $y; } } return $v;
	}
	if ( ! is_string( $v ) || '' === $v ) { return $v; } return str_contains( $v, '<' ) ? mro_limbi_html( $v, $l ) : ( mro_limbi_gaseste( $v, $l ) ?? $v );
}

/**
 * Datele pe care le tin blocurile in pagina pentru scripturile lor (filtrele, mesajele cosului, butonul de cumparare): ramase in romana, scriptul le-ar pune
 * inapoi peste textele traduse. Se traduc doar campurile citite de om; restul sunt coduri.
 */
function mro_limbi_date( $v, string $l, bool $text = false ) {
	static $citite = array( 'label' => 1, 'ariaLabel' => 1, 'activeLabel' => 1, 'activeLabelTemplate' => 1, 'announcement' => 1, 'notice' => 1, 'addToCartText' => 1, 'inTheCartText' => 1, 'addToCartAriaLabel' => 1 );
	if ( is_array( $v ) || is_object( $v ) ) { foreach ( $v as $k => $x ) { $y = mro_limbi_date( $x, $l, is_int( $k ) ? $text : isset( $citite[ $k ] ) ); if ( is_object( $v ) ) { $v->$k = $y; } else { $v[ $k ] = $y; } } return $v; }
	if ( ! $text || ! is_string( $v ) || '' === $v ) { return $v; } return str_contains( $v, '<' ) ? mro_limbi_html( $v, $l ) : ( mro_limbi_gaseste( $v, $l ) ?? $v );
}

/** Textele de tradus dintr-o bucata de continut, asa cum le cauta mai tarziu pagina: frazele intregi, cu etichetele numerotate. */
function mro_limbi_bucati( string $h ): array {
	$b = mro_limbi_desface( $h ); $r = array();
	foreach ( mro_limbi_randuri( $b ) as list( $de, $la ) ) { $f = mro_limbi_fraza( $b, $de, $la ); if ( $f ) { $r[] = $f[2]; continue; } for ( $i = $de; $i <= $la; $i++ ) { if ( 't' === $b[ $i ][0] ) { $r[] = $b[ $i ][1]; } } }
	foreach ( $b as $x ) {
		array_push( $r, ...array_values( mro_limbi_atribute( $x ) ) );
		// Blocurile fara HTML al lor (meniul, cautarea) isi tin textele in comentariul din fata.
		if ( str_starts_with( $x[1], '<!-- wp:' ) && preg_match( '~\{.*\}~s', $x[1], $m ) ) { $j = json_decode( $m[0], true ); if ( is_array( $j ) ) { array_walk_recursive( $j, function ( $v, $k ) use ( &$r ) { if ( is_string( $v ) && in_array( $k, array( 'label', 'placeholder', 'buttonText', 'title', 'moreText', 'alt', 'text' ), true ) ) { array_push( $r, ...( str_contains( $v, '<' ) ? mro_limbi_bucati( $v ) : array( $v ) ) ); } } ); } }
	}
	$l = array(); foreach ( $r as $x ) { $x = trim( (string) preg_replace( '/\s+/u', ' ', html_entity_decode( $x, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) ); $k = mro_limbi_cheie( $x ); if ( ! mro_limbi_neutru( trim( (string) preg_replace( '~</?\d+/?>|\[[^\]]*\]|\{\w+\}~', '', $k ) ) ) ) { $l[ $k ] ??= $x; } } return array_values( $l );
}
