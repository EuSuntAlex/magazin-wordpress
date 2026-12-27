<?php
/** Functii scurte folosite de module. */
defined( 'ABSPATH' ) || exit;

/** Valoarea unei setari de modul: baza de date, altfel valoarea implicita din modul.php. */
function mro_set( string $modul, string $camp, $rezerva = '' ) {
	$s = get_option( 'mro_setari', array() );
	if ( isset( $s[ $modul ][ $camp ] ) && '' !== $s[ $modul ][ $camp ] ) {
		return $s[ $modul ][ $camp ];
	}
	return mro_module()[ $modul ]['setari'][ $camp ]['implicit'] ?? $rezerva;
}

function mro_firma( string $camp ): string {
	$v = mro_activ( 'date-firma' ) ? (string) mro_set( 'date-firma', $camp ) : '';
	if ( '' === $v && 'denumire' === $camp ) {
		$v = get_bloginfo( 'name' );
	}
	if ( '' === $v && 'retur' === $camp ) {
		$v = mro_firma( 'sediu' );
	}
	if ( '' === $v && 'email' === $camp ) {
		$v = get_option( 'woocommerce_email_from_address' ) ?: get_option( 'admin_email' );
	}
	return $v;
}

/** Cine e autentificat poate deschide un link din administrare? Un angajat vede doar comenzile, deci in listele lui nu are ce cauta altceva. */
function mro_link_permis( string $l ): bool {
	foreach ( array( 'page=wc-orders' => 'edit_shop_orders', 'page=mro-ghid' => 'edit_shop_orders', 'page=product-reviews' => 'moderate_comments', 'post_type=product' => 'edit_products', 'update-core.php' => 'update_plugins' ) as $x => $d ) {
		if ( str_contains( $l, $x ) ) { return current_user_can( $d ); }
	}
	return current_user_can( 'manage_woocommerce' );
}

/** Produsul paginii curente sau al blocului curent. */
function mro_produs( $p = null ): ?WC_Product {
	if ( $p instanceof WC_Product ) {
		return $p;
	}
	if ( ! $p ) {
		global $product;
		if ( $product instanceof WC_Product ) {
			return $product;
		}
		$p = get_the_ID();
	}
	$p = $p ? wc_get_product( $p ) : null;
	return $p ?: null;
}

/**
 * Ruta AJAX publica: /?wc-ajax=mro_<nume>. WooCommerce incarca sesiunea si cosul.
 * $scrie = true cere jetonul de securitate (scriptul il reimprospateaza singur daca pagina vine din cache).
 */
function mro_ajax( string $nume, callable $f, bool $scrie = true ): void {
	add_action( 'wc_ajax_mro_' . $nume, function () use ( $f, $scrie ) {
		nocache_headers();
		if ( $scrie && ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_REQUEST['jeton'] ?? '' ) ), 'mro' ) ) {
			wp_send_json_error( array( 'cod' => 'jeton', 'mesaj' => mro_tradu( 'Sesiunea a expirat. Reîncarcă pagina.' ) ), 403 );
		}
		$r = $f();
		if ( is_wp_error( $r ) ) {
			wp_send_json_error( array( 'cod' => $r->get_error_code(), 'mesaj' => mro_tradu( $r->get_error_message() ) ), 400 );
		}
		wp_send_json_success( $r );
	} );
}

function mro_cere( string $cheie, string $rezerva = '' ): string {
	return isset( $_REQUEST[ $cheie ] ) && is_scalar( $_REQUEST[ $cheie ] ) ? sanitize_text_field( wp_unslash( $_REQUEST[ $cheie ] ) ) : $rezerva;
}
/** O bifa de la comanda. Cat timp clientul schimba livrarea sau plata, WooCommerce trimite tot formularul intr-un singur camp, post_data. */
function mro_bifa( string $nume ): bool {
	if ( isset( $_POST['post_data'] ) && is_string( $_POST['post_data'] ) ) { parse_str( wp_unslash( $_POST['post_data'] ), $d ); return ! empty( $d[ $nume ] ); } // phpcs:ignore
	return ! empty( $_POST[ $nume ] ); // phpcs:ignore
}

