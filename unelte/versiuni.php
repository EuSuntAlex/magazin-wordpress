<?php
/**
 * Partea de versiuni din bin/impacheteaza.sh si bin/exporta.sh. Se cheama din ele:
 *   cheie                      face cheia de semnat, daca nu exista, si pune perechea ei publica in plugin (sursa.json)
 *   adresa https://…           de unde isi iau magazinele versiunile
 *   ingheata                   scrie lista de fisiere a versiunii (amprenta.json) in plugin si in tema sau, daca o are deja, se opreste la ce difera de ea
 *   verifica [--din-nou]       versiunea noua e gata de impachetat? Cu --din-nou, isi reface lista de fisiere
 *   lista                      semneaza lista celor doua arhive din gata/versiuni
 */
define( 'MRO_UNELTE', 1 ); $BAZA = dirname( __DIR__ ); $PLUGIN = "$BAZA/plugin/magazin-ro"; $TEMA = "$BAZA/tema/magazin-baza"; $SURSA = "$PLUGIN/module/actualizari/sursa.json";
$CHEI = getenv( 'MAGAZIN_CHEI' ) ?: "$BAZA/chei"; $GATA = ( getenv( 'MAGAZIN_GATA' ) ?: "$BAZA/gata" ) . '/versiuni'; require "$PLUGIN/module/actualizari/amprenta.php";
function opreste( string $m ): never { fwrite( STDERR, "\033[31mEroare: $m\033[0m\n" ); exit( 1 ); }
function camp( string $f, string $c ): string { return preg_match( '/^[ \t*]*' . preg_quote( $c, '/' ) . ':[ \t]*(.+?)[ \t]*$/mi', (string) file_get_contents( $f ), $m ) ? $m[1] : ''; }
function sursa( ?array $nou = null ): array { global $SURSA; if ( $nou ) { file_put_contents( $SURSA, json_encode( $nou, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . "\n" ); return $nou; } $s = json_decode( (string) file_get_contents( $SURSA ), true ); return is_array( $s ) ? $s + array( 'adresa' => '', 'chei' => array() ) : opreste( 'module/actualizari/sursa.json nu e JSON corect' ); }
function noutati( string $v = '' ): array { global $BAZA; $r = array(); $acum = ''; foreach ( file( "$BAZA/NOUTATI.md" ) ?: array() as $l ) { if ( preg_match( '/^##\s+(\d+(?:\.\d+)+)/', $l, $m ) ) { $acum = $m[1]; $r[ $acum ] = array(); } elseif ( $acum && preg_match( '/^[-*]\s+(.+?)\s*$/', $l, $m ) ) { $r[ $acum ][] = $m[1]; } } return $v ? ( $r[ $v ] ?? array() ) : array_slice( $r, 0, 10, true ); }
/** Versiunea scrisa in antetul pluginului sau al temei. */
function versiunea( string $d ): string { return camp( is_file( "$d/magazin-ro.php" ) ? "$d/magazin-ro.php" : "$d/style.css", 'Version' ); }
/**
 * Un numar de versiune inseamna mereu aceleasi fisiere: dupa lista lor stie magazinul lansat ce e al sablonului si ce a schimbat cineva doar in el. O versiune
 * fara lista si-o face acum; una care o are intoarce fisierele diferite, iar cu $sterse si folderele de module sterse.
 */
function ingheata( bool $din_nou = false, bool $sterse = false ): array {
	global $PLUGIN, $TEMA; $r = array();
	foreach ( array( $PLUGIN, $TEMA ) as $d ) {
		$v = versiunea( $d ); if ( $din_nou || $v !== ( mro_amprenta_veche( $d )['versiune'] ?? '' ) ) { file_put_contents( "$d/amprenta.json", json_encode( array( 'versiune' => $v, 'fisiere' => mro_amprenta( $d ) ), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . "\n" ) || opreste( "nu pot scrie $d/amprenta.json" ); continue; }
		$x = mro_amprenta_dif( $d ); foreach ( array_merge( $x['schimbate'], $x['in_plus'], $sterse ? array_map( fn( $m ) => "module/$m", $x['module'] ) : array() ) as $f ) { $r[] = basename( dirname( $d ) ) . '/' . basename( $d ) . "/$f"; }
	} return $r;
}
/** Primele fisiere dintr-o lista, cate unul pe rand. */
function randuri( array $l ): string { return "\n  " . implode( "\n  ", array_slice( $l, 0, 8 ) ) . ( count( $l ) > 8 ? "\n  … inca " . ( count( $l ) - 8 ) : '' ) . "\n"; }
/** Cheia secreta, cu perechea ei deja in plugin. O cheie noua se face doar daca nu a existat niciodata una. */
function cheia(): string {
	global $CHEI; $f = "$CHEI/versiuni.cheie"; $s = sursa();
	if ( is_file( $f ) ) {
		$k = base64_decode( trim( (string) file_get_contents( $f ) ), true ); if ( ! $k || SODIUM_CRYPTO_SIGN_SECRETKEYBYTES !== strlen( $k ) ) { opreste( "cheia din $f e stricata. Pune-o la loc din copia ta." ); }
		$p = base64_encode( sodium_crypto_sign_publickey_from_secretkey( $k ) ); if ( in_array( $p, $s['chei'], true ) ) { return $k; }
		if ( $s['chei'] ) { opreste( "cheia din $f nu e perechea celei din sursa.json, deci magazinele lansate ar refuza versiunea. Pune la loc cheia buna, din copia ta." ); } $s['chei'][] = $p; sursa( $s ); return $k;
	}
	if ( $s['chei'] ) { opreste( "lipseste $f, cheia cu care semnezi versiunile. Pune-o la loc din copia ta. Daca s-a pierdut de tot, goleste „chei” din plugin/magazin-ro/module/actualizari/sursa.json, ruleaza din nou si urca arhiva noua de mana, o data, in fiecare magazin lansat." ); }
	if ( ! is_dir( $CHEI ) && ! mkdir( $CHEI, 0700, true ) ) { opreste( "nu pot face folderul $CHEI" ); } $k = sodium_crypto_sign_secretkey( sodium_crypto_sign_keypair() ); $u = umask( 0177 ); $ok = file_put_contents( $f, base64_encode( $k ) . "\n" ); umask( $u ); if ( ! $ok ) { opreste( "nu pot scrie $f" ); }
	$s['chei'][] = base64_encode( sodium_crypto_sign_publickey_from_secretkey( $k ) ); sursa( $s ); echo "Am facut cheia cu care semnezi versiunile: $f\nPune-i acum o copie in managerul tau de parole. Fara ea, magazinele lansate nu mai primesc versiuni noi din panou.\n"; return $k;
}
function ultima(): array { global $GATA; $j = is_file( "$GATA/versiuni.json" ) ? json_decode( (string) file_get_contents( "$GATA/versiuni.json" ), true ) : null; return (array) json_decode( (string) ( $j['date'] ?? '' ), true ); }

$V = camp( "$PLUGIN/magazin-ro.php", 'Version' ); $a = array_slice( $argv, 1 );
switch ( $a[0] ?? '' ) {
	case 'versiune': echo $V; break;
	case 'cheie': cheia(); break;
	case 'are-adresa': exit( sursa()['adresa'] ? 0 : 1 );
	case 'adresa':
		$u = rtrim( (string) ( $a[1] ?? '' ), '/' ); if ( ! preg_match( '#^https://[^/\s]+\.[^/\s]+(/\S*)?$|^http://localhost(:\d+)?(/\S*)?$#', $u ) ) { opreste( 'adresa trebuie sa inceapa cu https://, de exemplu https://versiuni.firma-ta.ro/magazin' ); } sursa( array( 'adresa' => $u ) + sursa() ); echo "Magazinele isi iau versiunile de la $u\n"; break;
	case 'ingheata':
		$x = ingheata(); if ( $x ) { opreste( "fisierele astea nu mai sunt ca in versiunea $V:" . randuri( $x ) . "Schimbarea e pentru toate magazinele? Ridica versiunea in magazin-ro.php (antet si MRO_VERSIUNE) si in tema/magazin-baza/style.css.\nE doar pentru clientul asta? Mut-o in tema lui, clienti/<firma>/: aici, prima versiune noua i-ar sterge-o." ); } break;
	case 'verifica':
		if ( ! preg_match( '/^\d+\.\d+\.\d+$/', $V ) ) { opreste( "versiunea din magazin-ro.php nu arata ca 1.10.0: $V" ); } $c = preg_match( "/define\( 'MRO_VERSIUNE', '([^']+)' \)/", (string) file_get_contents( "$PLUGIN/magazin-ro.php" ), $m ) ? $m[1] : ''; $t = camp( "$TEMA/style.css", 'Version' );
		if ( $c !== $V || $t !== $V ) { opreste( "versiunea trebuie sa fie aceeasi in trei locuri: magazin-ro.php are $V in antet si $c la MRO_VERSIUNE, iar tema/magazin-baza/style.css are $t." ); }
		if ( ! noutati( $V ) ) { opreste( "scrie in NOUTATI.md ce aduce versiunea $V, sub „## $V”: textul apare in panoul magazinelor." ); } if ( ! sursa()['adresa'] ) { opreste( 'nu stiu de unde isi iau magazinele versiunile. Prima data: bin/impacheteaza.sh --adresa=https://versiuni.firma-ta.ro/magazin' ); }
		foreach ( array( $PLUGIN, $TEMA ) as $d ) { foreach ( array_keys( mro_amprenta( $d ) ) as $f ) { if ( str_ends_with( $f, '.php' ) ) { try { token_get_all( (string) file_get_contents( "$d/$f" ), TOKEN_PARSE ); } catch ( ParseError $e ) { opreste( basename( $d ) . "/$f, randul {$e->getLine()}: {$e->getMessage()}" ); } } } }
		$u = ultima(); $uv = (string) ( $u['plugin']['versiune'] ?? '' ); if ( $uv && version_compare( $V, $uv, '<' ) ) { opreste( "ultima versiune impachetata e $uv, mai noua decat $V." ); }
		$din_nou = in_array( '--din-nou', $a, true ); if ( $uv === $V && ! $din_nou && sursa()['adresa'] !== ( $u['adresa'] ?? '' ) ) { opreste( "versiunea $V a fost impachetata pentru {$u['adresa']}. Magazinele afla adresa noua doar dintr-o versiune mai mare, pusa si la adresa veche: ridica versiunea. Daca inca nu ai urcat-o nicaieri, adauga --din-nou." ); }
		$x = ingheata( $din_nou, true ); if ( $x ) { opreste( "versiunea $V are deja lista ei de fisiere, iar astea difera:" . randuri( $x ) . "Magazinele care o au nu ar vedea schimbarea: ridica versiunea in magazin-ro.php (antet si MRO_VERSIUNE) si in tema/magazin-baza/style.css. Daca inca nu ai urcat-o si nu ai lansat niciun magazin cu ea, adauga --din-nou." ); } break;
	case 'lista':
		$k = cheia(); $w = (string) preg_replace( '/^.*\$wp_version = \'([^\']+)\'.*$/s', '$1', (string) @file_get_contents( ( getenv( 'MAGAZIN_SITE' ) ?: "$BAZA/site" ) . '/wp-includes/version.php' ) ); $d = array();
		foreach ( array( 'plugin' => array( "$PLUGIN/magazin-ro.php", "magazin-ro-$V.zip" ), 'tema' => array( "$TEMA/style.css", "magazin-baza-$V.zip" ) ) as $ce => list( $antet, $zip ) ) { if ( ! is_file( "$GATA/$zip" ) ) { opreste( "lipseste $zip" ); } $d[ $ce ] = array( 'versiune' => $V, 'fisier' => $zip, 'sha256' => hash_file( 'sha256', "$GATA/$zip" ), 'wp' => camp( $antet, 'Requires at least' ), 'php' => camp( $antet, 'Requires PHP' ) ); }
		$t = json_encode( $d + array( 'adresa' => sursa()['adresa'], 'testat' => preg_match( '/^\d+(\.\d+)+$/', $w ) ? $w : '', 'emis' => gmdate( 'Y-m-d H:i:s' ), 'noutati' => noutati() ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR );
		$j = json_encode( array( 'semnatura' => base64_encode( sodium_crypto_sign_detached( MRO_VERSIUNI_SEMN . $t, $k ) ), 'date' => $t ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR );
		// O citim ca magazinul, inainte sa plece.
		$e = mro_versiuni_desface( $j, sursa()['chei'] )[1]; if ( $e ) { opreste( "lista nu trece de verificarea magazinului: $e" ); } file_put_contents( "$GATA/versiuni.json", $j ); break;
	default: opreste( 'comanda necunoscuta. Foloseste bin/impacheteaza.sh' );
}
