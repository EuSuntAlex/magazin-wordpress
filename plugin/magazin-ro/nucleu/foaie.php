<?php
/**
 * Tabele din fisiere: citeste .xlsx si .csv rand cu rand, scrie .xlsx. Un .xlsx e o arhiva cu fisiere XML, deci nu cere nicio biblioteca.
 * Celulele cu numere vin ca int sau float, restul ca text: „1.250” scris de om e o mie doua sute cincizeci, dar 1.25 din Excel ramane 1,25.
 */
defined( 'ABSPATH' ) || exit;

/** Fisierul nu se poate folosi. Mesajul e pentru om, deci se poate arata in panou. */
class MRO_Fisier_Gresit extends RuntimeException {}

/** Ce fel de fisier e, dupa continut, nu dupa nume: xlsx sau csv. */
function mro_foaie_fel( string $f ): string {
	$n = is_file( $f ) ? (int) filesize( $f ) : 0; if ( ! $n ) { throw new MRO_Fisier_Gresit( 'Fișierul e gol.' ); } if ( $n > 50 * MB_IN_BYTES ) { throw new MRO_Fisier_Gresit( 'Fișierul e prea mare: cel mult 50 MB.' ); }
	$h = fopen( $f, 'rb' ); $t = (string) fread( $h, 4096 ); fclose( $h ); // phpcs:ignore
	if ( str_starts_with( $t, "PK\x03\x04" ) ) {
		if ( ! class_exists( 'ZipArchive' ) || ! class_exists( 'XMLReader' ) ) { throw new MRO_Fisier_Gresit( 'Serverul nu poate citi fișiere Excel: îi lipsesc extensiile PHP „zip” și „xmlreader”. Până le pornește găzduirea, salvează tabelul ca CSV.' ); }
		$z = new ZipArchive(); $da = true === $z->open( $f ) && false !== $z->locateName( 'xl/workbook.xml' ); if ( $da ) { return 'xlsx'; } throw new MRO_Fisier_Gresit( 'Fișierul nu e un tabel Excel. Salvează-l din Excel sau din Google Sheets ca .xlsx.' );
	}
	if ( str_starts_with( $t, "\xD0\xCF\x11\xE0" ) ) { throw new MRO_Fisier_Gresit( 'Fișierul e în formatul vechi .xls sau are parolă. Deschide-l în Excel și salvează-l ca .xlsx, fără parolă.' ); }
	if ( str_starts_with( $t, '%PDF' ) ) { throw new MRO_Fisier_Gresit( 'Fișierul e un PDF, nu un tabel. Cere-l în Excel sau CSV.' ); }
	$s = ltrim( preg_replace( '/^\xEF\xBB\xBF/', '', $t ) ); if ( str_starts_with( $s, '<' ) ) { throw new MRO_Fisier_Gresit( preg_match( '/<!doctype html|<html/i', $s ) ? 'În loc de tabel a venit o pagină web, de obicei una de autentificare. Verifică linkul.' : 'Fișierul e XML. Cere-l în Excel (.xlsx) sau CSV.' ); }
	if ( str_contains( $t, "\0" ) && ! preg_match( '/^(\xFF\xFE|\xFE\xFF)/', $t ) ) { throw new MRO_Fisier_Gresit( 'Fișierul nu e un tabel. Merg cele .xlsx și .csv.' ); }
	return 'csv';
}

/** Numele foilor care se vad. Un CSV are una singura, fara nume. */
function mro_foaie_foi( string $f ): array { return 'csv' === mro_foaie_fel( $f ) ? array( '' ) : array_map( 'strval', array_keys( mro_foaie_registru( $f )['foi'] ) ); }

/** Randurile cu ceva in ele: numarul randului => celulele. Fara nume de foaie, prima care se vede. */
function mro_foaie_randuri( string $f, string $foaie = '' ): Generator { return 'csv' === mro_foaie_fel( $f ) ? mro_foaie_csv( $f ) : mro_foaie_xlsx( $f, $foaie ); }

/** Randul pastrat: fara spatii la capete, fara coada de celule goale. Null daca e gol. */
function mro_foaie_rand( array $r ): ?array {
	foreach ( $r as $k => $x ) { if ( is_string( $x ) ) { $r[ $k ] = (string) preg_replace( '/^[\s\x{a0}\x{feff}]+|[\s\x{a0}]+$/u', '', $x ); } } while ( $r && '' === end( $r ) ) { array_pop( $r ); } return $r ?: null;
}