/** Retelele Cloudflare (cloudflare.com/ips-v4 si ips-v6, citite pe 24 decembrie 2026). Doar de la ele credem antetul CF-Connecting-IP: altfel l-ar putea scrie oricine. */
function mro_retele_cloudflare(): array {
	return (array) apply_filters( 'mro_retele_cloudflare', array( '173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22', '141.101.64.0/18', '108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20', '197.234.240.0/22', '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13', '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22', '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32', '2405:8100::/32', '2a06:98c0::/29', '2c0f:f248::/32' ) );
}

function mro_ip_in( string $ip, array $retele ): bool {
	$b = filter_var( $ip, FILTER_VALIDATE_IP ) ? inet_pton( $ip ) : '';
	foreach ( $b ? $retele : array() as $r ) {
		list( $a, $n ) = explode( '/', $r ) + array( 1 => '128' ); $a = (string) inet_pton( $a ); $o = intdiv( (int) $n, 8 ); $rest = (int) $n % 8;
		if ( strlen( $a ) === strlen( $b ) && substr( $a, 0, $o ) === substr( $b, 0, $o ) && ( ! $rest || 0 === ( ord( $a[ $o ] ) ^ ord( $b[ $o ] ) ) >> ( 8 - $rest ) ) ) { return true; }
	}
	return false;
}

/** Adresa vizitatorului. In spatele Cloudflare, REMOTE_ADDR e a lor: o limita pusa pe ea i-ar opri pe toti cumparatorii odata. */
function mro_ip(): string {
	$bun = fn( $x ) => (string) filter_var( preg_replace( '/^::ffff:(?=\d+\.)/i', '', trim( (string) $x ) ), FILTER_VALIDATE_IP ); $ip = $bun( $_SERVER['REMOTE_ADDR'] ?? '' ); // phpcs:ignore
	// Unele gazduiri au un proxy al lor in fata: REMOTE_ADDR e atunci o adresa interna, iar cea adevarata e ultima din lista, pusa de el.
	if ( $ip && ! filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) { $l = explode( ',', (string) ( $_SERVER['HTTP_X_FORWARDED_FOR'] ?? '' ) ); $ip = $bun( end( $l ) ) ?: $ip; } // phpcs:ignore
	return mro_ip_in( $ip, mro_retele_cloudflare() ) ? ( $bun( $_SERVER['HTTP_CF_CONNECTING_IP'] ?? '' ) ?: $ip ) : $ip; // phpcs:ignore
}

/** Dupa ce se numara: la IPv6, o casa primeste un bloc intreg (/64), deci se numara blocul, nu fiecare adresa din el. */
function mro_ip_cheie(): string {
	$ip = mro_ip(); return str_contains( $ip, ':' ) ? bin2hex( substr( (string) inet_pton( $ip ), 0, 8 ) ) : $ip;
}

/** Limiteaza o actiune pe adresa IP (IP-ul se tine doar ca amprenta, temporar). Intoarce true daca s-a depasit limita. */
function mro_prea_des( string $ce, int $max, int $secunde ): bool {
	$k = 'mro_l_' . substr( wp_hash( $ce . '|' . mro_ip_cheie() ), 0, 24 );
	$n = (int) get_transient( $k );
	if ( $n >= $max ) {
		return true;
	}
	set_transient( $k, $n + 1, $secunde );
	return false;
}

/** Vizitatorul a fost de acord cu „statistica” sau cu „marketing”? Cu bannerul de cookies oprit, raspunsul e nu; un alt plugin de acord se leaga cu filtrul mro_acord. */
function mro_acord( string $fel ): bool {
	$a = mro_activ( 'cookies' ) ? json_decode( (string) wp_unslash( $_COOKIE['mro_acord'] ?? '' ), true ) : null; // phpcs:ignore
	return (bool) apply_filters( 'mro_acord', is_array( $a ) && (int) ( $a['v'] ?? 0 ) === (int) mro_set( 'cookies', 'versiune' ) && ! empty( $a[ $fel ] ), $fel );
}

