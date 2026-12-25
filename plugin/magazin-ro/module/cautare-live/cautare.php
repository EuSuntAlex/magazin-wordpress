<?php
/**
 * Cautarea in produse. Fiecare produs are un rand cu cuvintele lui, fara diacritice, plus radacina fiecarui cuvant (scrisa cu ~ in fata),
 * ca „farfurii” sa gaseasca „Farfurie întinsă” si „rosie” sa gaseasca „Roșu ardei”.
 * Randurile se refac singure: la salvare, randul produsului se sterge, iar urmatoarea cautare il scrie din nou.
 * In celelalte limbi ale magazinului, cuvintele traduse au codul limbii in fata („en.plate”), ca o cautare in romana sa nu dea peste ele.
 */
defined( 'ABSPATH' ) || exit;

/** Cuvintele unui text: litere mici, fara diacritice; „350ml” devine „350 ml”. Chirilicele se scriu cu litere latine. */
function mro_cuvinte( string $t ): array {
	static $chi = null; $chi ??= array_combine( preg_split( '//u', 'абвгдежзийклмнопрстуфхцчшщъыьэюяёіїєґ', -1, PREG_SPLIT_NO_EMPTY ), array( 'a', 'b', 'v', 'g', 'd', 'e', 'zh', 'z', 'i', 'i', 'k', 'l', 'm', 'n', 'o', 'p', 'r', 's', 't', 'u', 'f', 'h', 'ts', 'ch', 'sh', 'sht', 'a', 'y', '', 'e', 'yu', 'ya', 'e', 'i', 'i', 'e', 'g' ) );
	$t = wp_strip_all_tags( str_replace( '<', ' <', html_entity_decode( $t, ENT_QUOTES, 'UTF-8' ) ) ); if ( preg_match( '/\p{Cyrillic}/u', $t ) ) { $t = strtr( mb_strtolower( $t ), $chi ); }
	$t = strtolower( remove_accents( $t, 'ro_RO' ) ); // aceeasi scriere in orice limba ar fi pagina: in germana, WordPress face din „ü” un „ue”
	return preg_split( '/[^a-z0-9]+/', preg_replace( '/\b(\d+)([a-z]+)\b/', '$1 $2', $t ), -1, PREG_SPLIT_NO_EMPTY ) ?: array();
}

/** Radacina unui cuvant fara diacritice: taie pluralul si articolul, apoi aduce la o singura forma sunetele care se schimba (ceașcă–cești, covor–covoare, verde–verzi). In engleza, doar pluralul. */
function mro_radacina( string $c, string $l = 'ro' ): string {
	if ( 'ro' !== $l ) { return 'en' === $l && strlen( $c ) > 3 && ! preg_match( '/\d/', $c ) ? preg_replace( array( '/ies$/', '/(ch|sh|ss|x|z)es$/', '/([^su])s$/' ), array( 'y', '$1', '$1' ), $c ) : $c; }
	static $alte = array( 'mese' => 'masa', 'mesele' => 'masa', 'meselor' => 'masa', 'masura' => 'masurat', 'masuri' => 'masurat', 'fete' => 'fata', 'fetele' => 'fata', 'stele' => 'stea', 'sepci' => 'sapca', 'sepcile' => 'sapca', 'oua' => 'ou', 'ouale' => 'ou', 'pijamale' => 'pijama', 'pijamalele' => 'pijama' );
	static $sufixe = array( 'urilor', 'iilor', 'urile', 'eaua', 'elor', 'ilor', 'ului', 'iile', 'uri', 'ura', 'ure', 'ele', 'ile', 'iei', 'iul', 'ul', 'el', 'il', 'ea', 'ia', 'ie', 'ii', 'iu', 'a', 'e', 'i', 'u' );
	$c = $alte[ $c ] ?? $c;
	for ( $i = 0; $i < 2 && ! preg_match( '/\d/', $c ); $i++ ) {
		foreach ( $sufixe as $s ) {
			if ( str_ends_with( $c, $s ) && strlen( $c ) - strlen( $s ) > 2 ) {
				$c = substr( $c, 0, -strlen( $s ) );
				break;
			}
		}
	}
	return preg_replace( array( '/oa(?=[^aeiou]+$)/', '/ea(?=[^aeiou]+$)/', '/st$/', '/z$/' ), array( 'o', 'e', 'sc', 'd' ), $c );
}

