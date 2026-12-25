<?php
/** Paginile in alta limba: adresa cu /en/ in fata, raspunsul tradus la iesire, alegerea limbii, legaturile pentru Google. */
defined( 'ABSPATH' ) || exit;

/** Limba ceruta prin adresa. Panoul, sarcinile programate si WP-CLI sunt mereu in romana. */
function mro_limbi_ceruta(): string {
	if ( is_admin() || wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI ) ) { return 'ro'; } $c = (string) wp_parse_url( 'http://x' . ( $_SERVER['REQUEST_URI'] ?? '' ), PHP_URL_PATH ); // phpcs:ignore
	return preg_match( '~^' . preg_quote( rtrim( (string) wp_parse_url( get_option( 'home' ), PHP_URL_PATH ), '/' ), '~' ) . '/(' . implode( '|', array_keys( mro_limbi_active() ) ) . ')(?:/|$)~', $c, $m ) ? $m[1] : 'ro';
}

/** Raspunsul unei cereri din pagina (cosul lateral, comanda): JSON cu bucati de HTML sau HTML simplu. */
function mro_limbi_raspuns( string $b, string $l ): string {
	$t = ltrim( $b ); if ( '' === $t ) { return $b; } if ( '{' !== $t[0] && '[' !== $t[0] ) { return str_contains( $t, '<' ) ? mro_limbi_html( $b, $l ) : $b; }
	$j = json_decode( $t ); return null === $j ? $b : (string) wp_json_encode( mro_limbi_valori( $j, $l ) );
}

/** Adresa intreaga a paginii de acum, in alta limba. $curat: fara ce e dupa „?”, pentru Google. */
function mro_limbi_aici( string $l, bool $curat = false ): string {
	$u = $curat ? (string) strtok( mro_aici(), '?' ) : mro_aici(); return (string) preg_replace( '~^(https?://[^/]+).*$~i', '$1', get_option( 'home' ) ) . mro_limbi_adresa( $u, $l );
}
/** Pagina de acum are numele tradus? Una fara traducere se poate citi, dar nu se da la Google ca pagina in limba aceea. */
function mro_limbi_gata( string $l ): bool {
	$x = get_queried_object(); $t = $x instanceof WP_Post ? $x->post_title : ( $x instanceof WP_Term ? $x->name : '' ); return '' === $t || 'ro' === $l || mro_limbi_neutru( mro_limbi_cheie( $t ) ) || null !== mro_limbi_gaseste( $t, $l );
}

/** Limbile din care alege clientul, pentru antet si subsol. */
function mro_limbi_de_ales( array $r ): array {
	$l = array(); foreach ( array( 'ro' => array( 'Română' ) ) + mro_limbi_active() as $k => $x ) { $l[] = array( 'text' => $x[0], 'scurt' => strtoupper( $k ), 'url' => mro_limbi_aici( $k ), 'acum' => mro_limba() === $k, 'atribute' => ' hreflang="' . esc_attr( $k ) . '" lang="' . esc_attr( $k ) . '"' ); }
	return $r + array( 'limba' => array( 'titlu' => mro_tradu( 'Limba' ), 'scurt' => strtoupper( mro_limba() ), 'antet' => (bool) mro_set( 'limbi', 'antet' ), 'linkuri' => $l ) );
}

/** Textele scrise in scripturi, cu traducerile lor: cele puse in M.t('…'). */
function mro_limbi_texte_js( string $l ): array {
	$u = mro_pachet( 'js' ); $k = 'mro_limbi_js_' . md5( $u ); $s = get_transient( $k );
	if ( ! is_array( $s ) ) { preg_match_all( "/\bM(?:RO)?\.t\('((?:[^'\\\\]|\\\\.)*)'/", (string) file_get_contents( wp_upload_dir( null, false )['basedir'] . '/magazin-ro/' . basename( $u ) ), $m ); $s = array_values( array_unique( array_map( 'stripslashes', $m[1] ) ) ); set_transient( $k, $s, WEEK_IN_SECONDS ); } // phpcs:ignore
	mro_limbi_incarca( $l, array_map( 'mro_limbi_cheie', $s ) ); $r = array(); $g = mro_limbi_sablon( $l )['chei']; foreach ( $s as $x ) { $c = mro_limbi_cheie( $x ); $t = $GLOBALS['mro_limbi_stiute'][ $l ][ md5( $c ) ] ?? $g[ $c ] ?? null; if ( null !== $t ) { $r[ $x ] = $t; } } return $r;
}