/**
 * Cum s-a platit comanda: „ramburs”, „transfer”, „card” (orice plata prin internet), „credit” (o banca plateste magazinul, iar clientul ii da ei ratele), „emag”
 * (banii ii ia si ii da inapoi eMAG, oricum ar fi platit clientul) sau ''.
 * De aici se stie unde se intorc banii la un retur si daca factura e deja incasata.
 */
function mro_fel_plata( WC_Order $o ): string { return (string) apply_filters( 'mro_fel_plata', array( '' => '', 'other' => '', 'cod' => 'ramburs', 'bacs' => 'transfer', 'cheque' => 'transfer', 'emag' => 'emag' )[ $o->get_payment_method() ] ?? 'card', $o ); }

/** Mesajul unui serviciu din afara, bun de aratat omului: fara taguri, pe un rand, cel mult $n litere. */
function mro_text_scurt( string $t, int $n = 240 ): string { return mb_substr( trim( (string) preg_replace( array( '/<.*/s', '/\s+/' ), array( '', ' ' ), $t ) ), 0, $n ); }
/**
 * O cerere catre un serviciu din afara: [cod, corp, JSON citit]. Erorile de aici sunt „nesigur” (nu stim daca s-a facut) si „stai” (prea multe cereri):
 * trec de la sine, deci se incearca iar. Un refuz clar vine cu codul lui si il judeca cine a intrebat. Intre doua cereri catre acelasi serviciu trec $pauza secunde.
 */
function mro_http( string $nume, string $u, array $a, float $pauza = 0.4 ) {
	static $ultima = array(); $p = (float) apply_filters( 'mro_http_pauza', $pauza, $nume ) - ( microtime( true ) - ( $ultima[ $nume ] ?? 0.0 ) ); if ( $p > 0 ) { usleep( (int) ( $p * 1000000 ) ); }
	$r = wp_remote_request( $u, $a + array( 'timeout' => 25, 'redirection' => 0, 'user-agent' => 'Magazin RO' ) ); $ultima[ $nume ] = microtime( true );
	if ( is_wp_error( $r ) ) { return new WP_Error( 'nesigur', "$nume nu a răspuns: " . mro_text_scurt( $r->get_error_message() ) ); } $cod = (int) wp_remote_retrieve_response_code( $r );
	if ( 429 === $cod ) { return new WP_Error( 'stai', "$nume a primit prea multe cereri deodată." ); } if ( $cod >= 500 ) { return new WP_Error( 'nesigur', "$nume are o problemă la el (eroarea $cod)." ); }
	$c = (string) wp_remote_retrieve_body( $r ); return array( $cod, $c, json_decode( $c, true ) );
}

/** Un lacat in baza de date, pentru lucruri care nu au voie sa se faca de doua ori deodata (facturi, bani dati inapoi). Expira singur, daca procesul moare. */
function mro_zavor( string $nume, int $secunde ): bool {
	global $wpdb; $t = time(); $w = $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'off')", $nume, $t + $secunde );
	return $wpdb->query( $w ) || $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value=%s WHERE option_name=%s AND CAST(option_value AS UNSIGNED) < %d", $t + $secunde, $nume, $t ) ); // phpcs:ignore
}
/** Ca mro_zavor(), dar isi asteapta randul, cel mult $rabdare secunde: pentru lucrurile scurte, la care nu merita trimis omul inapoi. */
function mro_zavor_rand( string $nume, int $secunde, int $rabdare = 5 ): bool { for ( $n = 0; ! ( $am = mro_zavor( $nume, $secunde ) ) && $n < 10 * $rabdare; $n++ ) { usleep( 100000 ); } return $am; }
function mro_descuie( string $nume ): void { global $wpdb; $wpdb->delete( $wpdb->options, array( 'option_name' => $nume ) ); }
/**
 * Uita ce a citit deja procesul. WordPress si WooCommerce citesc o comanda, un produs sau un cupon o singura data si raman cu el pana la sfarsit, deci nu vad ce s-a
 * schimbat intre timp din alta fereastra. De chemat dupa ce ai prins un zavor si, in lucrarile lungi, inainte de fiecare hotarare; apoi citesti din nou.
 * $ids: ce citesti acum, pentru serverele care nu pot goli doar memoria procesului (golite de tot, ar incetini magazinul).
 */
