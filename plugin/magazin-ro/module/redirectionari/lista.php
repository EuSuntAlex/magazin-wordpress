<?php
/** Adresele vechi puse in tabel: din text lipit, din Excel sau CSV, din sitemap.xml. Aceeasi lista pusa de doua ori nu dubleaza nimic. */
defined( 'ABSPATH' ) || exit;
if ( function_exists( 'mro_redirect_la' ) ) { return; }

/**
 * Unde trebuie sa ajunga, asa cum o scrie omul: o adresa, codul produsului, codul de bare sau numele intreg. Intoarce array( fel, ID, adresa ), gol daca nu gaseste.
 * $gazde: domeniile magazinului vechi. O adresa de pe ele e tot a magazinului, chiar daca acum lucrezi pe alt domeniu.
 */
function mro_redirect_la( string $t, array $gazde = array() ): array {
	$t = trim( $t ); if ( '' === $t ) { return array(); } $p = wc_get_product_id_by_sku( $t ) ?: ( preg_match( '/^\d{8,14}$/', $t ) ? (int) wc_get_product_id_by_global_unique_id( $t ) : 0 ); if ( $p && mro_adresa_de_la( 'p', $p ) ) { return array( 'p', $p, '' ); }
	if ( ! preg_match( '#/|^\?|^www\.#i', $t ) ) {
		global $wpdb; $l = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type IN ('product','page') AND post_status='publish' AND post_title IN (%s,%s) LIMIT 2", $t, wp_filter_kses( $t ) ) ); if ( 1 === count( $l ) ) { return array( 'p', (int) $l[0], '' ); }
		$c = $l ? null : get_term_by( 'name', preg_replace( '/ \(categorie\)$/', '', $t ), 'product_cat' ); return $c ? array( 't', $c->term_id, '' ) : array();
	}
	if ( preg_match( '#^www\.#i', $t ) ) { $t = "https://$t"; } $n = mro_adresa_norma( $t ); $x = str_ends_with( $t, '*' ) ? array() : mro_adresa_obiect( $n ); if ( $x ) { return array( $x[0], $x[1], '' ); }
	$g = mro_adresa_gazda( $t ); if ( '' !== $g && mro_adresa_gazda( home_url() ) !== $g && ! in_array( $g, $gazde, true ) ) { $u = esc_url_raw( $t, array( 'http', 'https' ) ); return $u ? array( '', 0, $u ) : array(); }
	$c = '/' . ltrim( (string) preg_replace( '#^(?:https?:)?//[^/?]*#i', '', $t ), '/' ); if ( ! preg_match( '#[?*]|\.\w{2,5}$|/$#', $c ) ) { $c = user_trailingslashit( $c ); }
	$stea = str_ends_with( $c, '*' ); $u = esc_url_raw( mro_adresa_domeniu() . ( $stea ? substr( $c, 0, -1 ) : $c ) ); return $u ? array( '', 0, (string) preg_replace( '#^https?://[^/]+#i', '', $u ) . ( $stea ? '*' : '' ) ) : array();
}