/** Ce tine de limba, oriunde s-ar rula: adresele, codul WordPress al limbii, continutul paginilor. In romana nu schimba nimic. */
function mro_limbi_leaga(): void {
	add_filter( 'home_url', fn( $u ) => 'ro' === mro_limba() ? $u : mro_limbi_adresa( (string) $u, mro_limba() ) );
	add_filter( 'locale', fn( $x ) => 'ro' === mro_limba() ? $x : ( mro_limbi_locale( mro_limba() ) ?: $x ) );
	// Inainte sa ruleze blocurile si codurile scurte: in traducere stau ele, nu ce scot ele.
	foreach ( array( 'the_content', 'woocommerce_short_description', 'term_description', 'get_the_excerpt' ) as $k ) { add_filter( $k, fn( $h ) => mro_tradu_html( (string) $h ), 0 ); }
	// Numele livrarii si al platii intra in fraze facute de WooCommerce: „via Courier”.
	foreach ( array( 'woocommerce_order_shipping_method', 'woocommerce_order_get_payment_method_title' ) as $k ) { add_filter( $k, fn( $t ) => mro_tradu( (string) $t ) ); }
	// Numele produselor aratate, pentru frazele in care le pune WooCommerce.
	foreach ( array( 'woocommerce_product_get_name', 'woocommerce_product_variation_get_name', 'woocommerce_product_title', 'the_title' ) as $k ) { add_filter( $k, function ( $n ) { if ( is_string( $n ) && '' !== $n ) { $GLOBALS['mro_limbi_nume'][ $n ] = 1; } return $n; }, 999 ); }
	// Regulile de adrese se scriu o data, pentru toate limbile. Refacute de pe o pagina cu /en/, WordPress ar crede ca magazinul sta intr-un folder si ar scoate robots.txt.
	add_filter( 'rewrite_rules_array', fn( $r ) => 'ro' === mro_limba() ? $r : mro_in_limba( 'ro', fn() => $GLOBALS['wp_rewrite']->rewrite_rules() ), 0 );
	// Un cod scurt din mijlocul unei fraze, ca [urmarire_link], se lipeste de un text deja tradus; dupa aceea nu s-ar mai recunoaste.
	add_filter( 'do_shortcode_tag', fn( $h ) => 'ro' === mro_limba() || ! is_string( $h ) || preg_match( '~<(?:p|div|ul|ol|table|form|section|details|h\d)\b~', $h ) ? $h : mro_tradu_html( $h ), 20 );
}

/** Ce afla motoarele de cautare: harta fiecarei limbi, cu paginile care au macar numele tradus. */
function mro_limbi_harta(): void {
	add_filter( 'robots_txt', function ( $t, $public ) { foreach ( $public && ! str_contains( $t, '/en/wp-sitemap' ) ? array_keys( mro_limbi_active() ) : array() as $l ) { $t = rtrim( $t ) . "\nSitemap: " . mro_limbi_adresa( mro_in_limba( 'ro', fn() => home_url( '/wp-sitemap.xml' ) ), $l ) . "\n"; } return $t; }, 20, 2 );
	add_filter( 'wp_sitemaps_posts_query_args', function ( $a ) {
		global $wpdb; $l = mro_limba(); if ( 'ro' === $l ) { return $a; }
		$fara = $wpdb->get_col( $wpdb->prepare( "SELECT t.obiect FROM {$wpdb->prefix}mro_texte t LEFT JOIN {$wpdb->prefix}mro_traduceri d ON d.limba = %s AND d.amprenta = t.amprenta WHERE t.fel IN ('produs','pagina') AND t.ordine = 0 AND t.sursa = t.unde AND t.amprenta <> '' AND d.id IS NULL AND t.venite NOT LIKE %s", $l, '%,' . $wpdb->esc_like( $l ) . ',%' ) ); // phpcs:ignore
		if ( $fara ) { $a['post__not_in'] = array_merge( (array) ( $a['post__not_in'] ?? array() ), array_map( 'absint', $fara ) ); } return $a; // phpcs:ignore
	} );
	add_filter( 'wp_sitemaps_taxonomies_query_args', function ( $a, $tx ) { $l = mro_limba(); if ( 'ro' === $l ) { return $a; } $t = get_terms( array( 'taxonomy' => $tx, 'hide_empty' => true, 'fields' => 'id=>name' ) ); $a['exclude'] = array_merge( (array) ( $a['exclude'] ?? array() ), array_keys( array_filter( is_array( $t ) ? $t : array(), fn( $n ) => ! mro_limbi_neutru( mro_limbi_cheie( $n ) ) && null === mro_limbi_gaseste( $n, $l ) ) ) ); return $a; }, 10, 2 );
}

