<?php
/**
 * Ce are magazinul de tradus. Textele din produse, pagini, categorii, setari, meniu si tema se strang in tabelul mro_texte, taiate exact cum le cauta pagina,
 * iar traducerile lor stau in mro_traduceri. Randurile se refac singure cand se schimba un produs sau o pagina.
 */
defined( 'ABSPATH' ) || exit;

/** Felurile de texte, in ordinea in care merita traduse. */
function mro_limbi_feluri(): array { return array( 'magazin' => 'Setări, livrare și plată', 'categorie' => 'Categorii și atribute', 'produs' => 'Produse', 'pagina' => 'Pagini și articole', 'tema' => 'Meniu și aspect', 'sablon' => 'Textele șablonului' ); }

/** Limbile pentru care un text are deja traducere venita cu sablonul, ca „,en,”. */
function mro_limbi_venite( string $k ): string {
	static $l = null; $l ??= array_map( fn( $f ) => basename( $f, '.php' ), glob( __DIR__ . '/texte/*.php' ) ?: array() ); $r = array();
	foreach ( $l as $x ) { if ( mro_limbi_acoperit( $k, $x ) ) { $r[] = $x; } } return $r ? ',' . implode( ',', $r ) . ',' : '';
}

/** Inlocuieste textele unui obiect. $t = [text => unde e] sau o lista de texte cu acelasi loc. */
function mro_limbi_tine( string $fel, int $obiect, array $t, string $unde = '', string $versiune = '' ): void {
	global $wpdb; $tb = $wpdb->prefix . 'mro_texte'; $wpdb->delete( $tb, array( 'fel' => $fel, 'obiect' => $obiect ) ); $r = array(); $n = 0;
	foreach ( array_is_list( $t ) ? array_fill_keys( array_map( 'strval', $t ), $unde ) : $t as $s => $u ) { $k = mro_limbi_cheie( (string) $s ); if ( '' !== $k ) { $r[ $k ] ??= array( md5( $k ), $fel, $obiect, $n++, mb_substr( (string) $u, 0, 190 ), (string) $s, mro_limbi_venite( $k ), $versiune ); } }
	// Si un obiect fara texte are un rand: altfel ar fi cautat din nou de fiecare data.
	foreach ( array_chunk( $r ?: array( array( '', $fel, $obiect, 0, '', '', '', $versiune ) ), 100 ) as $x ) { $wpdb->query( $wpdb->prepare( "INSERT INTO $tb (amprenta,fel,obiect,ordine,unde,sursa,venite,versiune) VALUES " . implode( ',', array_fill( 0, count( $x ), '(%s,%s,%d,%d,%s,%s,%s,%s)' ) ), array_merge( ...array_map( 'array_values', $x ) ) ) ); } // phpcs:ignore
}

/** Textele unui produs, ale unei pagini sau ale unui articol, in ordinea in care se citesc. */
function mro_limbi_texte_postare( WP_Post $x ): array {
	$t = mro_limbi_bucati( esc_html( $x->post_title ) ); $m = fn( $k ) => (string) get_post_meta( $x->ID, $k, true ); $h = array( $x->post_excerpt, $x->post_content );
	if ( 'product' === $x->post_type && ( $p = wc_get_product( $x ) ) ) {
		foreach ( $p->get_attributes() as $a ) { if ( $a instanceof WC_Product_Attribute && ! $a->is_taxonomy() ) { $h[] = '<p>' . implode( '</p><p>', array_map( 'esc_html', array_merge( array( $a->get_name() ), $a->get_options() ) ) ) . '</p>'; } }
		foreach ( $p->is_type( 'variable' ) ? $p->get_children() : array() as $v ) { $h[] = (string) get_post_meta( $v, '_variation_description', true ); }
		array_push( $h, $p->get_purchase_note( 'edit' ), $m( '_button_text' ), esc_html( $m( '_mro_insigna' ) ), nl2br( esc_html( $m( '_mro_avertismente' ) ) ), ...array_map( 'strval', (array) apply_filters( 'mro_texte_produs', array(), $p ) ) );
	}
	array_push( $h, esc_html( $m( '_mro_titlu' ) ), esc_html( $m( '_mro_descriere' ) ) ); foreach ( $h as $y ) { if ( '' !== trim( (string) $y ) ) { array_push( $t, ...mro_limbi_bucati( (string) $y ) ); } } return array_values( array_unique( $t ) );
}
function mro_limbi_tipuri(): array { return array( 'product' => 'produs', 'page' => 'pagina', 'post' => 'pagina' ); }

