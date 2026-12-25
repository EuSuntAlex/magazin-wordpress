<?php
/** Adresele vechi: cum se scriu toate la fel, ce pagina din magazin au in spate, unde trimit. */
defined( 'ABSPATH' ) || exit;
if ( function_exists( 'mro_adresa_norma' ) ) { return; }

/** Ce e dupa „?”, ca perechi cheie=valoare, in ordine alfabetica. Parametrii de reclama nu tin de adresa. */
function mro_adresa_perechi( string $q ): array {
	$l = array(); foreach ( explode( '&', str_replace( '&amp;', '&', $q ) ) as $x ) { list( $k, $v ) = array_pad( explode( '=', $x, 2 ), 2, '' ); $k = mb_strtolower( trim( urldecode( $k ) ) ); if ( '' !== $k && ! mro_adresa_reclama( $k ) ) { $l[] = "$k=" . str_replace( '&', '%26', mb_strtolower( trim( urldecode( $v ) ) ) ); } }
	$l = array_values( array_unique( $l ) ); sort( $l ); return $l;
}
function mro_adresa_reclama( string $k ): bool { return 1 === preg_match( '/^(utm_|mc_|_ga|_gl|gad_|hsa_|pk_|mtm_)|^(gclid|gclsrc|dclid|gbraid|wbraid|fbclid|ttclid|msclkid|srsltid|yclid|igshid|twclid|epik)$/i', $k ); }

/** O adresa, scrisa intr-un singur fel: fara domeniu, fara bara la coada, cu litere mici si diacriticele la vedere. „https://www.x.ro/C%C4%83ni/?utm_source=y” e „/căni”. */
function mro_adresa_norma( string $u ): string {
	$u = trim( (string) preg_replace( '/[\x00-\x1F\x7F]+|#.*$/s', '', $u ) ); if ( '' === $u ) { return ''; }
	if ( preg_match( '#^(?:[a-z][a-z0-9+.-]*:)?//[^/?]*(.*)$#is', $u, $m ) ) { $u = $m[1]; } elseif ( preg_match( '#^(?:[a-z0-9-]+\.)+([a-z]{2,})(?::\d+)?(?=[/?]|$)(.*)$#is', $u, $m ) && ! preg_match( '/^(html?|php\d?|aspx?|jsp|cfm|xml|pdf|jpe?g|png|gif|webp|txt|csv)$/i', $m[1] ) ) { $u = $m[2]; }
	list( $c, $q ) = array_pad( explode( '?', $u, 2 ), 2, '' ); $c = rawurldecode( $c ); if ( ! mb_check_encoding( $c, 'UTF-8' ) ) { $c = mb_convert_encoding( $c, 'UTF-8', 'ISO-8859-2' ); }
	$c = '/' . trim( (string) preg_replace( '#[\\\\/]+#', '/', str_replace( '?', '%3F', $c ) ), '/ ' ); $c = mb_strtolower( (string) preg_replace( '#/index\.(php|html?)$#i', '', $c ) ) ?: '/';
	$l = mro_adresa_perechi( $q ); return mb_substr( $c . ( $l ? '?' . implode( '&', $l ) : '' ), 0, 500 );
}
/** Domeniul magazinului, cu http(s) si, unde e cazul, cu portul. */
function mro_adresa_domeniu(): string { return (string) preg_replace( '#^(https?://[^/]+).*$#i', '$1', home_url( '/' ) ); }
function mro_adresa_gazda( string $u ): string { return (string) preg_replace( '/^www\./', '', strtolower( (string) wp_parse_url( str_starts_with( $u, '//' ) ? "https:$u" : $u, PHP_URL_HOST ) ) ); }