/** Pune un rand in tabel. Intoarce „nou”, „schimbat”, „la fel” sau, dupa „!”, de ce nu se poate. */
function mro_redirect_pune( string $veche, array $la ): string {
	global $wpdb; $n = mro_adresa_norma( $veche ); $stea = str_ends_with( $n, '*' ); $tabel = $wpdb->prefix . 'mro_redirect';
	if ( '' === $n || '/' === $n ) { return '!Adresa veche nu e scrisă corect: ' . mb_strimwidth( $veche, 0, 80, '…', 'UTF-8' ) . '.'; } if ( '/*' === $n ) { return '!Nu trimite tot site-ul într-un singur loc: Google socotește adresele acelea pierdute.'; }
	if ( ! $stea && mro_adresa_obiect( $n ) ) { return "!$n există în magazin, deci nu are nevoie de redirecționare."; }
	list( $fel, $id, $noua ) = $la; $spre = $fel ? mro_adresa_de_la( $fel, $id ) : ( preg_match( '#^https?://#i', $noua ) ? $noua : mro_adresa_domeniu() . $noua ); $s = mro_adresa_norma( $spre ); $acasa = mro_adresa_gazda( $spre ) === mro_adresa_gazda( home_url() );
	if ( $acasa && ( $s === $n || ( $stea && str_starts_with( "$s/", substr( $n, 0, -1 ) ) ) ) ) { return "!$n ar duce la ea însăși."; }
	if ( ! $fel && $acasa ) { for ( $i = 0, $x = $s; $i < 8 && ( $g = mro_redirect_gaseste( $x ) ); $i++ ) { $x = mro_adresa_norma( mro_redirect_tinta( $g[0], $g[1] ) ); if ( $x === $n ) { return "!$n și $s s-ar trimite una la alta, în cerc."; } if ( $g[0]->fel ) { break; } } }
	$r = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $tabel WHERE amprenta=%s", md5( $n ) ) ); $v = array( 'fel' => $fel, 'obiect' => $id, 'noua' => $noua ); // phpcs:ignore
	if ( $r && $r->fel === $fel && (int) $r->obiect === $id && $r->noua === $noua ) { return 'la fel'; } if ( $r ) { $wpdb->update( $tabel, $v, array( 'id' => $r->id ) ); } else { $wpdb->insert( $tabel, $v + array( 'amprenta' => md5( $n ), 'veche' => $n, 'stea' => (int) $stea, 'creat' => gmdate( 'Y-m-d H:i:s' ) ) ); }
	$wpdb->delete( $wpdb->prefix . 'mro_adrese_lipsa', array( 'amprenta' => md5( $n ) ) ); return $r ? 'schimbat' : 'nou';
}
/** Numele parametrilor din adresele cu numar („route”, „product_id”). Doar cand unul din ele e in adresa ceruta se cauta in tabel pe paginile care exista. */
function mro_redirect_chei(): void {
	global $wpdb; $l = array(); foreach ( $wpdb->get_col( "SELECT veche FROM {$wpdb->prefix}mro_redirect WHERE veche LIKE '%?%'" ) as $v ) { foreach ( explode( '&', explode( '?', $v, 2 )[1] ) as $x ) { $l[ strtok( $x, '=' ) ] = 1; } } update_option( 'mro_redirect_chei', array_map( 'strval', array_keys( $l ) ), true );
}

/** Textul lipit, ca randuri cu doua celule. Merg si liniile „Redirect 301 /a /b” dintr-un .htaccess. */
function mro_redirect_text( string $t ): array {
	$l = array(); foreach ( preg_split( '/\R/u', $t ) as $r ) {
		$r = trim( (string) preg_replace( '/^\s*Redirect(?:Permanent|Match)?\s+(?:30\d\s+|permanent\s+|temp\s+)?/i', '', $r ) ); if ( '' === $r ) { continue; } $c = preg_split( '/\t+|\s*(?:->|=>|→|;)\s*/u', $r, 2 ); if ( 1 === count( $c ) ) { $c = preg_split( '/\s*,\s+|\s+/u', $r, 2 ); } if ( 1 === count( $c ) && preg_match( '#^(\S+?),(/\S*|https?:\S+|[\w.-]+)$#', $r, $m ) ) { $c = array( $m[1], $m[2] ); } $l[] = array_map( fn( $x ) => trim( $x, " \"'," ), $c );
	} return $l;
}
/** Adresele dintr-un sitemap.xml. Null daca fisierul nu e unul. */
function mro_redirect_sitemap( string $f ): ?array {
	$t = (string) file_get_contents( $f, false, null, 0, 60 * MB_IN_BYTES ); if ( str_starts_with( $t, "\x1f\x8b" ) ) { $t = (string) @gzdecode( $t, 60 * MB_IN_BYTES ); } if ( ! preg_match( '/^\s*(?:\xEF\xBB\xBF)?\s*</', substr( $t, 0, 200 ) ) ) { return null; } // phpcs:ignore
	if ( preg_match( '/<(?:\w+:)?sitemapindex/i', substr( $t, 0, 5000 ) ) ) { throw new MRO_Fisier_Gresit( 'Fișierul e doar cuprinsul: înăuntru sunt linkuri către alte sitemapuri. Deschide-le, salvează-le și încarcă-le pe acelea.' ); }
	return preg_match_all( '#<(?:\w+:)?url>\s*(?:<!--.*?-->\s*)?<(?:\w+:)?loc>\s*(?:<!\[CDATA\[)?\s*(.*?)\s*(?:\]\]>)?\s*</#is', $t, $m ) ? array_map( fn( $x ) => array( html_entity_decode( $x, ENT_QUOTES | ENT_XML1, 'UTF-8' ) ), $m[1] ) : null;
}