function mro_proaspat( int ...$ids ): void {
	if ( wp_cache_supports( 'flush_runtime' ) ) { wp_cache_flush_runtime(); return; }
	foreach ( $ids as $x ) { foreach ( array( $x, (int) wp_get_post_parent_id( $x ) ) as $id ) { wp_cache_delete( $id, 'posts' ); wp_cache_delete( $id, 'post_meta' ); } }
	foreach ( array( 'orders', 'order_objects', 'orders_data', 'orders_meta', 'products', 'product_objects', 'coupons' ) as $g ) { WC_Cache_Helper::invalidate_cache_group( $g ); }
}
/** Comanda, cum e acum in baza de date, daca mai are una dintre stari. Pentru lucrarile care trec prin multe: pana ii vine randul, poate ai schimbat-o tu. */
function mro_mai_e( WC_Order $o, string ...$stari ): ?WC_Order { mro_proaspat( $o->get_id() ); $o = wc_get_order( $o->get_id() ); return $o instanceof WC_Order && $o->has_status( $stari ) ? $o : null; }
/** Opreste o comanda chiar cand o trimite clientul: el citeste $mesaj in formular, iar magazinul nu primeste email de anulare. Doar din drumul comenzii, unde WooCommerce asteapta exceptia. */
function mro_opreste_comanda( WC_Order $o, string $de_ce, string $mesaj ): never {
	add_filter( 'woocommerce_email_enabled_cancelled_order', '__return_false', 99 ); $o->update_status( 'cancelled', "Oprită la trimitere: $de_ce Clientul nu a plătit nimic." ); remove_filter( 'woocommerce_email_enabled_cancelled_order', '__return_false', 99 ); throw new Exception( esc_html( $mesaj ) );
}

/** Trimite un email in sablonul WooCommerce, cu aceleasi culori ca emailurile de comanda. */
function mro_email( string $catre, string $subiect, string $titlu, string $html, array $antete = array(), array $atasamente = array() ): bool {
	// Ce isi scrie magazinul siesi ramane in romana, chiar daca l-a pornit un client de pe pagina in engleza.
	if ( 'ro' !== mro_limba() && function_exists( 'mro_limbi_e_al_magazinului' ) && mro_limbi_e_al_magazinului( $catre ) ) { return mro_in_limba( 'ro', fn() => mro_email( $catre, $subiect, $titlu, $html, $antete, $atasamente ) ); }
	$m = WC()->mailer();
	return (bool) $m->send( $catre, $subiect, $m->wrap_message( $titlu, $html ), array_merge( array( 'Content-Type: text/html; charset=UTF-8' ), $antete ), $atasamente );
}

function mro_buton_email( string $url, string $text ): string {
	return '<p style="margin:24px 0"><a href="' . esc_url( $url ) . '" style="background:' . esc_attr( get_option( 'woocommerce_email_base_color', '#111' ) ) . ';color:#fff;padding:12px 20px;text-decoration:none;display:inline-block">' . esc_html( $text ) . '</a></p>';
}