/** Textul unui CSV, in UTF-8, si despartitorul lui. Al treilea: era deja cu virgula si in UTF-8? */
function mro_foaie_csv_text( string $f ): array {
	$t = (string) file_get_contents( $f ); $curat = true; // phpcs:ignore
	if ( preg_match( '/^(\xFF\xFE|\xFE\xFF)/', $t, $m ) ) { $t = (string) mb_convert_encoding( substr( $t, 2 ), 'UTF-8', "\xFF\xFE" === $m[1] ? 'UTF-16LE' : 'UTF-16BE' ); $curat = false; } $t = preg_replace( '/^\xEF\xBB\xBF/', '', $t );
	// Excel pe Windows scrie CSV in codarea veche, cu ş si ţ cu sedila.
	if ( ! mb_check_encoding( $t, 'UTF-8' ) ) { $curat = false; $t = function_exists( 'iconv' ) && false !== ( $x = @iconv( 'CP1250', 'UTF-8//IGNORE', $t ) ) ? $x : mb_convert_encoding( $t, 'UTF-8', 'ISO-8859-2' ); } // phpcs:ignore
	$sep = preg_match( '/^"?sep=(.)"?\r?\n/i', $t, $m ) ? $m[1] : ''; if ( $sep ) { $t = substr( $t, strlen( $m[0] ) ); $curat = false; }
	if ( ! $sep ) {
		$l = array_slice( array_values( array_filter( preg_split( '/\r\n|\r|\n/', (string) preg_replace( '/"(?:[^"]|"")*"/', '', substr( $t, 0, 60000 ) ) ), fn( $x ) => '' !== trim( $x ) ) ), 0, 30 ); $nota = -1;
		foreach ( array( ';', "\t", ',', '|' ) as $d ) { $n = array_count_values( array_filter( array_map( fn( $x ) => substr_count( $x, $d ), $l ) ) ); arsort( $n ); $x = $n ? 100 * current( $n ) + min( 99, (int) key( $n ) ) : 0; if ( $x > $nota ) { $nota = $x; $sep = $d; } }
	}
	return array( $t, $sep, $curat && ',' === $sep );
}
function mro_foaie_csv( string $f ): Generator {
	list( $t, $sep ) = mro_foaie_csv_text( $f ); $h = fopen( 'php://temp/maxmemory:8388608', 'r+b' ); fwrite( $h, $t ); rewind( $h ); unset( $t ); $nr = 0; // phpcs:ignore
	while ( false !== ( $r = fgetcsv( $h, null, $sep, '"', '' ) ) ) { if ( ++$nr > 200000 ) { throw new MRO_Fisier_Gresit( 'Fișierul are peste 200.000 de rânduri.' ); } $r = mro_foaie_rand( array_map( 'strval', $r ) ); if ( $r ) { yield $nr => $r; } } fclose( $h ); // phpcs:ignore
}