/** Strange textele pentru cel mult $cate produse si pagini noi sau schimbate. Intoarce cate au mai ramas (macar 1), 0 cand e gata. */
function mro_limbi_umple( int $cate ): int {
	global $wpdb; $tip = "'" . implode( "','", array_keys( mro_limbi_tipuri() ) ) . "'";
	$l = $wpdb->get_col( $wpdb->prepare( "SELECT p.ID FROM {$wpdb->posts} p LEFT JOIN {$wpdb->prefix}mro_texte t ON t.obiect = p.ID AND t.ordine = 0 AND t.fel IN ('produs','pagina') WHERE p.post_status = 'publish' AND p.post_type IN ($tip) AND ( t.id IS NULL OR t.versiune <> p.post_modified_gmt ) ORDER BY p.ID LIMIT %d", $cate + 1 ) ); _prime_post_caches( array_slice( $l, 0, $cate ) ); // phpcs:ignore
	foreach ( array_slice( $l, 0, $cate ) as $id ) { $x = get_post( (int) $id ); if ( $x ) { mro_limbi_tine( mro_limbi_tipuri()[ $x->post_type ], $x->ID, mro_limbi_texte_postare( $x ), $x->post_title, $x->post_modified_gmt ); } } return max( 0, count( $l ) - $cate );
}
function mro_limbi_umple_tot( int $secunde = 20 ): void {
	for ( $t = time(); ( $r = mro_limbi_umple( 100 ) ) > 0 && time() - $t < $secunde; ); if ( $r > 0 && ! as_has_scheduled_action( 'mro_limbi_umple' ) ) { as_enqueue_async_action( 'mro_limbi_umple' ); }
}
function mro_limbi_uita_obiect( int $id ): void { global $wpdb; $id && $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->prefix}mro_texte WHERE obiect = %d AND fel IN ('produs','pagina')", $id ) ); }