/** Pictograme desenate cu linie, colorate din tema (currentColor). */
function mro_icon( string $n ): string {
	$p = array(
		'inima'    => '<path d="M12 20s-7.5-4.6-7.5-10.2A4.3 4.3 0 0 1 12 7a4.3 4.3 0 0 1 7.5 2.8C19.500 15.400 12 20 12 20z"/>',
		'ochi'     => '<path d="M2.500 12S6 5.500 12 5.500 21.500 12 21.500 12 18 18.500 12 18.500 2.500 12 2.500 12z"/><circle cx="12" cy="12" r="2.800"/>',
		'balanta'  => '<path d="M12 4v16M7 20h10M5 7h14M5 7l-2.500 6a2.800 2.800 0 0 0 5 0zM19 7l-2.500 6a2.800 2.800 0 0 0 5 0z"/>',
		'x'        => '<path d="M5 5l14 14M19 5L5 19"/>',
		'lupa'     => '<circle cx="10.500" cy="10.500" r="6.500"/><path d="M15.500 15.500L21 21"/>',
		'camion'   => '<path d="M2 6h12v10H2zM14 10h4.500L22 13v3h-8z"/><circle cx="6.500" cy="17.500" r="2"/><circle cx="17.500" cy="17.500" r="2"/>',
		'cadou'    => '<path d="M3 9h18v4H3zM5 13v8h14v-8M12 9v12M12 9S7 9 7 6.200 11 4 12 9zM12 9s5 0 5-2.800S13 4 12 9z"/>',
		'rigla'    => '<path d="M2 8h20v8H2zM6 8v3M10 8v4M14 8v3M18 8v4"/>',
		'whatsapp' => '<path d="M4 20l1.300-4.200A8 8 0 1 1 8.500 19z"/><path d="M9 8.500c-.500 2.500 3 6.500 6 6.500l.800-1.800-2.200-1.100-.900.900c-1-.400-1.900-1.300-2.300-2.300l.900-.900L10.300 7.800z"/>',
		'stea'     => '<path d="M12 3.500l2.600 5.400 5.900.800-4.300 4.100 1 5.900L12 16.900 6.800 19.700l1-5.900L3.500 9.700l5.900-.800z"/>',
		'ceas'     => '<circle cx="12" cy="12" r="8.500"/><path d="M12 7v5l3.500 2"/>',
		'retur'    => '<path d="M8.500 5L4 9.500l4.500 4.500"/><path d="M4 9.500h10.500a5 5 0 0 1 0 10H9"/>',
		'card'     => '<rect x="2.500" y="5" width="19" height="14" rx="1.500"/><path d="M2.500 9.500h19M6 15h4"/>',
		'loc'      => '<path d="M12 21s-7-6.300-7-11.500a7 7 0 0 1 14 0C19 14.700 12 21 12 21z"/><circle cx="12" cy="9.500" r="2.500"/>',
	);
	return '<svg class="mro-ic" viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . ( $p[ $n ] ?? '' ) . '</svg>';
}

/** Un sablon din modul. Tema il poate inlocui cu fisierul magazin-ro/<modul>/<nume>.php. */
function mro_sablon( string $modul, string $nume, array $date = array() ): string {
	$f = locate_template( "magazin-ro/$modul/$nume.php" ) ?: MRO_DIR . "module/$modul/$nume.php";
	if ( ! is_file( $f ) ) {
		return '';
	}
	ob_start();
	( static function ( $__f, $d ) { include $__f; } )( $f, $date );
	return ob_get_clean();
}

/** Grila de produse in acelasi card ca in magazin. */
function mro_grila( array $ids, int $coloane = 4 ): string {
	$ids = array_values( array_filter( array_map( 'absint', $ids ) ) );
	if ( ! $ids ) {
		return '';
	}
	return do_shortcode( sprintf( '[products ids="%s" columns="%d" orderby="post__in" limit="%d"]', implode( ',', $ids ), $coloane, count( $ids ) ) );
}