/** Foile, formatele numerelor si calendarul din registru. */
function mro_foaie_registru( string $f ): array {
	$z = new ZipArchive(); if ( true !== $z->open( $f ) ) { throw new MRO_Fisier_Gresit( 'Fișierul Excel e stricat și nu se poate deschide.' ); }
	$xml = function ( string $p ) use ( $z ): ?DOMDocument { $s = $z->statName( $p ); if ( ! $s || $s['size'] > 20 * MB_IN_BYTES ) { return null; } $d = new DOMDocument(); return @$d->loadXML( (string) $z->getFromName( $p ), LIBXML_NONET | LIBXML_COMPACT ) ? $d : null; }; // phpcs:ignore
	$atr = function ( DOMElement $e, string $n ): string { foreach ( $e->attributes as $a ) { if ( $n === $a->localName ) { return $a->value; } } return ''; };
	$d = $xml( 'xl/workbook.xml' ); if ( ! $d ) { throw new MRO_Fisier_Gresit( 'Fișierul Excel e stricat: lista foilor nu se poate citi.' ); } $leg = array(); foreach ( $xml( 'xl/_rels/workbook.xml.rels' )?->getElementsByTagNameNS( '*', 'Relationship' ) ?? array() as $e ) { $t = $e->getAttribute( 'Target' ); $leg[ $e->getAttribute( 'Id' ) ] = str_starts_with( $t, '/' ) ? ltrim( $t, '/' ) : "xl/$t"; }
	$foi = array(); foreach ( $d->getElementsByTagNameNS( '*', 'sheet' ) as $e ) { $p = $leg[ $e->getAttributeNS( 'http://schemas.openxmlformats.org/officeDocument/2006/relationships', 'id' ) ?: $atr( $e, 'id' ) ] ?? ''; if ( in_array( $e->getAttribute( 'state' ), array( 'hidden', 'veryHidden' ), true ) || false === $z->locateName( $p ) ) { continue; } $foi[ $e->getAttribute( 'name' ) ] = $p; }
	if ( ! $foi ) { throw new MRO_Fisier_Gresit( 'Fișierul Excel nu are nicio foaie cu date.' ); } $pr = $d->getElementsByTagNameNS( '*', 'workbookPr' )->item( 0 );
	// Fiecare celula trimite la un stil, iar stilul la un format: „00000” pastreaza zerourile din coduri, „dd.mm.yyyy” inseamna data.
	$fel = array(); $s = $xml( 'xl/styles.xml' ); $cod = array(); foreach ( $s?->getElementsByTagNameNS( '*', 'numFmt' ) ?? array() as $e ) { $cod[ (int) $e->getAttribute( 'numFmtId' ) ] = $e->getAttribute( 'formatCode' ); }
	foreach ( $s?->getElementsByTagNameNS( '*', 'cellXfs' )->item( 0 )?->childNodes ?? array() as $e ) {
		if ( 'xf' !== $e->localName ) { continue; } $i = (int) $e->getAttribute( 'numFmtId' ); $c = strtok( (string) preg_replace( '/"[^"]*"|\\\\.|_.|\*.|\[[^\]]*\]/u', '', $cod[ $i ] ?? '' ), ';' );
		$fel[] = in_array( $i, array( 14, 15, 16, 17, 18, 19, 20, 21, 22, 27, 28, 29, 30, 31, 32, 33, 34, 35, 36, 45, 46, 47, 50, 51, 52, 53, 54, 55, 56, 57, 58 ), true ) || preg_match( '/[ymdhs]/i', (string) $c ) ? 'data' : ( preg_match( '/^0{2,}$/', (string) $c ) ? strlen( $c ) : '' );
	}
	return array( 'foi' => $foi, 'fel' => $fel, 'de1904' => $pr && in_array( $pr->getAttribute( 'date1904' ), array( '1', 'true' ), true ), 'marime' => array_map( fn( $p ) => (int) ( $z->statName( $p )['size'] ?? 0 ), array_values( $foi ) ), 'texte' => (int) ( $z->statName( 'xl/sharedStrings.xml' )['size'] ?? 0 ) );
}

/** Textul unei celule sau al unui text comun, cu bucatile formatate diferit puse la loc. */
function mro_foaie_bucati( DOMElement $e ): string {
	$t = ''; foreach ( $e->childNodes as $c ) { if ( 't' === $c->localName ) { $t .= $c->textContent; } elseif ( 'r' === $c->localName ) { foreach ( $c->childNodes as $y ) { if ( 't' === $y->localName ) { $t .= $y->textContent; } } } }
	return (string) preg_replace_callback( '/_x([0-9A-Fa-f]{4})_/', fn( $m ) => mb_chr( (int) hexdec( $m[1] ), 'UTF-8' ) ?: '', $t );
}