/** Textul unei coloane din index: cuvintele, apoi radacinile, fiecare intre spatii. */
function mro_index_text( string $t, string $l = 'ro' ): string {
	$c = array_slice( array_unique( mro_cuvinte( $t ) ), 0, 600 ); $s = 'ro' === $l ? '' : "$l.";
	return $c ? ' ' . implode( ' ', array_unique( array_merge( array_map( fn( $x ) => $s . $x, $c ), array_map( fn( $x ) => "~$s" . mro_radacina( $x, $l ), $c ) ) ) ) . ' ' : '';
}

/** Codul fara liniute si spatii, ca „vsf alb”, „VSF-ALB” si „vsfalb” sa fie acelasi lucru. */
function mro_index_cod( string $t ): string {
	return preg_replace( '/[^a-z0-9]/', '', strtolower( remove_accents( $t ) ) );
}

function mro_index_taxonomii(): array {
	return array_filter( array_merge( array( 'product_cat', 'product_tag', 'product_brand' ), wc_get_attribute_taxonomy_names() ), 'taxonomy_exists' );
}

function mro_index_scrie( array $ids ): void {
	global $wpdb;
	_prime_post_caches( $ids );
	foreach ( $ids as $id ) {
		$p = wc_get_product( $id );
		if ( ! $p ) {
			continue;
		}
		$cod = array(); $grup = array();
		foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT l.sku, l.global_unique_id FROM {$wpdb->prefix}wc_product_meta_lookup l JOIN {$wpdb->posts} s ON s.ID = l.product_id WHERE s.ID = %d OR ( s.post_parent = %d AND s.post_type = 'product_variation' AND s.post_status = 'publish' )", $id, $id ), ARRAY_N ) as $r ) {
			$cod = array_merge( $cod, array_map( 'mro_index_cod', array_filter( $r ) ) );
		}
		foreach ( $p->get_attributes() as $a ) {
			if ( $a instanceof WC_Product_Attribute && ! $a->is_taxonomy() && ( $a->get_visible() || $a->get_variation() ) ) {
				$grup = array_merge( $grup, $a->get_options() );
			}
		}
		foreach ( wp_get_object_terms( $id, mro_index_taxonomii() ) ?: array() as $x ) {
			$grup[] = $x->name;
			foreach ( is_taxonomy_hierarchical( $x->taxonomy ) ? get_ancestors( $x->term_id, $x->taxonomy, 'taxonomy' ) : array() as $s ) {
				$grup[] = get_term( $s )->name ?? '';
			}
		}
		$nume = $p->get_name(); $rest = array( $p->get_short_description(), strip_shortcodes( $p->get_description() ) );
		$rand = array( 'nume' => mro_index_text( $nume ), 'grup' => mro_index_text( implode( ' ', $grup ) ), 'rest' => mro_index_text( implode( ' ', $rest ) ) );
		// Ce nu e tradus se gaseste, in orice limba, dupa cuvintele romanesti.
		foreach ( mro_limbi_straine() as $l ) {
			$x = array( 'nume' => array( $nume, mro_tradu( $nume, $l ) ), 'grup' => array( implode( ' ', $grup ), implode( ' ', mro_tradu_lista( $grup, $l ) ) ), 'rest' => array( implode( ' ', $rest ), implode( ' ', array_map( fn( $h ) => mro_tradu_html( $h, $l ), $rest ) ) ) );
			foreach ( $x as $k => list( $ro, $trad ) ) {
				$rand[ $k ] .= $ro === $trad ? '' : mro_index_text( $trad, $l );
			}
		}
		$wpdb->replace( $wpdb->prefix . 'mro_index', array( 'produs' => $id, 'coduri' => $cod ? ' ' . implode( ' ', array_unique( $cod ) ) . ' ' : '', 'modificat' => get_post_field( 'post_modified_gmt', $id, 'raw' ) ) + $rand );
	}
}

/** Scrie cel mult $cate randuri lipsa sau vechi. Intoarce cate au mai ramas (macar 1), 0 daca e gata, -1 daca tabelul nu exista. */
function mro_index_umple( int $cate ): int {
	global $wpdb;
	$arata = $wpdb->hide_errors();
	$l     = $wpdb->get_col( $wpdb->prepare( "SELECT s.ID FROM {$wpdb->posts} s LEFT JOIN {$wpdb->prefix}mro_index i ON i.produs = s.ID WHERE s.post_type = 'product' AND s.post_status = 'publish' AND ( i.produs IS NULL OR i.modificat <> s.post_modified_gmt ) ORDER BY s.ID LIMIT %d", $cate + 1 ) );
	$arata && $wpdb->show_errors();
	if ( $wpdb->last_error ) {
		return -1;
	}
	mro_index_scrie( array_map( 'absint', array_slice( $l, 0, $cate ) ) );
	return max( 0, count( $l ) - $cate );
}