/** Zilele nelucratoare legale din Romania (inclusiv Pastele ortodox si Rusaliile). */
function mro_sarbatori( int $an ): array {
	$z = array( "$an-01-01", "$an-01-02", "$an-01-06", "$an-01-07", "$an-01-24", "$an-05-01", "$an-06-01", "$an-08-15", "$an-11-30", "$an-12-01", "$an-12-25", "$an-12-26" );
	$a = $an % 4; $b = $an % 7; $c = $an % 19;
	$d = ( 19 * $c + 15 ) % 30; $e = ( 2 * $a + 4 * $b - $d + 34 ) % 7;
	$l = intdiv( $d + $e + 114, 31 ); $zi = ( $d + $e + 114 ) % 31 + 1;
	$paste = ( new DateTimeImmutable( sprintf( '%04d-%02d-%02d', $an, $l, $zi ) ) )->modify( '+13 days' ); // calendar iulian -> gregorian (1900-2099)
	foreach ( array( -2, 0, 1, 49, 50 ) as $n ) {
		$z[] = $paste->modify( "$n days" )->format( 'Y-m-d' );
	}
	return apply_filters( 'mro_sarbatori', $z, $an );
}

/** Zi lucratoare pentru curier si banca: nici weekend, nici sarbatoare legala. */
function mro_zi_lucratoare( DateTimeImmutable $d ): bool {
	return (int) $d->format( 'N' ) < 6 && ! in_array( $d->format( 'Y-m-d' ), mro_sarbatori( (int) $d->format( 'Y' ) ), true );
}
/** Zi in care magazinul pregateste comenzi: functia „Vacanță” scoate zilele ei cu filtrul mro_lucram. Curierul si banca nu tin cont de vacanta ta. */
function mro_lucram( DateTimeImmutable $d ): bool {
	return mro_zi_lucratoare( $d ) && apply_filters( 'mro_lucram', true, $d );
}
/** $noi = true numara doar zilele in care lucreaza si magazinul. */
function mro_adauga_zile_lucratoare( DateTimeImmutable $d, int $n, bool $noi = false ): DateTimeImmutable {
	for ( $i = 0; $n > 0 && $i < 1500; $i++ ) { // o vacanta scrisa gresit, pana in 2099, nu blocheaza pagina
		$d = $d->modify( '+1 day' );
		if ( $noi ? mro_lucram( $d ) : mro_zi_lucratoare( $d ) ) {
			--$n;
		}
	}
	return $d;
}
/** Magazinul nu primeste comenzi acum (functia „Vacanță”). In panou se poate scrie oricand o comanda. */
function mro_comenzi_oprite(): bool {
	return ! is_admin() && apply_filters( 'mro_comenzi_oprite', false );
}

/** Sectorul din Bucuresti, „1”–„6”: din localitate, din adresa sau din codul postal (01…06). „S3” se intelege doar la localitate; in adresa poate fi un bloc. */
function mro_sector( string $oras, string $cod = '', string $adresa = '' ): string {
	$s = '/\bsect(?:or(?:ul)?)?\.?\s*([1-6])\b/iu';
	return preg_match( $s, $oras, $m ) || preg_match( '/(?:^|\s)S\.?\s?([1-6])$/i', trim( $oras ), $m ) || preg_match( $s, $adresa, $m ) || preg_match( '/^0([1-6])\d{4}$/', trim( $cod ), $m ) ? $m[1] : '';
}

/** Livrarea aleasa acum in cos, ca id de metoda: „local_pickup:4”. */
function mro_livrare_aleasa(): string {
	$m = WC()->session ? (array) WC()->session->get( 'chosen_shipping_methods', array() ) : array();
	return (string) reset( $m );
}
/** Comanda pe care clientul vine s-o ia, nu i-o aduce un curier. */
function mro_e_ridicare( WC_Order $o ): bool {
	$l = $o->get_shipping_methods();
	return $l && ! array_filter( $l, fn( $x ) => 'local_pickup' !== $x->get_method_id() );
}