function mro_limbi_porneste_paginile(): void {
	$GLOBALS['mro_limbi_baza'] = get_locale(); $l = mro_limbi_ceruta(); $GLOBALS['mro_limba'] = $l; mro_limbi_leaga(); mro_limbi_harta();
	add_filter( 'mro_alege', 'mro_limbi_de_ales' );
	add_action( 'wp_head', function () {
		if ( is_404() || is_search() || is_cart() || is_checkout() || is_account_page() || ! ( is_singular() || is_front_page() || is_home() || is_archive() ) ) { return; }
		foreach ( array_merge( array( 'ro' ), array_keys( mro_limbi_active() ) ) as $k ) { if ( mro_limbi_gata( $k ) ) { echo '<link rel="alternate" hreflang="' . esc_attr( $k ) . '" href="' . esc_url( mro_limbi_aici( $k, true ) ) . "\">\n"; } } echo '<link rel="alternate" hreflang="x-default" href="' . esc_url( mro_limbi_aici( 'ro', true ) ) . "\">\n";
	}, 1 );
	if ( 'ro' === $l ) { return; }

	// Ultimul, si dupa WooCommerce, care isi pune la sfarsit etichetele pentru Facebook; de asta filtrul se adauga abia cand pagina e gata.
	add_filter( 'wp_template_enhancement_output_buffer', function ( $h ) use ( $l ) { add_filter( 'wp_template_enhancement_output_buffer', fn( $h ) => mro_limbi_html( (string) $h, $l ), PHP_INT_MAX ); return $h; }, 20 );
	// Paginile scurte, de o propozitie (dezabonare, confirmare), nu trec prin sablon.
	add_filter( 'wp_die_handler', fn( $f ) => fn( $m, $t = '', $a = array() ) => $f( is_string( $m ) ? mro_tradu_html( $m ) : $m, is_string( $t ) ? mro_tradu( $t ) : $t, is_array( $a ) && isset( $a['link_text'] ) ? array( 'link_text' => mro_tradu( (string) $a['link_text'] ) ) + $a : $a ), 999 );
	// Textele cu [privacy_policy] si [terms] se traduc inainte ca WooCommerce sa puna linkurile in ele.
	foreach ( array( 'woocommerce_get_privacy_policy_text', 'woocommerce_get_terms_and_conditions_checkbox_text' ) as $k ) { add_filter( $k, fn( $t ) => mro_tradu( (string) $t ) ); }
	// Numele campurilor intra si in mesajele de eroare ale comenzii: „Phone is a required field”.
	// La fel si etichetele pe care scriptul WooCommerce le pune peste ele, dupa tara aleasa.
	foreach ( array( 'woocommerce_checkout_fields', 'woocommerce_address_to_edit', 'woocommerce_get_country_locale', 'woocommerce_get_country_locale_default', 'woocommerce_get_country_locale_base' ) as $k ) { add_filter( $k, function ( $f ) { array_walk_recursive( $f, function ( &$v, $c ) { if ( is_string( $v ) && in_array( $c, array( 'label', 'placeholder' ), true ) ) { $v = mro_tradu( $v ); } } ); return $f; }, 9999 ); }
	add_action( 'init', function () use ( $l ) { $a = sanitize_key( $_GET['wc-ajax'] ?? '' ); if ( $a && ! in_array( $a, array( 'mro_localitati', 'mro_jeton', 'mro_cos_nr', 'mro_cui' ), true ) ) { ob_start( fn( $b ) => mro_limbi_raspuns( (string) $b, $l ) ); } }, 0 ); // phpcs:ignore
	add_filter( 'rest_pre_echo_response', fn( $r ) => mro_limbi_valori( $r, $l ) );
	// /en/contul-meu/adrese/facturare/: si bucata pe care WooCommerce ar traduce-o ramane ca in romana, altfel schimbarea limbii ar duce la o pagina care nu exista.
	add_filter( 'woocommerce_edit_address_slugs', fn() => mro_in_limba( 'ro', fn() => array( 'billing' => sanitize_title( _x( 'billing', 'edit-address-slug', 'woocommerce' ) ), 'shipping' => sanitize_title( _x( 'shipping', 'edit-address-slug', 'woocommerce' ) ) ) ) ); // phpcs:ignore
	add_filter( 'wp_robots', function ( $r ) use ( $l ) { if ( ! mro_limbi_gata( $l ) ) { $r['noindex'] = true; $r['follow'] = true; unset( $r['index'] ); } return $r; }, 20 );
	add_filter( 'mro_date_js', fn( $d ) => $d + array( 'limba' => $l, 'texte' => mro_limbi_texte_js( $l ) ) );
	// WooCommerce tine cosul mic in browser; fara limba in nume, cel in romana ar aparea si pe paginile in engleza.
	add_filter( 'woocommerce_get_script_data', function ( $p, $n ) use ( $l ) { if ( 'wc-cart-fragments' === $n && is_array( $p ) ) { foreach ( array( 'fragment_name', 'cart_hash_key' ) as $k ) { if ( isset( $p[ $k ] ) ) { $p[ $k ] .= "_$l"; } } } return $p; }, 10, 2 );
}