/** Umple indexul cat timp are; restul il continua in fundal, prin Action Scheduler. */
function mro_index_tot( int $secunde = 20 ): void {
	for ( $t = time(); ( $r = mro_index_umple( 100 ) ) > 0 && time() - $t < $secunde; );
	if ( $r > 0 && ! as_has_scheduled_action( 'mro_index_tot' ) ) {
		as_enqueue_async_action( 'mro_index_tot' );
	}
}

/** Sterge randurile produselor schimbate. */
function mro_index_uita( array $ids ): void {
	global $wpdb;
	foreach ( array_chunk( array_filter( array_map( 'absint', $ids ) ), 500 ) as $l ) {
		$wpdb->query( "DELETE FROM {$wpdb->prefix}mro_index WHERE produs IN (" . implode( ',', $l ) . ')' ); // phpcs:ignore
	}
	delete_transient( 'mro_index_ok' );
	delete_transient( 'mro_index_cuvinte' );
}

/** Cuvintele din numele produselor, din categorii si din atribute, asa cum le vede clientul in limba lui: array( 'vaza' => array( 'vază', 4 ) ). */
function mro_index_vocabular(): array {
	global $wpdb;
	$toate = (array) ( get_transient( 'mro_index_cuvinte' ) ?: array() ); $l = mro_limba();
	if ( isset( $toate[ $l ] ) ) {
		return $toate[ $l ];
	}
	$v = array();
	foreach ( mro_tradu_lista( array_merge( $wpdb->get_col( "SELECT post_title FROM {$wpdb->posts} WHERE post_type = 'product' AND post_status = 'publish'" ), get_terms( array( 'taxonomy' => mro_index_taxonomii(), 'fields' => 'names' ) ) ) ) as $t ) {
		foreach ( preg_split( '/[^\p{L}\p{N}]+/u', mb_strtolower( html_entity_decode( $t, ENT_QUOTES, 'UTF-8' ) ), -1, PREG_SPLIT_NO_EMPTY ) ?: array() as $c ) {
			$n = implode( '', mro_cuvinte( $c ) );
			if ( strlen( $n ) > 3 ) {
				$v[ $n ] = array( $v[ $n ][0] ?? $c, ( $v[ $n ][1] ?? 0 ) + 1 );
			}
		}
	}
	set_transient( 'mro_index_cuvinte', array( $l => $v ) + $toate, DAY_IN_SECONDS );
	return $v;
}

/** Cate greseli de scriere sunt intre doua cuvinte. Doua litere inversate sunt o singura greseala. */
function mro_greseli( string $a, string $b ): int {
	$n = levenshtein( $a, $b );
	if ( 2 === $n && strlen( $a ) === strlen( $b ) ) {
		$i = strspn( $a ^ $b, "\0" );
		if ( substr( $a, 0, $i ) . strrev( substr( $a, $i, 2 ) ) . substr( $a, $i + 2 ) === $b ) {
			return 1;
		}
	}
	return $n;
}

/** Cel mai apropiat cuvant din magazin, cu diacritice, sau ''. La patru litere nu schimba o litera cu alta: „casa” nu e „cana” scris gresit. */
function mro_cuvant_apropiat( string $c ): string {
	$n = strlen( $c ); $bun = ''; $loc = array( $n < 8 ? 1 : 2, 0 );
	foreach ( $n > 3 && ! preg_match( '/\d/', $c ) ? mro_index_vocabular() : array() as $v => $x ) {
		$v = (string) $v;
		if ( abs( strlen( $v ) - $n ) > 2 || ( 4 === $n && 4 === strlen( $v ) && 1 === levenshtein( $c, $v ) ) ) {
			continue;
		}
		$g = mro_greseli( $c, $v );
		if ( $g < $loc[0] || ( $g === $loc[0] && $x[1] > $loc[1] ) ) {
			$loc = array( $g, $x[1] ); $bun = $x[0];
		}
	}
	return $bun;
}

/**
 * Produsele care contin cuvintele, cele mai potrivite intai. Fiecare cuvant primeste puncte dupa locul in care se afla:
 * peste 100 cand e cuvantul intreg (la orice numar), sub 100 cand e doar inceputul altui cuvant, si cateva in plus cand numele produsului incepe cu el.
 */