/** Curata si verifica un CUI romanesc (cifra de control). Intoarce cifrele sau '' daca e gresit. */
function mro_cui_valid( string $cui ): string {
	$c = preg_replace( '/^RO|\s|\./i', '', trim( $cui ) );
	if ( ! preg_match( '/^\d{2,10}$/', $c ) ) {
		return '';
	}
	$cheie = '753217532'; $baza = str_pad( substr( $c, 0, -1 ), 9, '0', STR_PAD_LEFT ); $s = 0;
	for ( $i = 0; $i < 9; $i++ ) {
		$s += (int) $baza[ $i ] * (int) $cheie[ $i ];
	}
	return ( ( $s * 10 ) % 11 ) % 10 === (int) substr( $c, -1 ) ? $c : '';
}

/** O data din baza de date (UTC), la ora magazinului si cu luna in romana: „24 dec. 2026, 19:20”. */
function mro_data_gmt( string $d, string $f = 'j M Y, H:i' ): string { return $d ? (string) wp_date( $f, (int) strtotime( "$d UTC" ) ) : ''; }

/** Numar cu substantiv: „1 produs”, „5 produse”, „20 de produse”. In alta limba fara „de”, ca traducerea sa gaseasca substantivul. */
function mro_cate( int $n, string $unu, string $multe ): string {
	if ( 'ro' !== mro_limba() ) { return $n . ' ' . ( 1 === $n ? $unu : $multe ); }
	$r = abs( $n ) % 100;
	return $n . ( 1 === $n ? " $unu" : ( 0 === $n || ( $r > 0 && $r < 20 ) ? " $multe" : " de $multe" ) );
}

/** Un dosar pentru fisiere care nu sunt ale oricui: preturi de cumparare, borderouri. Are nume de neghicit, iar pe Apache nici nu se poate deschide din browser. */
function mro_dosar( string $nume ): string {
	$d = (string) get_option( "mro_{$nume}_dosar" ); if ( ! $d ) { $d = strtolower( wp_generate_password( 20, false ) ); update_option( "mro_{$nume}_dosar", $d, false ); }
	$c = wp_upload_dir( null, false )['basedir'] . "/magazin-ro/$nume-$d"; if ( ! is_dir( $c ) && wp_mkdir_p( $c ) ) { file_put_contents( "$c/index.html", '' ); file_put_contents( "$c/.htaccess", "Require all denied\n" ); } return $c; // phpcs:ignore
}

function mro_nou_token( int $n = 32 ): string {
	return bin2hex( random_bytes( intdiv( $n, 2 ) ) );
}

/** Link sigur din email: semnat, fara date personale in adresa. */
function mro_semneaza( string $ce ): string {
	return substr( hash_hmac( 'sha256', $ce, wp_salt( 'auth' ) ), 0, 24 );
}

/**
 * Un secret scris in panou (cheia unui program de facturare). Se tine criptat cu sarurile din wp-config.php si cu domeniul magazinului: o copie a
 * bazei de date, restaurata in alta parte sau pusa pe un site de probe, nu il poate citi, deci nu poate trimite nimic in numele firmei.
 */
function mro_secret_cheie(): string {
	return hash( 'sha256', wp_salt( 'secure_auth' ) . '|' . preg_replace( '/^www\./', '', strtolower( (string) wp_parse_url( (string) get_option( 'home' ), PHP_URL_HOST ) ) ), true );
}
function mro_ascunde( string $t ): string {
	if ( '' === $t ) { return ''; } $n = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
	return 'c1:' . base64_encode( $n . sodium_crypto_secretbox( $t, $n, mro_secret_cheie() ) ); // phpcs:ignore
}
/** Textul initial sau '' daca nu se poate citi: alt domeniu, alte saruri, text stricat. */
function mro_dezvaluie( string $t ): string {
	$b = str_starts_with( $t, 'c1:' ) ? (string) base64_decode( substr( $t, 3 ), true ) : ''; $n = SODIUM_CRYPTO_SECRETBOX_NONCEBYTES; // phpcs:ignore
	return strlen( $b ) > $n + SODIUM_CRYPTO_SECRETBOX_MACBYTES ? (string) sodium_crypto_secretbox_open( substr( $b, $n ), substr( $b, 0, $n ), mro_secret_cheie() ) : '';
}