function mro_foaie_xlsx( string $f, string $foaie = '' ): Generator {
	$g = mro_foaie_registru( $f ); if ( '' !== $foaie && ! isset( $g['foi'][ $foaie ] ) ) { throw new MRO_Fisier_Gresit( "Fișierul nu mai are foaia „{$foaie}”." ); } $p = '' === $foaie ? reset( $g['foi'] ) : $g['foi'][ $foaie ];
	if ( $g['texte'] > 200 * MB_IN_BYTES || max( $g['marime'] ) > 800 * MB_IN_BYTES ) { throw new MRO_Fisier_Gresit( 'Tabelul e prea mare. Împarte-l în mai multe fișiere.' ); }
	$deschide = function ( string $p ) use ( $f ): ?XMLReader { $x = new XMLReader(); return @$x->open( "zip://$f#$p", null, LIBXML_NONET | LIBXML_COMPACT ) ? $x : null; }; // phpcs:ignore
	$texte = array(); $x = $g['texte'] ? $deschide( 'xl/sharedStrings.xml' ) : null; if ( $x ) { $ok = @$x->read(); while ( $ok ) { if ( XMLReader::ELEMENT === $x->nodeType && 'si' === $x->localName ) { $texte[] = mro_foaie_bucati( $x->expand() ); $ok = @$x->next(); } else { $ok = @$x->read(); } } $x->close(); } // phpcs:ignore
	$x = $deschide( $p ); if ( ! $x ) { throw new MRO_Fisier_Gresit( 'Foaia din fișierul Excel nu se poate citi.' ); } $nr = $n = 0; $ok = @$x->read(); // phpcs:ignore
	while ( $ok ) {
		if ( XMLReader::ELEMENT !== $x->nodeType || 'row' !== $x->localName ) { $ok = @$x->read(); continue; } // phpcs:ignore
		$nr = (int) $x->getAttribute( 'r' ) ?: $nr + 1; $r = array(); $k = -1;
		foreach ( $x->isEmptyElement ? array() : $x->expand()->childNodes as $c ) {
			if ( 'c' !== $c->localName ) { continue; } ++$k; if ( preg_match( '/^[A-Z]{1,3}/', $c->getAttribute( 'r' ), $m ) ) { $k = 0; foreach ( str_split( $m[0] ) as $l ) { $k = 26 * $k + ord( $l ) - 64; } --$k; }
			$v = ''; $is = null; foreach ( $c->childNodes as $y ) { if ( 'v' === $y->localName ) { $v = $y->textContent; } elseif ( 'is' === $y->localName ) { $is = $y; } } $t = $c->getAttribute( 't' ); if ( $k > 500 || ( '' === $v && ! $is ) ) { continue; }
			if ( 's' === $t ) { $v = $texte[ (int) $v ] ?? ''; } elseif ( 'inlineStr' === $t ) { $v = $is ? mro_foaie_bucati( $is ) : ''; } elseif ( 'e' === $t ) { $v = ''; } elseif ( 'b' === $t ) { $v = (int) $v; } elseif ( 'str' !== $t && 'd' !== $t && is_numeric( $v ) ) { $v = mro_foaie_numar( (float) $v, $g['fel'][ (int) $c->getAttribute( 's' ) ] ?? '', $g['de1904'] ); }
			while ( count( $r ) < $k ) { $r[] = ''; } $r[ $k ] = $v;
		}
		$r = mro_foaie_rand( $r ); if ( $r ) { if ( ++$n > 200000 ) { throw new MRO_Fisier_Gresit( 'Fișierul are peste 200.000 de rânduri.' ); } yield $nr => $r; } $ok = @$x->next(); // phpcs:ignore
	}
	$x->close();
}
/** Un numar din Excel: 19.989999999999998 e 19.99, 5.94E+12 e un cod de bare, iar 46381 cu format de data e 25 decembrie 2026. */
function mro_foaie_numar( float $v, $fel, bool $de1904 ) {
	if ( 'data' === $fel && $v >= 0 && $v < 2958466 ) { $s = (int) round( ( $v + ( $de1904 ? 1462 : 0 ) - 25569 ) * DAY_IN_SECONDS ); return $v < 1 ? gmdate( 'H:i', $s ) : gmdate( 0 === $s % DAY_IN_SECONDS ? 'Y-m-d' : 'Y-m-d H:i', $s ); }
	if ( floor( $v ) === $v && abs( $v ) < 1e15 ) { return is_int( $fel ) && $v >= 0 ? str_pad( (string) (int) $v, $fel, '0', STR_PAD_LEFT ) : (int) $v; } return (float) sprintf( '%.12G', $v );
}

/** Celula ca text: un cod de bare tinut ca numar are toate cifrele, iar 12.5 nu devine 12.500000. */
function mro_foaie_text( $v ): string { return is_float( $v ) ? rtrim( rtrim( number_format( $v, 6, '.', '' ), '0' ), '.' ) : (string) $v; }