/** Textele scrise in setari: ale functiilor, ale metodelor de plata si de livrare, ale emailurilor schimbate de magazin. */
function mro_limbi_texte_magazin(): array {
	$r = array(); $pune = function ( $t, string $u, bool $html = true ) use ( &$r ) { foreach ( mro_limbi_bucati( $html ? (string) $t : esc_html( (string) $t ) ) as $x ) { $r[ $x ] ??= $u; } };
	foreach ( mro_module() as $s => $d ) { if ( mro_activ( $s ) ) { foreach ( $d['setari'] as $k => $c ) { if ( ! empty( $c['public'] ) ) { $pune( nl2br( esc_html( (string) mro_set( $s, $k ) ) ), $d['titlu'] . ': ' . $c['eticheta'] ); } } } }
	foreach ( WC()->payment_gateways()->payment_gateways() as $g ) { if ( 'yes' === $g->enabled ) { foreach ( array( $g->get_option( 'title' ), $g->get_option( 'description' ), $g->get_option( 'instructions' ) ) as $x ) { $pune( nl2br( (string) $x ), 'Plată: ' . $g->get_method_title() ); } } }
	foreach ( array_merge( array_column( WC_Shipping_Zones::get_zones(), 'shipping_methods' ), array( WC_Shipping_Zones::get_zone( 0 )->get_shipping_methods() ) ) as $z ) { foreach ( $z as $m ) { $pune( $m->get_title(), 'Livrare: ' . $m->get_method_title(), false ); } }
	foreach ( array( 'woocommerce_checkout_privacy_policy_text', 'woocommerce_registration_privacy_policy_text', 'woocommerce_checkout_terms_and_conditions_checkbox_text', 'woocommerce_demo_store_notice', 'woocommerce_price_display_suffix', 'woocommerce_email_footer_text', 'blogdescription' ) as $o ) { $pune( get_option( $o ), 'Setările WooCommerce' ); }
	foreach ( WC()->mailer()->get_emails() as $e ) { if ( $e->is_customer_email() ) { $s = (array) get_option( $e->get_option_key(), array() ); foreach ( array( 'subject', 'heading', 'additional_content' ) as $k ) { $pune( $s[ $k ] ?? '', 'Email: ' . $e->get_title() ); } } }
	foreach ( (array) apply_filters( 'mro_texte_magazin', array() ) as $x => $u ) { $pune( (string) $x, (string) $u, false ); } // text => unde e
	global $wpdb; foreach ( $wpdb->get_col( "SELECT DISTINCT tax_rate_name FROM {$wpdb->prefix}woocommerce_tax_rates" ) as $x ) { $pune( $x, 'Taxe', false ); } return $r;
}
/** Meniul, sabloanele si modelele temei, cu ce s-a schimbat in editor. */
function mro_limbi_texte_tema(): array {
	$cui = (string) mro_firma( 'cui' ); // datele firmei din subsol se traduc pe bucati, din setari
	$r = array(); $pune = function ( string $h, string $u ) use ( &$r, $cui ) { foreach ( mro_limbi_bucati( $h ) as $x ) { if ( '' === $cui || ! str_contains( $x, $cui ) ) { $r[ $x ] ??= $u; } } }; $tema = array( get_stylesheet(), get_template() );
	foreach ( get_posts( array( 'post_type' => array( 'wp_navigation', 'wp_block' ), 'numberposts' => 50, 'post_status' => 'publish' ) ) as $x ) { $pune( $x->post_content, 'wp_block' === $x->post_type ? $x->post_title : 'Meniu' ); }
	foreach ( array( 'wp_template_part', 'wp_template' ) as $tip ) { foreach ( get_block_templates( array(), $tip ) as $x ) { if ( in_array( $x->theme, $tema, true ) ) { $pune( (string) $x->content, (string) $x->title ); } } }
	foreach ( WP_Block_Patterns_Registry::get_instance()->get_all_registered() as $x ) { if ( in_array( strtok( $x['name'], '/' ), $tema, true ) ) { $pune( (string) $x['content'], (string) $x['title'] ); } } return $r;
}
/** Categoriile, etichetele si atributele, cu descrierile lor. */
function mro_limbi_texte_categorii(): array {
	$r = array(); foreach ( wc_get_attribute_taxonomies() as $a ) { $r[ $a->attribute_label ] ??= 'Atribut'; }
	foreach ( get_terms( array( 'taxonomy' => array_filter( array_merge( array( 'product_cat', 'product_brand', 'product_tag' ), wc_get_attribute_taxonomy_names(), array( 'category', 'post_tag' ) ), 'taxonomy_exists' ), 'hide_empty' => false, 'number' => 5000 ) ) ?: array() as $x ) {
		$u = get_taxonomy( $x->taxonomy )->labels->singular_name; foreach ( array_merge( mro_limbi_bucati( esc_html( $x->name ) ), mro_limbi_bucati( $x->description ), mro_limbi_bucati( esc_html( get_term_meta( $x->term_id, '_mro_titlu', true ) ) ), mro_limbi_bucati( esc_html( get_term_meta( $x->term_id, '_mro_descriere', true ) ) ) ) as $t ) { $r[ $t ] ??= "$u: {$x->name}"; }
	} return $r;
}
/** Tot ce vine din cod si are nevoie de traducere: cheile fisierelor din texte/. */
function mro_limbi_texte_sablon(): array { $r = array(); foreach ( glob( __DIR__ . '/texte/*.php' ) ?: array() as $f ) { foreach ( array_keys( (array) include $f ) as $k ) { $r[ $k ] ??= 'Șablon'; } } return $r; }