// Traduceri din WooCommerce care suna nefiresc. Textul butonului final e cerut de OUG 34/2014, art. 8.
add_filter( 'gettext_woocommerce', fn( $t, $o ) => array( 'Product' => 'Produs', 'Cart totals' => 'Total coș', 'Billing details' => 'Datele tale', 'Returning customer?' => 'Ai deja cont?', 'Click here to login' => 'Autentifică-te', 'Have a coupon?' => 'Ai un cupon?', 'Click here to enter your code' => 'Scrie codul', 'Place order' => 'Comandă cu obligație de plată', 'Additional information' => 'Alte informații', 'Ship to a different address?' => 'Livrăm la altă adresă?', 'Create an account?' => 'Vreau și cont', 'privacy policy' => 'politica de confidențialitate', 'terms and conditions' => 'termenii și condițiile', 'Change status to on-hold' => 'Schimbă starea în așteptare', 'Change status to processing' => 'Schimbă starea în procesare' )[ $o ] ?? $t, 9, 2 );

// Un procesator de plati isi poate pune alt text pe buton („Proceed to…”); ramane cel cerut de lege.
add_filter( 'woocommerce_available_payment_gateways', function ( $l ) { foreach ( $l as $g ) { $g->order_button_text = ''; } return $l; }, 99 );

// „Refund” e tradus ca butonul din panou („Rambursează”), dar clientul il vede in totalurile comenzii, pentru bani deja primiti inapoi.
add_filter( 'woocommerce_get_order_item_totals', function ( $r ) { foreach ( $r as $k => $x ) { if ( str_starts_with( (string) $k, 'refund_' ) && 'Rambursează:' === ( $x['label'] ?? '' ) ) { $r[ $k ]['label'] = 'Rambursat:'; } } return $r; } );

// „Plătești la livrare” nu are ce cauta in emailul unei comenzi anulate, rambursate sau deja platite curierului.
add_action( 'woocommerce_email_before_order_table', function ( $o ) {
	$fara = $o->has_status( array( 'cancelled', 'refunded', 'failed', 'refuzata', 'returnata' ) ) || 'ajuns' === mro_fel_email( $o );
	foreach ( $GLOBALS['wp_filter']['woocommerce_email_before_order_table']->callbacks as $l ) { foreach ( $l as $x ) { $g = is_array( $x['function'] ) ? $x['function'][0] : null; if ( $g instanceof WC_Gateway_COD ) { $g->instructions = $fara ? '' : $g->get_option( 'instructions' ); } } }
}, 1 );

/** Formularul-tip din anexa OUG 34/2014, partea B, cu datele vanzatorului si, in email, cu cele ale comenzii. */
function mro_formular_tip( ?WC_Order $o = null ): string {
	$c = implode( ', ', array_filter( array_map( 'mro_firma', array( 'denumire', 'sediu', 'telefon', 'email' ) ) ) ); $gol = ' ______________________________';
	$r = array(
		'Către: ' . $c, 'Vă informez/Vă informăm (*) prin prezenta cu privire la retragerea mea/noastră (*) din contractul referitor la vânzarea următoarelor produse (*)/prestarea următoarelor servicii (*):' . $gol,
		'Comandate la data (*)/primite la data (*):' . ( $o && $o->get_date_created() ? ' ' . wc_format_datetime( $o->get_date_created() ) . ' (comanda ' . $o->get_order_number() . ')' : $gol ),
		'Numele consumatorului (consumatorilor):' . $gol, 'Adresa consumatorului (consumatorilor):' . $gol, 'Semnătura consumatorului (consumatorilor) (doar în cazul în care acest formular este notificat pe hârtie):' . $gol, 'Data:' . $gol,
	);
	return '<p><em>Prezentul formular se trimite înapoi completat doar dacă doriți să vă retrageți din contract.</em></p><ul><li>' . implode( '</li><li>', array_map( 'esc_html', $r ) ) . '</li></ul><p>(*) Se șterge mențiunea care nu se potrivește.</p>';
}