/** Numarul dintr-o celula: „1.234,56 lei”, „1,234.56”, 12.5. Null daca nu e unul. $zecimala, cand se stie din restul coloanei, lamureste „1,234”. */
function mro_numar( $v, string $zecimala = '' ): ?float {
	if ( is_int( $v ) || is_float( $v ) ) { return (float) $v; } if ( ! preg_match( '/^[^\d\-]*(-?\d[\d.,]*)[^\d]*$/u', (string) preg_replace( "/[\s\x{a0}\x{202f}']+/u", '', (string) $v ), $m ) ) { return null; }
	$t = rtrim( $m[1], '.,' ); $p = strrpos( $t, '.' ); $w = strrpos( $t, ',' ); if ( '' === $zecimala ) { $u = max( (int) $p, (int) $w ); $s = $u ? $t[ $u ] : ''; $zecimala = ! $s || ( false === $p || false === $w ) && ( substr_count( $t, $s ) > 1 || preg_match( '/^-?[1-9]\d{0,2}[.,]\d{3}$/', $t ) ) ? ( ',' === $s ? '.' : ',' ) : $s; }
	return (float) str_replace( $zecimala, '.', str_replace( ',' === $zecimala ? '.' : ',', '', $t ) );
}
/** Semnul zecimal folosit intr-o coloana de texte: il da o valoare limpede, ca „12,50” sau „1.234,5”. Gol daca nu se poate sti. */
function mro_numar_zecimala( iterable $l ): string {
	$n = array( ',' => 0, '.' => 0 ); foreach ( $l as $v ) { if ( is_string( $v ) && preg_match( '/^[^\d]*\d[\d.,\s\x{a0}]*[^\d]*$/u', $v ) && preg_match( '/([.,])(\d+)\D*$/u', $v, $m ) && ( 3 !== strlen( $m[2] ) || preg_match( '/^\D*0[.,]/', $v ) || str_contains( strstr( $v, $m[0], true ) ?: '', ',' === $m[1] ? '.' : ',' ) ) ) { ++$n[ $m[1] ]; } } return $n[','] === $n['.'] ? '' : ( $n[','] > $n['.'] ? ',' : '.' );
}

/** Literele coloanei, ca in Excel: 0 = A, 27 = AB. */
function mro_foaie_coloana( int $i ): string { $l = ''; for ( ++$i; $i > 0; $i = intdiv( $i - 1, 26 ) ) { $l = chr( 65 + ( $i - 1 ) % 26 ) . $l; } return $l; }

/**
 * Ce e intr-o coloana, dupa numele ei: ean, cod, cod_furnizor, nume, stoc, categorie, poze, descriere, descriere_scurta, greutate, iar la preturi pret, achizitie, vanzare
 * sau redus, cu _tva sau _fara la coada cand numele o spune („Preț achiziție fără TVA” e achizitie_fara). Gol daca nu se intelege.
 */