/** Pagina din magazin cu adresa asta: array( 'p', ID ) la produse, pagini si articole, array( 't', ID ) la categorii; gol daca nu e niciuna. */
function mro_adresa_obiect( string $norma ): array {
	global $wpdb; $e = fn( $l ) => is_string( $l ) && '' !== $l && mro_adresa_norma( $l ) === $norma; if ( str_contains( $norma, '?' ) ) { return array(); } if ( $e( home_url( '/' ) ) ) { return array_filter( array( 'p', (int) get_option( 'page_on_front' ) ) ) + array( 'p', 0 ); }
	$s = sanitize_title( substr( $norma, strrpos( $norma, '/' ) + 1 ) ); if ( '' === $s ) { return array(); } $tip = array_diff( get_post_types( array( 'public' => true ) ), array( 'attachment' ) ); $loc = implode( ',', array_fill( 0, count( $tip ), '%s' ) );
	foreach ( $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_name=%s AND post_status='publish' AND post_type IN ($loc) LIMIT 20", $s, ...array_values( $tip ) ) ) as $i ) { if ( $e( get_permalink( (int) $i ) ) ) { return array( 'p', (int) $i ); } } // phpcs:ignore
	foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT t.term_id, x.taxonomy FROM {$wpdb->terms} t JOIN {$wpdb->term_taxonomy} x ON x.term_id=t.term_id WHERE t.slug=%s LIMIT 20", $s ) ) as $t ) { if ( is_taxonomy_viewable( $t->taxonomy ) && $e( get_term_link( (int) $t->term_id, $t->taxonomy ) ) ) { return array( 't', (int) $t->term_id ); } }
	return array();
}
/** Adresa de acum a unei pagini. Gol daca nu se mai vede in magazin. */
function mro_adresa_de_la( string $fel, int $id ): string {
	if ( 't' === $fel ) { $t = get_term( $id ); $l = $t instanceof WP_Term && is_taxonomy_viewable( $t->taxonomy ) ? get_term_link( $t ) : ''; return is_string( $l ) ? $l : ''; }
	if ( ! $id ) { return home_url( '/' ); } $p = get_post( $id ); if ( ! $p ) { return ''; } if ( 'product_variation' !== $p->post_type ) { return 'publish' === $p->post_status ? (string) get_permalink( $p ) : ''; }
	return 'publish' === get_post_status( $p->post_parent ) ? (string) get_permalink( 'publish' === $p->post_status ? $p->ID : $p->post_parent ) : '';
}

/** Unde duce acum un rand din tabel; gol cand pagina lui nu mai e in magazin. $rest: ce era in locul stelei. */
function mro_redirect_tinta( object $r, string $rest = '' ): string {
	if ( $r->fel ) { return mro_adresa_de_la( $r->fel, (int) $r->obiect ); } $n = $r->noua;
	if ( str_ends_with( $n, '*' ) ) { $n = substr( $n, 0, -1 ) . implode( '/', array_map( 'rawurlencode', explode( '/', $rest ) ) ); $n = preg_match( '/\.\w{2,5}$/', $n ) ? $n : user_trailingslashit( $n ); }
	return preg_match( '#^https?://#i', $n ) ? $n : mro_adresa_domeniu() . '/' . ltrim( $n, '/' );
}
/** Randul care se potriveste cu o adresa si ce era in locul stelei: intai cel scris intocmai, apoi steaua cea mai lunga. $cu_numar: doar cele cu ceva dupa „?”. */
function mro_redirect_gaseste( string $norma, bool $cu_numar = false ): array {
	global $wpdb; $t = $wpdb->prefix . 'mro_redirect'; list( $c, $q ) = array_pad( explode( '?', $norma, 2 ), 2, '' );
	$l = array(); foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $t WHERE amprenta IN (%s,%s)", md5( $norma ), md5( $c ) ) ) as $r ) { $l[ $r->amprenta ] = $r; } if ( isset( $l[ md5( $norma ) ] ) ) { return array( $l[ md5( $norma ) ], '' ); } // phpcs:ignore
	if ( '' !== $q ) {
		// Magazinele vechi mai pun in adresa si categoria, si pagina de lista: ajunge ca perechile din rand sa fie printre cele cerute. Se cauta deci si dupa cate una, doua sau trei din ele.
		$are = array_slice( explode( '&', $q ), 0, 8 ); $am = array(); $n = count( $are ); $pune = function ( ...$i ) use ( &$am, $are, $c ) { $am[ md5( "$c?" . implode( '&', array_map( fn( $k ) => $are[ $k ], $i ) ) ) ] = count( $i ); };
		for ( $i = 0; $i < $n; $i++ ) { $pune( $i ); for ( $j = $i + 1; $j < $n; $j++ ) { $pune( $i, $j ); for ( $k = $j + 1; $k < $n; $k++ ) { $pune( $i, $j, $k ); } } }
		$bun = null; foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $t WHERE amprenta IN (" . implode( ',', array_fill( 0, count( $am ), '%s' ) ) . ')', ...array_keys( $am ) ) ) as $r ) { if ( ! $bun || $am[ $r->amprenta ] > $am[ $bun->amprenta ] ) { $bun = $r; } } // phpcs:ignore
		if ( $bun ) { return array( $bun, '' ); }
	}
	if ( $cu_numar ) { return array(); } if ( isset( $l[ md5( $c ) ] ) ) { return array( $l[ md5( $c ) ], '' ); }
	foreach ( $wpdb->get_results( "SELECT * FROM $t WHERE stea=1 ORDER BY CHAR_LENGTH(veche) DESC LIMIT 500" ) as $r ) { $p = substr( $r->veche, 0, -1 ); $x = str_ends_with( $p, '/' ) ? "$c/" : $c; if ( str_starts_with( $x, $p ) ) { return array( $r, trim( substr( $x, strlen( $p ) ), '/' ) ); } } // phpcs:ignore
	return array();
}
/** Adresa la care ajunge vizitatorul, direct la capat cand sunt mai multe una dupa alta. $id: randul folosit. */
function mro_redirect_spre( string $norma, bool $cu_numar = false, int &$id = 0 ): string {
	$trecut = array( $norma => 1 ); $u = '';
	for ( $i = 0; $i < 8; $i++ ) {
		$g = mro_redirect_gaseste( $norma, $cu_numar && ! $i ); if ( ! $g ) { return $u; } $n = mro_redirect_tinta( $g[0], $g[1] ); if ( '' === $n ) { return ''; } $u = $n; if ( ! $i ) { $id = (int) $g[0]->id; }
		if ( $g[0]->fel || mro_adresa_gazda( $u ) !== mro_adresa_gazda( home_url() ) ) { return $u; } $norma = mro_adresa_norma( $u ); if ( isset( $trecut[ $norma ] ) ) { return ''; } $trecut[ $norma ] = 1;
	}
	return '';
}

/** Numele din adresa, intai cel intreg: „/produse/123-cana-rosie-p45.html” da „123-cana-rosie-p45”, „cana-rosie-p45”, „123-cana-rosie”, „cana-rosie”. */
function mro_adresa_nume( string $norma ): array {
	$c = explode( '?', $norma )[0]; $s = sanitize_title( str_replace( '_', '-', (string) preg_replace( '/\.(html?|php|aspx?|jsp|cfm)$/', '', substr( $c, strrpos( $c, '/' ) + 1 ) ) ) );
	$f = (string) preg_replace( '/^\d+-/', '', $s ); $x = '/-(?:(?:p|pid|id|pd|prod|product|produs|c|cat|i)-?\d+|\d{3,})$/'; return array_values( array_unique( array_filter( array( $s, $f, (string) preg_replace( $x, '', $s ), (string) preg_replace( $x, '', $f ) ), fn( $v ) => strlen( $v ) > 1 && ! ctype_digit( $v ) ) ) );
}
/** Pagina care are exact numele din adresa veche: produs, categorie, pagina, articol sau codul unui produs. */
function mro_redirect_sigur( string $norma ): array {
	global $wpdb; $c = explode( '?', $norma )[0]; $wc = array( 'shop' => 'shop', 'cart' => 'cart', 'checkout' => 'checkout', 'my-account' => 'myaccount' )[ trim( $c, '/' ) ] ?? ''; if ( $wc && wc_get_page_id( $wc ) > 0 ) { return array( 'p', wc_get_page_id( $wc ) ); } // WooCommerce in engleza
	$cat = (bool) preg_match( '#/(product-category|product_cat|categor|collections?/|colect|catalog/|c/|cat/|brand|marca|marci|tag)#', $c ); // „/categorii/cani” e categoria, chiar daca exista si un produs cu numele asta
	foreach ( mro_adresa_nume( $norma ) as $s ) {
		$p = (int) $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_name=%s AND post_status='publish' AND post_type IN ('product','page','post') ORDER BY FIELD(post_type,'product','page','post') LIMIT 1", $s ) );
		$t = (int) $wpdb->get_var( $wpdb->prepare( "SELECT t.term_id FROM {$wpdb->terms} t JOIN {$wpdb->term_taxonomy} x ON x.term_id=t.term_id WHERE t.slug=%s AND x.taxonomy IN ('product_cat','product_brand','product_tag','category') ORDER BY FIELD(x.taxonomy,'product_cat','product_brand','product_tag','category') LIMIT 1", $s ) );
		if ( $p && ! ( $cat && $t ) ) { return array( 'p', $p ); } if ( $t ) { return array( 't', $t ); }
	}
	$cod = (string) preg_replace( '/\.\w+$/', '', substr( $c, strrpos( $c, '/' ) + 1 ) ); $p = strlen( $cod ) > 2 ? wc_get_product_id_by_sku( $cod ) : 0; return $p && mro_adresa_de_la( 'p', $p ) ? array( 'p', $p ) : array();
}
/** Unde ar putea duce o adresa: array( pagina sigura sau gol, alte propuneri ). $nume: numele produsului, cand se stie din fisier. */
function mro_redirect_propune( string $norma, string $nume = '' ): array {
	global $wpdb; $sigur = mro_redirect_sigur( $norma ); if ( $sigur ) { return array( $sigur, array() ); } $c = explode( '?', $norma )[0]; $n = mro_adresa_nume( $norma ); $l = array();
	// Un produs scos din magazin: categoria lui.
	foreach ( $n as $s ) { $i = (int) $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type='product' AND post_status<>'publish' AND post_name IN (%s,%s) LIMIT 1", $s, "{$s}__trashed" ) ); if ( $i ) { foreach ( wc_get_product_term_ids( $i, 'product_cat' ) as $t ) { $l[] = array( 't', (int) $t ); } break; } }
	$cuv = $nume ?: str_replace( '-', ' ', $n ? end( $n ) : '' ); if ( '' !== $cuv ) { $ids = function_exists( 'mro_cauta' ) && mro_activ( 'cautare-live' ) ? mro_cauta( $cuv, 3 )['ids'] : WC_Data_Store::load( 'product' )->search_products( $cuv, '', false, false, 3 ); foreach ( array_filter( array_map( 'absint', $ids ) ) as $i ) { if ( 'product' === get_post_type( $i ) ) { $l[] = array( 'p', $i ); } } }
	$sus = explode( '/', trim( $c, '/' ) ); $t = count( $sus ) > 1 ? get_term_by( 'slug', sanitize_title( $sus[ count( $sus ) - 2 ] ), 'product_cat' ) : null; if ( $t ) { $l[] = array( 't', $t->term_id ); }
	$l = array_filter( $l, fn( $x ) => '' !== mro_adresa_de_la( ...$x ) ); return array( array(), array_slice( array_values( array_unique( $l, SORT_REGULAR ) ), 0, 4 ) );
}
function mro_redirect_numele( string $fel, int $id ): string { $t = 't' === $fel ? get_term( $id ) : null; return html_entity_decode( $t instanceof WP_Term ? $t->name : ( $id ? get_the_title( $id ) : 'Prima pagină' ), ENT_QUOTES, 'UTF-8' ); }

/** Adresa ceruta, atat cat se tine minte din ea. Gol pentru poze lipsa, pentru robotii care cauta gauri si pentru ce ar putea fi al unui om. */
function mro_lipsa_curata( string $u ): string {
	list( $c, $q ) = array_pad( explode( '?', mro_adresa_norma( $u ), 2 ), 2, '' ); // din ce e dupa „?” ramane doar numarul produsului sau al categoriei
	$l = array_filter( explode( '&', $q ), fn( $x ) => preg_match( '/^(route|product_id|products_id|id_product|id_category|category_id|cpath|path|controller|prod|prod_id|id_prod|produs|id_produs|cat|cat_id|id_cat|id|p|page_id|pid|cid|item)=[\w.\/-]{1,60}$/', $x ) );
	if ( mb_strlen( $c ) > 190 || preg_match( '#[@<>"\'`{}|^\[\]\\\\$();*]|\.\.|/\.|^/(wp-|cgi-bin|vendor/|xmlrpc|cdn-cgi)|/wp-(content|includes|admin|json|login)|/(feed|amp|embed|trackback|page/\d+|comment-page-\d+)$|phpmyadmin|autodiscover|(?=[a-z0-9]{24})(?=[a-z]*\d)[a-z0-9]{24}#', $c ) ) { return ''; }
	if ( preg_match( '/\.([a-z][a-z0-9]{1,4})$/', $c, $m ) && ! in_array( $m[1], array( 'html', 'htm', 'pdf' ), true ) && ! ( $l && in_array( $m[1], array( 'php', 'asp', 'aspx', 'jsp', 'cfm' ), true ) ) ) { return ''; }
	return '/' === $c && ! $l ? '' : $c . ( $l ? '?' . implode( '&', $l ) : '' );
}
/** Noteaza ca adresa ceruta nu exista. Ramane adresa, de cate ori si pagina de pe care s-a venit; nimic despre vizitator. */
function mro_lipsa_noteaza( string $u ): void {
	global $wpdb; $a = mro_lipsa_curata( $u ); $ua = (string) ( $_SERVER['HTTP_USER_AGENT'] ?? '' ); // phpcs:ignore
	if ( '' === $a || '' === $ua || ( preg_match( '#bot|crawl|spider|slurp|curl|wget|python|scrapy|java/|go-http|headless|monitor|uptime|preview|externalhit|scan#i', $ua ) && ! preg_match( '/googlebot|adsbot-google|bingbot|applebot/i', $ua ) ) || mro_prea_des( 'lipsa', 60, HOUR_IN_SECONDS ) ) { return; }
	$d = wp_parse_url( (string) ( $_SERVER['HTTP_REFERER'] ?? '' ) ); $de = empty( $d['host'] ) || ! in_array( $d['scheme'] ?? '', array( 'http', 'https' ), true ) ? '' : mb_substr( sanitize_text_field( preg_replace( '/^www\./', '', $d['host'] ) . rtrim( rawurldecode( $d['path'] ?? '' ), '/' ) ), 0, 190 ); if ( str_contains( $de, '@' ) ) { $de = ''; } // phpcs:ignore
	$t = $wpdb->prefix . 'mro_adrese_lipsa'; $acum = gmdate( 'Y-m-d H:i:s' ); $n = $wpdb->query( $wpdb->prepare( "INSERT INTO $t (amprenta,adresa,de_la,vizite,prima,ultima) VALUES (%s,%s,%s,1,%s,%s) ON DUPLICATE KEY UPDATE vizite=vizite+1, ultima=VALUES(ultima), de_la=IF(VALUES(de_la)='',de_la,VALUES(de_la))", md5( $a ), $a, $de, $acum, $acum ) ); // phpcs:ignore
	// Un rand nou peste 500: pleaca cele cautate de putine ori, incepand cu cele mai vechi. Cele puse de tine dintr-o lista raman.
	if ( 1 === $n && ( $peste = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $t WHERE lista=0" ) - 500 ) > 0 ) { $wpdb->query( $wpdb->prepare( "DELETE FROM $t WHERE lista=0 AND amprenta<>%s ORDER BY vizite, ultima LIMIT %d", md5( $a ), $peste ) ); } // phpcs:ignore
}