/** Randurile devin perechi: array( adresa veche, ce s-a scris despre destinatie, numele produsului ). Coloanele se recunosc dupa nume; fara nume, prima adresa din rand e cea veche. */
function mro_redirect_perechi( iterable $randuri ): array {
	$l = array(); $col = null; $nr = 0; $adr = fn( $v ) => is_string( $v ) && (bool) preg_match( '#/|^\?|\.(html?|php|aspx?)\b#i', $v ); $plat = fn( string $v ) => ' ' . trim( (string) preg_replace( '/[^a-z0-9]+/', ' ', strtolower( remove_accents( $v ) ) ) ) . ' ';
	foreach ( $randuri as $r ) {
		$r = array_map( 'mro_foaie_text', $r ); if ( ++$nr > 20000 ) { throw new MRO_Fisier_Gresit( 'Sunt peste 20.000 de rânduri. Împarte lista în mai multe.' ); }
		if ( null === $col && $nr <= 10 && ! array_filter( $r, $adr ) ) {
			$c = array(); foreach ( $r as $i => $v ) { $x = $plat( $v ); $k = preg_match( '/ (vechi|veche|vechea|old|sursa|source|from) /', $x ) ? 'vechi' : ( preg_match( '/ (nou|noua|new|target|tinta|destinatie|destinatia|destination|catre|to) /', $x ) ? 'nou' : ( preg_match( '/ (url|link|linkul|adresa|address|permalink|page|pages|pagina|pagini|loc) /', $x ) ? 'adresa' : mro_foaie_ce( $v ) ) ); if ( $k && ! isset( $c[ $k ] ) ) { $c[ $k ] = $i; } }
			if ( isset( $c['vechi'] ) || isset( $c['adresa'] ) ) { $col = $c; } continue;
		}
		if ( $col ) { $v = $r[ $col['vechi'] ?? $col['adresa'] ] ?? ''; $la = array(); foreach ( array( 'nou', 'cod', 'ean', 'nume' ) as $k ) { if ( isset( $col[ $k ] ) && '' !== trim( $r[ $col[ $k ] ] ?? '' ) ) { $la[] = trim( $r[ $col[ $k ] ] ); } } $nume = isset( $col['nume'] ) ? trim( $r[ $col['nume'] ] ?? '' ) : ''; if ( isset( $col['vechi'], $col['adresa'] ) && ! isset( $col['nou'] ) ) { array_unshift( $la, trim( $r[ $col['adresa'] ] ?? '' ) ); } } else { $i = array_key_first( array_filter( $r, $adr ) ); if ( null === $i ) { continue; } $v = $r[ $i ]; $la = array_slice( array_values( array_filter( array_slice( $r, $i + 1 ), fn( $x ) => '' !== trim( $x ) ) ), 0, 1 ); $nume = ''; }
		if ( '' !== trim( $v ) ) { $l[] = array( trim( $v ), array_values( array_filter( $la, fn( $x ) => '' !== $x ) ), $nume ); }
	}
	if ( ! $l ) { throw new MRO_Fisier_Gresit( 'Nu am găsit adrese în listă. Prima coloană trebuie să aibă adresele vechi, de forma /cana-rosie.html, sau o coloană să se numească „Adresa veche”.' ); } return $l;
}