/** Un dictionar nou, venit cu o versiune noua, poate acoperi texte din produse si pagini scrise mai demult: randurile lor se refac. */
function mro_limbi_dictionar_nou(): void {
	global $wpdb; $v = md5( implode( '|', array_map( fn( $f ) => basename( $f ) . md5_file( $f ), array_merge( glob( __DIR__ . '/texte/*.php' ) ?: array(), array( __DIR__ . '/traduce.php' ) ) ) ) );
	if ( $v !== get_option( 'mro_limbi_dictionar' ) ) { $wpdb->query( "UPDATE {$wpdb->prefix}mro_texte SET versiune = '' WHERE ordine = 0 AND fel IN ('produs','pagina')" ); update_option( 'mro_limbi_dictionar', $v, false ); } // phpcs:ignore
}
/** Aduce la zi inventarul intreg. Setarile, meniul si categoriile se citesc mereu din nou: sunt putine. */
function mro_limbi_inventar( int $secunde = 8 ): void {
	mro_limbi_dictionar_nou();
	mro_limbi_tine( 'magazin', 0, mro_limbi_texte_magazin() ); mro_limbi_tine( 'tema', 0, mro_limbi_texte_tema() ); mro_limbi_tine( 'categorie', 0, mro_limbi_texte_categorii() ); mro_limbi_tine( 'sablon', 0, mro_limbi_texte_sablon() ); mro_limbi_umple_tot( $secunde );
}

/** Conditia SQL pentru textele care conteaza: cele ale paginilor sterse sau ascunse nu mai intereseaza pe nimeni. */
function mro_limbi_unde_sql(): string { global $wpdb; return "t.amprenta <> '' AND ( t.fel NOT IN ('produs','pagina') OR EXISTS ( SELECT 1 FROM {$wpdb->posts} p WHERE p.ID = t.obiect AND p.post_status = 'publish' ) )"; }
/** Cate texte are fiecare fel si cate sunt traduse: [fel => [toate, traduse]]. */
function mro_limbi_socoteala( string $l ): array {
	global $wpdb; $r = array(); $gata = $wpdb->prepare( 'd.id IS NOT NULL OR t.venite LIKE %s', '%,' . $wpdb->esc_like( $l ) . ',%' );
	foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT t.fel, COUNT(DISTINCT t.amprenta) AS toate, COUNT(DISTINCT CASE WHEN $gata THEN t.amprenta END) AS gata FROM {$wpdb->prefix}mro_texte t LEFT JOIN {$wpdb->prefix}mro_traduceri d ON d.limba = %s AND d.amprenta = t.amprenta WHERE " . mro_limbi_unde_sql() . ' GROUP BY t.fel', $l ) ) as $x ) { $r[ $x->fel ] = array( (int) $x->toate, (int) $x->gata ); } // phpcs:ignore
	return array_filter( array_replace( array_fill_keys( array_keys( mro_limbi_feluri() ), null ), $r ) );
}
/** Textele de aratat sau de pus in Excel: [sursa, tradus, unde, fel], fara dubluri. $f: fel, obiect, cauta, toate (si cele traduse). */
function mro_limbi_lista( string $l, array $f, int $cate, int $de = 0 ): array {
	global $wpdb; $w = mro_limbi_unde_sql(); $venite = '%,' . $wpdb->esc_like( $l ) . ',%'; $pr = array( $l );
	if ( ! empty( $f['fel'] ) ) { $w .= ' AND t.fel = %s'; $pr[] = $f['fel']; } if ( ! empty( $f['obiect'] ) ) { $w .= ' AND t.obiect = %d'; $pr[] = $f['obiect']; } if ( empty( $f['toate'] ) ) { $w .= ' AND d.id IS NULL AND t.venite NOT LIKE %s'; $pr[] = $venite; }
	if ( '' !== ( $f['cauta'] ?? '' ) ) { $c = '%' . $wpdb->esc_like( $f['cauta'] ) . '%'; $w .= ' AND ( t.sursa LIKE %s OR d.tradus LIKE %s OR t.unde LIKE %s )'; array_push( $pr, $c, $c, $c ); }
	$q = "FROM {$wpdb->prefix}mro_texte t LEFT JOIN {$wpdb->prefix}mro_traduceri d ON d.limba = %s AND d.amprenta = t.amprenta WHERE $w"; $tot = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT t.amprenta) $q", $pr ) ); // phpcs:ignore
	$ord = "FIELD( MIN( t.fel ), '" . implode( "','", array_keys( mro_limbi_feluri() ) ) . "' ), MIN( t.obiect ), MIN( t.ordine )"; $x = $wpdb->get_results( $wpdb->prepare( "SELECT MIN( t.sursa ) AS sursa, MAX( d.tradus ) AS tradus, MIN( t.unde ) AS unde, MIN( t.fel ) AS fel, MIN( t.obiect ) AS obiect, COUNT( DISTINCT t.obiect ) AS cate $q GROUP BY t.amprenta ORDER BY $ord LIMIT %d OFFSET %d", array_merge( $pr, array( $cate, $de ) ) ) ); // phpcs:ignore
	return array( $tot, $x );
}