function mro_foaie_ce( string $a ): string {
	$t = ' ' . trim( (string) preg_replace( '/[^a-z0-9]+/', ' ', strtolower( remove_accents( $a ) ) ) ) . ' '; $e = fn( string $r ) => 1 === preg_match( "/ (?:$r) /", $t );
	if ( $e( 'ean|ean ?13|ean ?8|gtin|upc|isbn|barcode|bar code|cod(?:ul|uri)? (?:de )?bare' ) ) { return 'ean'; }
	if ( $e( 'pret|pretul|preturi|price|cost|pvp|prp|rrp|srp|msrp|tarif' ) ) {
		$tva = $e( '(?:cu|incl|inclus|inclusiv|including|with) (?:de )?(?:tva|vat)|(?:tva|vat) (?:incl|inclus|inclusiv|included)' ) ? '_tva' : ( $e( '(?:fara|excl|exclusiv|excluding|net|without|plus|ex|no) (?:de )?(?:tva|vat)|net|netto' ) ? '_fara' : '' );
		if ( $e( 'redus|redusa|promo|promotie|promotional|sale|special|oferta|reducere|discount' ) ) { return "redus$tva"; }
		if ( $e( 'achizitie|achizitii|intrare|cumparare|furnizor|engros|en gros|angro|gros|wholesale|purchase|dealer|distribuitor|partener|revanzator|reseller|b2b|cost' ) ) { return "achizitie$tva"; }
		return ( $e( 'vanzare|vinzare|raft|recomandat|retail|public|lista|amanunt|pvp|prp|rrp|srp|msrp|obisnuit|regular|magazin|final|end user' ) ? 'vanzare' : 'pret' ) . $tva;
	}
	if ( $e( 'stoc|stock|stocuri|cantitate|cantitati|cant|qty|quantity|buc|bucati|disponibil|disponibilitate|availability' ) ) { return $e( 'min|minim|minima|max|maxim|bax|cutie|palet|set|pachet|ambalaj|rezervat|comanda' ) ? '' : 'stoc'; }
	if ( $e( 'poza|poze|imagine|imagini|image|images|foto|photo|photos|picture' ) ) { return 'poze'; } if ( $e( 'categorie|categorii|category|categories' ) ) { return 'categorie'; } if ( $e( 'greutate|weight|masa' ) ) { return 'greutate'; }
	if ( $e( '(?:cod|codul|sku|ref|referinta) (?:de la )?(?:furnizor|furnizorului|producator|supplier|vendor)|(?:supplier|vendor) (?:sku|code|ref)' ) ) { return $e( 'producator' ) ? '' : 'cod_furnizor'; }
	if ( $e( 'descriere|description' ) ) { return $e( 'scurta|short' ) ? 'descriere_scurta' : 'descriere'; } if ( $e( 'vamal|taric|hs|postal|culoare|producator|mpn|grupa|tip|brand|marca|link|url|furnizor' ) ) { return ''; }
	if ( $e( 'sku|cod|codul|code|ref|referinta|reference|item no|part number' ) ) { return 'cod'; } return $e( 'denumire|denumirea|nume|numele|name|title|titlu|produs|product|articol|item' ) ? 'nume' : '';
}
/** Randul cu numele coloanelor, printre primele: cel cu cele mai multe nume cunoscute. 0 daca fisierul incepe direct cu produse. */
function mro_foaie_cap( array $randuri ): int {
	$cap = 0; $max = 1; foreach ( $randuri as $nr => $x ) { $n = count( array_unique( array_filter( array_map( fn( $v ) => is_string( $v ) && mb_strlen( $v ) < 60 ? mro_foaie_ce( $v ) : '', $x ) ) ) ); if ( $n > $max ) { $max = $n; $cap = $nr; } } return $cap;
}
/** Primele randuri, cu numerele lor. */
function mro_foaie_inceput( string $f, string $foaie = '', int $n = 30 ): array { $l = array(); foreach ( mro_foaie_randuri( $f, $foaie ) as $nr => $r ) { $l[ $nr ] = $r; if ( count( $l ) >= $n ) { break; } } return $l; }