function mro_index_cauta( array $cuv, int $n, bool $toate = true ): array {
	global $wpdb;
	$p = array(); $cate = array(); $are = array(); $l = mro_limba();
	foreach ( array_values( $cuv ) as $i => $c ) { // $c si radacinile au doar litere si cifre
		$la = array( array( '', $c, mro_radacina( $c ) ) ); if ( 'ro' !== $l ) { $la[] = array( "$l.", "$l.$c", "$l." . mro_radacina( $c, $l ) ); } // in alta limba, si cuvintele ei, si cele romanesti
		$sau = fn( $f ) => '( ' . implode( ' OR ', array_map( $f, $la ) ) . ' )'; $r = fn( $x ) => $sau( fn( $y ) => "i.$x LIKE '% ~$y[2] %'" ); $b = fn( $x ) => $sau( fn( $y ) => "i.$x LIKE '% $y[1]%'" );
		$intai = fn( $n ) => $sau( fn( $y ) => "i.nume LIKE '" . ( $y[0] ? '%  ' : ' ' ) . "$y[$n]%'" ); // numele tradus incepe dupa doua spatii
		$p[] = "CASE WHEN {$r( 'nume' )} THEN 140 + 5 * {$intai( 2 )} WHEN i.coduri LIKE '% $c %' THEN 130 WHEN {$r( 'grup' )} THEN 115 WHEN {$r( 'rest' )} THEN 103 WHEN {$b( 'nume' )} THEN 40 + 5 * {$intai( 1 )} WHEN " . ( strlen( $c ) > 2 ? "i.coduri LIKE '% $c%'" : '0' ) . " THEN 30 WHEN {$b( 'grup' )} THEN 15 WHEN {$b( 'rest' )} THEN 3 ELSE 0 END AS p$i";
		$are[] = '( ' . implode( ' OR ', array_map( fn( $x ) => "{$r( $x )} OR {$b( $x )}", array( 'nume', 'grup', 'rest' ) ) ) . " OR i.coduri LIKE '% $c%' )";
		$cate[] = $toate ? "( p$i > 0 )" : "( p$i NOT IN ( 0, 3, 103 ) )";
	}
	$suma = implode( ' + ', array_map( fn( $i ) => "p$i", array_keys( $p ) ) ); $gasite = implode( ' + ', $cate );
	$tt   = wc_get_product_visibility_term_ids(); $fara = array_filter( array( $tt['exclude-from-search'] ?? 0, 'yes' === get_option( 'woocommerce_hide_out_of_stock_items' ) ? $tt['outofstock'] ?? 0 : 0 ) );
	$fara = $fara ? "AND NOT EXISTS ( SELECT 1 FROM {$wpdb->term_relationships} r WHERE r.object_id = s.ID AND r.term_taxonomy_id IN ( " . implode( ',', array_map( 'absint', $fara ) ) . ' ) )' : '';
	$l    = $wpdb->get_results( "SELECT * FROM ( SELECT i.produs, s.post_title, l.total_sales, l.stock_status = 'outofstock' AS epuizat, " . implode( ', ', $p ) . " FROM {$wpdb->prefix}mro_index i JOIN {$wpdb->posts} s ON s.ID = i.produs AND s.post_status = 'publish' $fara LEFT JOIN {$wpdb->prefix}wc_product_meta_lookup l ON l.product_id = i.produs WHERE " . implode( $toate ? ' AND ' : ' OR ', $are ) . " LIMIT 1000000 ) t WHERE $gasite " . ( $toate ? '= ' . count( $p ) : '> 0' ) . ' ORDER BY ' . ( $toate ? '' : "$gasite DESC, " ) . "$suma DESC, epuizat, total_sales DESC, post_title LIMIT " . absint( $n ), ARRAY_A ); // phpcs:ignore
	if ( ! $l ) {
		return array();
	}
	$cat = fn( $r ) => count( array_filter( array_keys( $p ), fn( $i ) => $toate ? $r[ "p$i" ] > 100 : ! in_array( (int) $r[ "p$i" ], array( 0, 3, 103 ), true ) ) );
	$max = max( array_map( $cat, $l ) );
	// Daca unele produse au chiar cuvintele cautate, celelalte (doar cu inceputul la fel) nu se mai arata. Cautand „pe aproape”, raman cele cu cele mai multe cuvinte.
	if ( ! $toate || count( $p ) === $max ) {
		$l = array_filter( $l, fn( $r ) => $cat( $r ) === $max );
	}
	return array_map( 'absint', array_column( $l, 'produs' ) );
}

/** Toate cuvintele cautate se gasesc intr-un text scurt, de exemplu numele unei categorii. */
function mro_se_potriveste( array $cuv, string $text ): bool {
	$l = mro_limba(); $x = mro_index_text( $text ) . ( 'ro' === $l ? '' : mro_index_text( mro_tradu( $text ), $l ) );
	return $cuv && ! array_filter( $cuv, fn( $c ) => ! str_contains( $x, ' ~' . mro_radacina( $c ) . ' ' ) && ! str_contains( $x, " $c" ) && ( 'ro' === $l || ! str_contains( $x, " ~$l." . mro_radacina( $c, $l ) . ' ' ) && ! str_contains( $x, " $l.$c" ) ) );
}