/** Ce trebuie sa ramana la fel intr-o traducere: etichetele numerotate, locurile libere, codurile scurte. */
function mro_limbi_semne( string $t ): array { preg_match_all( '~</?\d+/?>|\{\w+\}|\[[a-z_]+[^\]]*\]~', mro_limbi_cheie( $t ), $m ); $l = array_unique( $m[0] ); sort( $l ); return $l; }
/** Pastreaza traduceri: [textul in romana => traducerea]. Una goala o sterge pe cea veche. Intoarce [cate s-au scris, ce nu e bun]. */
function mro_limbi_scrie( string $l, array $t ): array {
	global $wpdb; $n = 0; $rau = array(); $am = array();
	foreach ( $t as $s => $v ) {
		$k = mro_limbi_cheie( (string) $s ); $v = trim( (string) preg_replace( '/[^\P{C}\n\t]+/u', '', wp_check_invalid_utf8( (string) $v ) ) ); if ( '' === $k ) { continue; } $a = md5( $k );
		if ( '' === $v ) { $n += (int) $wpdb->delete( $wpdb->prefix . 'mro_traduceri', array( 'limba' => $l, 'amprenta' => $a ) ); $am[] = $a; continue; }
		$lipsa = array_merge( array_diff( mro_limbi_semne( $k ), mro_limbi_semne( $v ) ), array_diff( mro_limbi_semne( $v ), mro_limbi_semne( $k ) ) ); if ( $lipsa ) { $rau[] = array( (string) $s, $lipsa ); continue; }
		$n += $wpdb->query( $wpdb->prepare( "INSERT INTO {$wpdb->prefix}mro_traduceri (limba,amprenta,sursa,tradus,tipar,modificat) VALUES (%s,%s,%s,%s,%d,%s) ON DUPLICATE KEY UPDATE tradus = VALUES(tradus), modificat = VALUES(modificat)", $l, $a, $k, $v, (int) (bool) preg_match( '/\{[nc]?\d\}/', $k ), gmdate( 'Y-m-d H:i:s' ) ) ) ? 1 : 0; $am[] = $a;
	}
	mro_limbi_uita(); if ( $am ) { mro_limbi_schimbate( $am ); } return array( $n, $rau );
}
/** Cautarea gaseste produsele si dupa numele traduse, deci randurile lor din index se scriu din nou: ale tuturor, sau ale celor cu textele date. */
function mro_limbi_index_uita(): void { global $wpdb; if ( function_exists( 'mro_index_uita' ) && mro_activ( 'cautare-live' ) ) { $t = $wpdb->suppress_errors(); mro_index_uita( $wpdb->get_col( "SELECT produs FROM {$wpdb->prefix}mro_index" ) ); $wpdb->suppress_errors( $t ); } } // phpcs:ignore
function mro_limbi_schimbate( array $am ): void {
	global $wpdb; if ( ! function_exists( 'mro_index_uita' ) || ! mro_activ( 'cautare-live' ) ) { return; } $id = array(); $toate = false;
	foreach ( array_chunk( $am, 500 ) as $x ) { foreach ( $wpdb->get_results( "SELECT DISTINCT fel, obiect FROM {$wpdb->prefix}mro_texte WHERE fel IN ('produs','categorie') AND amprenta IN ('" . implode( "','", $x ) . "')" ) as $r ) { if ( 'produs' === $r->fel ) { $id[] = (int) $r->obiect; } else { $toate = true; } } } // phpcs:ignore
	$toate ? mro_limbi_index_uita() : mro_index_uita( $id );
}