/** Scrie un .xlsx. $foi = nume => randuri; primul rand e capul de tabel. Numerele cu virgula au doua zecimale, ca sumele, iar un DateTimeInterface e o data adevarata. */
function mro_foaie_scrie( string $f, array $foi ): void {
	$z = new ZipArchive(); if ( true !== $z->open( $f, ZipArchive::CREATE | ZipArchive::OVERWRITE ) ) { throw new MRO_Fisier_Gresit( 'Fișierul Excel nu s-a putut scrie.' ); }
	$ns = 'http://schemas.openxmlformats.org/'; $cap = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"; $e = fn( string $t ) => htmlspecialchars( (string) preg_replace( '/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $t ), ENT_QUOTES | ENT_XML1, 'UTF-8' ); $i = 0; $l = $r = $c = '';
	foreach ( $foi as $n => $randuri ) {
		++$i; $lat = array(); $s = ''; $k = 0;
		foreach ( $randuri as $x ) { ++$k; $s .= "<row r=\"$k\">"; foreach ( array_values( $x ) as $j => $v ) { if ( null === $v || '' === $v ) { continue; } $a = mro_foaie_coloana( $j ) . $k; if ( $v instanceof DateTimeInterface ) { $lat[ $j ] = max( $lat[ $j ] ?? 8, 12 ); $s .= "<c r=\"$a\" s=\"3\"><v>" . (int) round( ( strtotime( $v->format( 'Y-m-d' ) . ' UTC' ) / DAY_IN_SECONDS ) + 25569 ) . '</v></c>'; continue; } $lat[ $j ] = max( $lat[ $j ] ?? 8, min( 46, mb_strlen( is_float( $v ) ? number_format( $v, 2 ) : (string) $v ) + 2 ) ); $s .= is_int( $v ) || is_float( $v ) ? "<c r=\"$a\"" . ( is_float( $v ) ? ' s="1"' : '' ) . '><v>' . mro_foaie_text( $v ) . '</v></c>' : "<c r=\"$a\"" . ( 1 === $k ? ' s="2"' : '' ) . ' t="inlineStr"><is><t xml:space="preserve">' . $e( (string) $v ) . '</t></is></c>'; } $s .= '</row>'; }
		$cols = ''; ksort( $lat ); foreach ( $lat as $j => $w ) { $cols .= '<col min="' . ( $j + 1 ) . '" max="' . ( $j + 1 ) . '" width="' . $w . '" customWidth="1"/>'; }
		$z->addFromString( "xl/worksheets/sheet$i.xml", $cap . "<worksheet xmlns=\"{$ns}spreadsheetml/2006/main\"><sheetViews><sheetView" . ( 1 === $i ? ' tabSelected="1"' : '' ) . ' workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>' . ( $cols ? "<cols>$cols</cols>" : '' ) . "<sheetData>$s</sheetData></worksheet>" );
		$l .= '<sheet name="' . $e( mb_substr( trim( str_replace( array( '[', ']', ':', '*', '?', '/', '\\' ), ' ', (string) $n ) ), 0, 31 ) ) . "\" sheetId=\"$i\" r:id=\"rId$i\"/>"; $r .= "<Relationship Id=\"rId$i\" Type=\"{$ns}officeDocument/2006/relationships/worksheet\" Target=\"worksheets/sheet$i.xml\"/>"; $c .= "<Override PartName=\"/xl/worksheets/sheet$i.xml\" ContentType=\"application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml\"/>";
	}
	$z->addFromString( '[Content_Types].xml', $cap . "<Types xmlns=\"{$ns}package/2006/content-types\"><Default Extension=\"rels\" ContentType=\"application/vnd.openxmlformats-package.relationships+xml\"/><Default Extension=\"xml\" ContentType=\"application/xml\"/><Override PartName=\"/xl/workbook.xml\" ContentType=\"application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml\"/><Override PartName=\"/xl/styles.xml\" ContentType=\"application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml\"/>$c</Types>" );
	$z->addFromString( '_rels/.rels', $cap . "<Relationships xmlns=\"{$ns}package/2006/relationships\"><Relationship Id=\"rId1\" Type=\"{$ns}officeDocument/2006/relationships/officeDocument\" Target=\"xl/workbook.xml\"/></Relationships>" ); $z->addFromString( 'xl/workbook.xml', $cap . "<workbook xmlns=\"{$ns}spreadsheetml/2006/main\" xmlns:r=\"{$ns}officeDocument/2006/relationships\"><sheets>$l</sheets></workbook>" );
	$z->addFromString( 'xl/_rels/workbook.xml.rels', $cap . "<Relationships xmlns=\"{$ns}package/2006/relationships\">$r<Relationship Id=\"rId" . ( $i + 1 ) . "\" Type=\"{$ns}officeDocument/2006/relationships/styles\" Target=\"styles.xml\"/></Relationships>" );
	$z->addFromString( 'xl/styles.xml', $cap . "<styleSheet xmlns=\"{$ns}spreadsheetml/2006/main\"><fonts count=\"2\"><font><sz val=\"11\"/><name val=\"Calibri\"/></font><font><b/><sz val=\"11\"/><name val=\"Calibri\"/></font></fonts><fills count=\"2\"><fill><patternFill patternType=\"none\"/></fill><fill><patternFill patternType=\"gray125\"/></fill></fills><borders count=\"1\"><border><left/><right/><top/><bottom/><diagonal/></border></borders><cellStyleXfs count=\"1\"><xf numFmtId=\"0\" fontId=\"0\" fillId=\"0\" borderId=\"0\"/></cellStyleXfs><cellXfs count=\"4\"><xf numFmtId=\"0\" fontId=\"0\" fillId=\"0\" borderId=\"0\" xfId=\"0\"/><xf numFmtId=\"4\" fontId=\"0\" fillId=\"0\" borderId=\"0\" xfId=\"0\" applyNumberFormat=\"1\"/><xf numFmtId=\"0\" fontId=\"1\" fillId=\"0\" borderId=\"0\" xfId=\"0\" applyFont=\"1\"/><xf numFmtId=\"14\" fontId=\"0\" fillId=\"0\" borderId=\"0\" xfId=\"0\" applyNumberFormat=\"1\"/></cellXfs></styleSheet>" );
	if ( ! $z->close() ) { throw new MRO_Fisier_Gresit( 'Fișierul Excel nu s-a putut scrie.' ); }
}