/** Pune perechile in tabel, cel mult $secunde. Ce nu are destinatie asteapta in lista adreselor lipsa. $f tine socoteala; ce ramane in $l se continua in fundal. */
function mro_redirect_pune_lista( array &$l, array &$f, int $secunde = 20 ): void {
	global $wpdb; $gata = microtime( true ) + $secunde; $f += array( 'nou' => 0, 'schimbat' => 0, 'la fel' => 0, 'merg' => 0, 'asteapta' => 0, 'gresite' => array(), 'negasite' => array(), 'gazde' => array_values( array_unique( array_filter( array_map( fn( $x ) => mro_adresa_gazda( $x[0] ), $l ) ) ) ) ); $acum = gmdate( 'Y-m-d H:i:s' );
	while ( $l && microtime( true ) < $gata ) {
		list( $v, $spre, $nume ) = array_shift( $l ); $n = mro_adresa_norma( $v ); $la = array(); foreach ( $spre as $x ) { $la = mro_redirect_la( $x, $f['gazde'] ); if ( $la ) { break; } }
		if ( ! $la && ! str_ends_with( $n, '*' ) ) { if ( mro_adresa_obiect( $n ) || '/' === $n ) { ++$f['merg']; continue; } $x = mro_redirect_sigur( $n ); $la = $x ? array( $x[0], $x[1], '' ) : array(); }
		if ( $la ) { $x = mro_redirect_pune( $v, $la ); if ( str_starts_with( $x, '!' ) ) { if ( ! $spre && str_contains( $x, 'există' ) ) { ++$f['merg']; } else { $f['gresite'][] = substr( $x, 1 ); } } else { ++$f[ $x ]; } continue; }
		if ( '' === $n || str_ends_with( $n, '*' ) ) { $f['gresite'][] = "Pentru $v nu am găsit destinația."; continue; } if ( $spre ) { $f['negasite'][] = $spre[0]; }
		if ( $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}mro_redirect WHERE amprenta=%s", md5( $n ) ) ) ) { ++$f['la fel']; continue; } ++$f['asteapta']; // are deja o destinatie, aleasa de tine
		$wpdb->query( $wpdb->prepare( "INSERT INTO {$wpdb->prefix}mro_adrese_lipsa (amprenta,adresa,nume,lista,vizite,prima,ultima) VALUES (%s,%s,%s,1,0,%s,%s) ON DUPLICATE KEY UPDATE lista=1, nume=VALUES(nume)", md5( $n ), $n, mb_substr( $nume, 0, 190 ), $acum, $acum ) );
	}
	mro_redirect_chei();
}
function mro_redirect_pe_scurt( array $f, int $rest = 0 ): string {
	$x = array_filter( array( $f['nou'] ? ( 1 === $f['nou'] ? 'Am pus o adresă.' : 'Am pus ' . mro_cate( $f['nou'], '', 'adrese' ) . '.' ) : '', $f['schimbat'] ? ( 1 === $f['schimbat'] ? 'Una duce acum în alt loc.' : mro_cate( $f['schimbat'], '', 'adrese' ) . ' duc acum în alt loc.' ) : '', $f['la fel'] ? ( 1 === $f['la fel'] ? 'Una era deja în listă.' : mro_cate( $f['la fel'], '', 'adrese' ) . ' erau deja în listă.' ) : '', $f['merg'] ? ( 1 === $f['merg'] ? 'Una există și în magazinul nou, deci merge.' : mro_cate( $f['merg'], '', 'adrese' ) . ' există și în magazinul nou, deci merg.' ) : '', $f['asteapta'] ? ( 1 === $f['asteapta'] ? 'La una alegi tu unde duce, mai jos.' : 'La ' . mro_cate( $f['asteapta'], '', 'adrese' ) . ' alegi tu unde duc, mai jos.' ) : '' ) );
	$g = array_unique( $f['negasite'] ); if ( $g ) { $x[] = 'Nu sunt în magazin: ' . implode( ', ', array_slice( $g, 0, 6 ) ) . ( count( $g ) > 6 ? ' și încă ' . ( count( $g ) - 6 ) : '' ) . '.'; } if ( $rest ) { $x[] = mro_cate( $rest, 'adresă se pune', 'adrese se pun' ) . ' singure în câteva minute.'; }
	return implode( ' ', array_merge( $x, array_slice( $f['gresite'], 0, 5 ), count( $f['gresite'] ) > 5 ? array( 'Și încă ' . ( count( $f['gresite'] ) - 5 ) . ' la fel.' ) : array() ) );
}
/** Continua in fundal o lista lunga. */
function mro_redirect_continua(): void {
	$x = get_option( 'mro_redirect_rest' ); if ( ! is_array( $x ) || ! mro_zavor( 'mro_redirect_lucru', 120 ) ) { return; } list( $l, $f ) = $x; mro_redirect_pune_lista( $l, $f, 20 );
	if ( $l ) { update_option( 'mro_redirect_rest', array( $l, $f ), false ); as_schedule_single_action( time() + 5, 'mro_redirect_continua', array(), 'magazin-ro' ); } else { delete_option( 'mro_redirect_rest' ); } mro_descuie( 'mro_redirect_lucru' );
}