/** Foile din Excel: cate una de fiecare fel, cu locul textului, romana si traducerea. */
function mro_limbi_foi( string $l, bool $toate ): array {
	$cap = array( 'Unde', 'Română', mro_limbi_toate()[ $l ][1] ); $foi = array();
	foreach ( mro_limbi_feluri() as $f => $n ) { list( , $x ) = mro_limbi_lista( $l, array( 'fel' => $f, 'toate' => $toate ), 100000 ); if ( $x ) { $foi[ $n ] = array_merge( array( $cap ), array_map( fn( $r ) => array( $r->unde . ( $r->cate > 1 ? ' și încă ' . ( $r->cate - 1 ) : '' ), $r->sursa, $r->tradus ?? ( 'sablon' === $f ? mro_limbi_gaseste( $r->sursa, $l ) ?? '' : '' ) ), $x ) ); } } return $foi ?: array( 'Gata' => array( $cap ) );
}
/** Citeste traducerile dintr-un fisier Excel sau CSV: [limba => [romana => traducere]]. Coloanele se recunosc dupa numele limbii. */
function mro_limbi_citeste( string $f ): array {
	$r = array(); $nume = array(); foreach ( mro_limbi_toate() as $l => $x ) { foreach ( array( $x[0], $x[1], $l, $x[2] ) as $y ) { $nume[ mb_strtolower( $y ) ] = $l; } } $ro = array( 'română', 'romana', 'romană', 'ro', 'ro_ro', 'text', 'original' );
	foreach ( mro_foaie_foi( $f ) as $foaie ) {
		$cap = null; foreach ( mro_foaie_randuri( $f, $foaie ) as $x ) {
			$x = array_map( 'mro_foaie_text', $x ); if ( null === $cap ) { $s = array(); $d = array(); foreach ( $x as $i => $v ) { $v = mb_strtolower( trim( $v ) ); if ( in_array( $v, $ro, true ) ) { $s[] = $i; } elseif ( isset( $nume[ $v ] ) ) { $d[ $i ] = $nume[ $v ]; } } if ( $s && $d ) { $cap = array( $s[0], $d ); } continue; }
			$t = $x[ $cap[0] ] ?? ''; foreach ( '' === $t ? array() : $cap[1] as $i => $l ) { if ( '' !== ( $x[ $i ] ?? '' ) ) { $r[ $l ][ $t ] = $x[ $i ]; } }
		}
	} if ( ! $r ) { throw new MRO_Fisier_Gresit( 'Nu am găsit coloanele. Primul rând trebuie să aibă „Română” și numele limbii, ca în fișierul descărcat de aici.' ); } return $r;
}