/**
 * Cautarea intreaga. Intoarce array( ids, cuvinte, nota, varianta, gasite ):
 * nota spune ce s-a cautat de fapt, cand cuvintele nu s-au potrivit; varianta e produsul cu exact codul cautat; gasite e numarul pentru lista de cautari.
 */
function mro_cauta( string $t, int $n = 500 ): array {
	$gol = array( 'ids' => array(), 'cuvinte' => array(), 'nota' => '', 'varianta' => 0, 'gasite' => 0 );
	$t   = trim( mb_substr( $t, 0, 100 ) );
	if ( '' === $t ) {
		return $gol;
	}
	if ( false === get_transient( 'mro_index_ok' ) ) {
		$r = mro_index_umple( 50 );
		if ( $r > 0 && ! as_has_scheduled_action( 'mro_index_tot' ) ) {
			as_enqueue_async_action( 'mro_index_tot' );
		}
		if ( 0 === $r ) {
			set_transient( 'mro_index_ok', 1, 10 * MINUTE_IN_SECONDS );
		}
	}
	// Cuvintele de legatura si literele singure nu conteaza.
	$toate = array_unique( mro_cuvinte( $t ) );
	$cuv   = array_slice( array_values( array_filter( array_diff( $toate, array( 'de', 'cu', 'la', 'pe', 'si', 'sau', 'un', 'al', 'ale', 'din', 'in', 'pentru', 'cel', 'cea', 'cele' ), 'en' === mro_limba() ? array( 'the', 'an', 'of', 'for', 'and', 'or', 'with', 'on', 'to', 'from' ) : array() ), fn( $c ) => strlen( $c ) > 1 || ctype_digit( $c ) ) ), 0, 6 ) ?: array_slice( $toate, 0, 1 );
	// Pana e gata indexul si la alte alfabete cauta WooCommerce, ca inainte.
	if ( ! $cuv || ! empty( $r ) ) {
		$ids = array_slice( array_values( array_filter( array_map( 'absint', WC_Data_Store::load( 'product' )->search_products( wc_clean( $t ), '', false, false, $n ) ), fn( $i ) => $i && 'product' === get_post_type( $i ) ) ), 0, $n );
		return array( 'ids' => $ids, 'gasite' => count( $ids ) ) + $gol;
	}
	// Un cod scris intreg duce direct la produsul sau la varianta lui.
	if ( preg_match( '/[\d\-_.\/]/', $t ) && ( $id = wc_get_product_id_by_sku( $t ) ) && 'publish' === get_post_status( $id ) ) {
		$p = wp_get_post_parent_id( $id ) ?: $id;
		if ( in_array( $p, mro_index_cauta( array( mro_index_cod( $t ) ), 5 ), true ) ) {
			return array( 'ids' => array( $p ), 'varianta' => $p === $id ? 0 : $id, 'gasite' => 1 ) + $gol;
		}
	}
	$ids = mro_index_cauta( $cuv, $n );
	if ( $ids ) {
		return array( 'ids' => $ids, 'cuvinte' => $cuv, 'gasite' => count( $ids ) ) + $gol;
	}
	// Greseli de scriere: se schimba doar cuvintele care nu exista nicaieri in magazin.
	$nou = $cuv; $scris = $cuv;
	foreach ( $cuv as $i => $c ) {
		if ( ! mro_index_cauta( array( $c ), 1 ) && ( $x = mro_cuvant_apropiat( $c ) ) ) {
			$scris[ $i ] = $x; $nou[ $i ] = strtolower( remove_accents( $x ) );
		}
	}
	if ( $nou !== $cuv && ( $ids = mro_index_cauta( $nou, $n ) ) ) {
		return array( 'ids' => $ids, 'cuvinte' => $nou, 'gasite' => count( $ids ), 'nota' => "Nu am găsit „{$t}”. Arătăm rezultatele pentru „" . implode( ' ', $scris ) . '”.' ) + $gol;
	}
	$ids = count( $nou ) > 1 ? mro_index_cauta( $nou, $n, false ) : array();
	return array( 'ids' => $ids, 'cuvinte' => $nou, 'nota' => $ids ? "Nu am găsit „{$t}” întocmai. Arătăm ce se apropie cel mai mult." : '' ) + $gol;
}
