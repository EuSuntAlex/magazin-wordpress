<?php
/**
 * eMAG Marketplace simulat, dupa documentatia lor publica (API 4.4.9, 19 septembrie 2025) si dupa cererile din conectorii publici; un cont adevarat nu avem.
 * Refuza ce scrie acolo ca refuza: campuri necunoscute, pret in afara limitelor, treceri de stare nepermise, o comanda trimisa inapoi fara toate campurile ei.
 * Starea sta intr-o optiune, ca sa fie aceeasi si in paginile cerute de la server, unde il incarca un mu-plugin scris de proba.
 */
defined( 'ABSPATH' ) || exit;

final class Emag_Fals {
	const CULORI = array( 'Alb', 'Albastru', 'Verde', 'Galben', 'Rosu', 'Roz', 'Negru' );
	const OFERTA = array( 'id', 'sale_price', 'recommended_price', 'min_sale_price', 'max_sale_price', 'currency_type', 'stock', 'handling_time', 'vat_id', 'status' );
	const PRODUS = array( 'category_id', 'vendor_category_id', 'part_number', 'part_number_key', 'source_language', 'name', 'brand', 'description', 'url', 'warranty', 'images', 'force_images_download', 'characteristics', 'family', 'ean', 'attachments', 'emag_club', 'safety_information', 'manufacturer', 'eu_representative', 'green_tax', 'start_date' );

	public static function stare(): array { global $wpdb; $v = $wpdb->get_var( "SELECT option_value FROM $wpdb->options WHERE option_name='emag_fals'" ); return $v ? (array) json_decode( $v, true ) : self::gol(); }
	public static function scrie( array $s ): void { global $wpdb; $wpdb->query( $wpdb->prepare( "INSERT INTO $wpdb->options (option_name, option_value, autoload) VALUES ('emag_fals', %s, 'off') ON DUPLICATE KEY UPDATE option_value=VALUES(option_value)", wp_json_encode( $s, JSON_UNESCAPED_UNICODE ) ) ); }
	/** Cat citeste, schimba si scrie starea, nimeni altcineva nu o atinge: testul si sarcinile programate ale serverului merg deodata, iar altfel o comanda pusa de test s-ar pierde. */
	private static function singur( callable $f ) { global $wpdb; $wpdb->get_var( "SELECT GET_LOCK('emag_fals', 30)" ); try { return $f(); } finally { $wpdb->get_var( "SELECT RELEASE_LOCK('emag_fals')" ); } }
	/** Schimba ceva in starea lui: valorile date sau ce intoarce functia. */
	public static function pune( $x ): void { self::singur( function () use ( $x ) { $s = self::stare(); self::scrie( is_callable( $x ) ? $x( $s ) : $x + $s ); } ); }
	public static function sterge(): void { global $wpdb; $wpdb->query( "DELETE FROM $wpdb->options WHERE option_name='emag_fals'" ); }
	/** Cererile facute de la ultima uitare, doar cele catre $cale: [ [cale, date, fel], … ]. */
	public static function cereri( string $cale = '' ): array { return array_values( array_filter( self::stare()['cereri'], fn( $c ) => '' === $cale || str_starts_with( $c[0], $cale ) ) ); }
	public static function uita(): void { self::pune( array( 'cereri' => array() ) ); }
	public static function oferta( int $id ): array { return self::stare()['oferte'][ $id ] ?? array(); }
	public static function comanda_lui( int $id ): array { return self::stare()['comenzi'][ $id ] ?? array(); }

	private static function gol(): array {
		return array(
			'user' => 'magazin@firma.test', 'parola' => 'parola-emag', 'ip' => 1, 'cum' => '', 'forma' => 'dict', 'cereri' => array(), 'nr' => 391000000, 'oferte' => array(), 'comenzi' => array(), 'rma' => array(), 'awb' => array(), 'atasamente' => array(), 'refuza' => array(),
			'tva' => array( array( 'vat_id' => 6, 'vat_rate' => '21' ), array( 'vat_id' => 7, 'vat_rate' => '11' ), array( 'vat_id' => 5, 'vat_rate' => '0' ) ),
			'catalog' => array(
				'5901234123457' => array( 'part_number_key' => 'DAEAN1BBM', 'product_name' => 'Vază ceramică Sferă, alb', 'brand_name' => 'Humă', 'doc_category_id' => 1315, 'category_name' => 'Vaze', 'allowed_to_add_offer' => true ),
				'5901234123464' => array( 'part_number_key' => 'DAOPRITBM', 'product_name' => 'Produs de marcă', 'brand_name' => 'Marcă protejată', 'doc_category_id' => 1315, 'category_name' => 'Vaze', 'allowed_to_add_offer' => false ),
			),
		);
	}
	private static function categorii(): array {
		$cul = array( 'id' => 9, 'name' => 'Culoare', 'type_id' => 11, 'display_order' => 1, 'is_mandatory' => 1, 'is_filter' => 1, 'allow_new_value' => 0, 'values' => self::CULORI ); $mat = array( 'id' => 10, 'name' => 'Material', 'type_id' => 11, 'display_order' => 2, 'is_mandatory' => 1, 'is_filter' => 1, 'allow_new_value' => 1, 'values' => array( 'Ceramica', 'Sticla' ) ); $inalt = array( 'id' => 11, 'name' => 'Inaltime', 'type_id' => 2, 'display_order' => 3, 'is_mandatory' => 0, 'is_filter' => 0, 'allow_new_value' => 1, 'values' => array() );
		$b = array( 'is_ean_mandatory' => 0, 'is_warranty_mandatory' => 1, 'characteristics' => array(), 'family_types' => array() ); $fam = array( array( 'id' => 97, 'name' => 'Culoare', 'characteristics' => array( array( 'characteristic_id' => 9, 'characteristic_family_type_id' => 1, 'is_foldable' => 1, 'display_order' => 1 ) ) ) );
		return array(
			100  => array( 'id' => 100, 'name' => 'Casă și grădină', 'is_allowed' => 0, 'parent_id' => null ) + $b,
			1315 => array( 'id' => 1315, 'name' => 'Vaze', 'is_allowed' => 1, 'parent_id' => 100, 'characteristics' => array( $cul, $mat, $inalt ), 'family_types' => $fam ) + $b,
			1320 => array( 'id' => 1320, 'name' => 'Boluri', 'is_allowed' => 1, 'parent_id' => 100, 'is_ean_mandatory' => 1, 'characteristics' => array( $mat ) ) + $b,
			1400 => array( 'id' => 1400, 'name' => 'Căni', 'is_allowed' => 0, 'parent_id' => 100, 'characteristics' => array( $cul ) ) + $b,
		);
	}
	private static function timpi(): array { return array( 0, 1, 2, 3, 5, 7, 14, 30 ); }

	/** O comanda noua pe eMAG; ce e in $x inlocuieste ce are de obicei, iar $client datele cumparatorului. Da numarul ei. */
	public static function comanda( array $randuri, array $x = array(), array $client = array() ): int { return self::singur( fn() => self::comanda_noua( $randuri, $x, $client ) ); }
	private static function comanda_noua( array $randuri, array $x, array $client ): int {
		$s = self::stare(); $id = ++$s['nr']; $acum = wp_date( 'Y-m-d H:i:s' ); $l = array(); foreach ( $randuri as $i => $r ) { $l[] = $r + array( 'id' => $id * 10 % 100000000 + $i, 'mkt_id' => 5000 + $i, 'name' => 'Produs eMAG', 'status' => 1, 'ext_part_number' => '', 'part_number' => 'PNK' . $i, 'currency' => 'RON', 'created' => $acum, 'modified' => $acum, 'product_voucher_split' => array(), 'recycle_warranties' => array(), 'details' => null, 'serial_numbers' => '' ); }
		$s['comenzi'][ $id ] = $x + array(
			'id' => $id, 'vendor_name' => 'Humă', 'status' => 1, 'is_complete' => 1, 'type' => 3, 'payment_mode_id' => 1, 'detailed_payment_method' => 'Ramburs la curier', 'delivery_mode' => 'courier', 'details' => array( 'locker_id' => '', 'locker_name' => '', 'locker_delivery_eligible' => 1 ), 'date' => $acum, 'modified' => $acum, 'payment_status' => 0, 'cashed_co' => 0, 'cashed_cod' => 0,
			'shipping_tax' => '19.9900', 'shipping_tax_voucher_split' => array(), 'products' => $l, 'attachments' => array(), 'vouchers' => array(), 'is_storno' => false, 'reason_cancellation' => null, 'enforced_vendor_courier_accounts' => null, 'observation' => '',
			'customer' => $client + array( 'id' => 12556, 'mkt_id' => 312556, 'name' => 'Ioana Marinescu', 'company' => 'Ioana Marinescu', 'gender' => 'F', 'code' => '', 'email' => 'a1b2c3@emag.ro', 'phone_1' => '0722000999', 'phone_2' => '', 'phone_3' => '', 'registration_number' => '', 'bank' => '', 'iban' => '', 'fax' => '', 'legal_entity' => 0, 'is_vat_payer' => 0, 'billing_name' => 'Ioana Marinescu', 'billing_phone' => '0722000999', 'billing_country' => 'RO', 'billing_suburb' => 'Cluj', 'billing_city' => 'Cluj-Napoca', 'billing_locality_id' => 77, 'billing_street' => 'Str. Horea 5', 'billing_postal_code' => '400174', 'shipping_contact' => 'Ioana Marinescu', 'shipping_phone' => '0722000999', 'shipping_country' => 'RO', 'shipping_suburb' => 'Cluj', 'shipping_city' => 'Cluj-Napoca', 'shipping_locality_id' => 77, 'shipping_street' => 'Str. Horea 5', 'shipping_postal_code' => '400174' ),
		);
		self::scrie( $s ); return $id;
	}
	/** Un rand de comanda, cu pretul de pe site (cu TVA). */
	public static function rand( int $produs, int $cate, float $pret, float $tva = 21, array $x = array() ): array { return $x + array( 'product_id' => $produs, 'quantity' => $cate, 'initial_qty' => $cate, 'storno_qty' => 0, 'sale_price' => number_format( $pret / ( 1 + $tva / 100 ), 4, '.', '' ), 'vat' => number_format( $tva / 100, 4, '.', '' ) ); }
	/** eMAG schimba ceva la o comanda. */
	public static function schimba( int $id, $x ): void { self::pune( function ( $s ) use ( $id, $x ) { $s['comenzi'][ $id ] = array( 'modified' => wp_date( 'Y-m-d H:i:s' ) ) + ( is_callable( $x ) ? $x( $s['comenzi'][ $id ] ) : $x + $s['comenzi'][ $id ] ); return $s; } ); }

	private static function da( $rez, bool $eroare = false, array $mesaje = array(), int $cod = 200 ): array { return self::corp( $cod, (string) wp_json_encode( array( 'isError' => $eroare, 'messages' => $mesaje, 'errors' => array(), 'results' => $rez ) ) ); }
	private static function corp( int $cod, string $t ): array { return array( 'response' => array( 'code' => $cod, 'message' => '' ), 'headers' => array(), 'cookies' => array(), 'filename' => '', 'body' => $t ); }

	/** „pierde” => o cale: cererea se face, dar raspunsul ei nu mai ajunge la magazin. O singura data. */
	public static function raspunde( string $u, array $a ) {
		$p = (string) ( self::stare()['pierde'] ?? '' ); $r = self::singur( fn() => self::lucreaza( $u, $a ) ); if ( '' === $p || ! str_contains( $u, $p ) ) { return $r; } self::pune( array( 'pierde' => '' ) ); return new WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out' );
	}
	private static function lucreaza( string $u, array $a ) {
		$s = self::stare(); $m = $a['method'] ?? 'GET'; $cale = (string) wp_parse_url( $u, PHP_URL_PATH ); $cale = str_starts_with( $cale, '/api-3/' ) ? substr( $cale, 7 ) : ltrim( $cale, '/' ); parse_str( (string) wp_parse_url( $u, PHP_URL_QUERY ), $q );
		$json = str_starts_with( (string) ( $a['headers']['Content-Type'] ?? '' ), 'application/json' ); $b = $a['body'] ?? ''; if ( is_string( $b ) && ! $json ) { parse_str( $b, $b ); } $d = $json ? json_decode( (string) $b, true ) : ( isset( $b['data'] ) ? ( is_string( $b['data'] ) ? json_decode( $b['data'], true ) : $b['data'] ) : array() ); $d = is_array( $d ) ? $d : array();
		$s['cereri'][] = array( $cale, 'GET' === $m ? $q : $d, 'GET' === $m ? 'get' : ( $json ? 'json' : 'formular' ) ); $s['cereri'] = array_slice( $s['cereri'], -400 ); self::scrie( $s );
		$cum = $s['cum']; if ( is_array( $cum ) ) { $cum = str_starts_with( $cale, $cum[0] ) ? $cum[1] : ''; } // [cale, cum] = cade doar acolo
		if ( 'cade' === $cum ) { return new WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out' ); } if ( 429 === $cum ) { return self::corp( 429, '{"message":"API rate limit exceeded"}' ); } if ( is_int( $cum ) && $cum ) { return self::corp( $cum, '<html>Bad gateway</html>' ); }
		if ( ! $s['ip'] || 'Basic ' . base64_encode( $s['user'] . ':' . $s['parola'] ) !== ( $a['headers']['Authorization'] ?? '' ) ) { return self::da( array(), true, array( 'You are not allowed to use this API.' ), 403 ); }
		$citire = str_ends_with( $cale, '/read' ); $f = $citire && ! $json ? array() : $d; // la citiri, filtrele din formular nu se vad
		$pag = fn( array $l ) => array_slice( array_values( $l ), ( max( 1, (int) ( $f['currentPage'] ?? 1 ) ) - 1 ) * min( 100, (int) ( $f['itemsPerPage'] ?? 100 ) ), min( 100, (int) ( $f['itemsPerPage'] ?? 100 ) ) ); $in = fn( $v, $c ) => in_array( (int) $v, array_map( 'intval', (array) $c ), true );
		if ( 'vat/read' === $cale ) { return self::da( $s['tva'] ); } if ( 'handling_time/read' === $cale ) { return self::da( array_map( fn( $x ) => array( 'id' => $x, 'value' => $x, 'name' => "$x zile" ), self::timpi() ) ); }
		if ( 'courier_accounts/read' === $cale ) { return self::da( array( array( 'account_id' => 10667, 'account_display_name' => 'FAN, contul meu', 'courier_account_type' => 2, 'courier_name' => 'FAN Courier', 'courier_account_properties' => array( 0 ), 'status' => 1 ), array( 'account_id' => 20001, 'account_display_name' => 'Sameday easybox', 'courier_account_type' => 3, 'courier_name' => 'Sameday', 'courier_account_properties' => array( 0, 2 ), 'status' => 1 ), array( 'account_id' => 30001, 'account_display_name' => 'Doar retururi', 'courier_account_type' => 1, 'courier_name' => 'Cargus', 'courier_account_properties' => array( 0 ), 'status' => 1 ), array( 'account_id' => 40001, 'account_display_name' => 'Oprit', 'courier_account_type' => 2, 'courier_name' => 'DPD', 'courier_account_properties' => array( 0 ), 'status' => 0 ) ) ); }
		if ( 'addresses/read' === $cale ) { return self::da( array( array( 'address_id' => '45', 'address_type_id' => 1, 'country_code' => 'RO', 'suburb' => 'Cluj', 'city' => 'Turda', 'address' => 'Str. Retururilor 1', 'locality_id' => 80, 'zipcode' => '', 'is_default' => true ), array( 'address_id' => '46', 'address_type_id' => 2, 'country_code' => 'RO', 'suburb' => 'Cluj', 'city' => 'Cluj-Napoca', 'address' => 'Str. Depozitului 3', 'locality_id' => 77, 'zipcode' => '400500', 'is_default' => true ) ) ); }
		if ( 'locality/read' === $cale ) { $l = array( array( 'emag_id' => 77, 'name' => 'Cluj-Napoca', 'region1' => 'Transilvania', 'region2' => 'Cluj' ), array( 'emag_id' => 78, 'name' => 'Turda', 'region1' => 'Transilvania', 'region2' => 'Cluj' ), array( 'emag_id' => 90, 'name' => 'Turda', 'region1' => 'Moldova', 'region2' => 'Alt judet' ) ); return self::da( $pag( array_filter( $l, fn( $x ) => empty( $f['name'] ) || 0 === strcasecmp( $x['name'], $f['name'] ) ) ) ); }
		if ( 'category/read' === $cale ) { $c = self::categorii(); if ( ! empty( $f['id'] ) ) { return self::da( isset( $c[ (int) $f['id'] ] ) ? array( $c[ (int) $f['id'] ] ) : array() ); } return self::da( $pag( array_map( fn( $x ) => array_diff_key( $x, array( 'characteristics' => 1, 'family_types' => 1 ) ), $c ) ) ); }
		if ( 'documentation/find_by_eans' === $cale ) { $r = array(); foreach ( (array) ( $q['eans'] ?? array() ) as $e ) { $x = $s['catalog'][ $e ] ?? null; $a_noastra = $x ? (bool) array_filter( $s['oferte'], fn( $o ) => $o['part_number_key'] === $x['part_number_key'] ) : false; $r[ $e ] = array( 'products' => $x ? array( array( 'ean' => (string) $e, 'site_url' => 'https://www.emag.ro/x/pd/' . $x['part_number_key'], 'vendor_has_offer' => $a_noastra ) + $x ) : array() ); } return self::da( $r ); }
		if ( 'product_offer/read' === $cale ) { $l = array_filter( $s['oferte'], fn( $o ) => ( ! isset( $f['id'] ) || $in( $o['id'], $f['id'] ) ) && ( ! isset( $f['status'] ) || $in( $o['status'], $f['status'] ) ) ); return self::da( $pag( array_map( fn( $o ) => array_diff_key( $o, array( 'min' => 1, 'max' => 1 ) ), $l ) ) ); }
		if ( in_array( $cale, array( 'offer/save', 'product_offer/save' ), true ) ) { return self::scrie_oferte( $s, $d, 'offer/save' === $cale ); }
		if ( 'order/read' === $cale ) {
			$l = array_filter( $s['comenzi'], fn( $o ) => $in( $o['type'], $f['type'] ?? 3 ) && ( ! isset( $f['id'] ) || $in( $o['id'], $f['id'] ) ) && ( ! isset( $f['status'] ) || $in( $o['status'], $f['status'] ) ) && ( ! isset( $f['modifiedAfter'] ) || $o['modified'] >= $f['modifiedAfter'] ) && ( ! isset( $f['modifiedBefore'] ) || $o['modified'] <= $f['modifiedBefore'] ) ); krsort( $l ); return self::da( $pag( $l ) );
		}
		if ( preg_match( '~^order/acknowledge/(\d+)$~', $cale, $x ) ) {
			$id = (int) $x[1]; if ( ( $s['ack'] ?? '' ) === 'get' && 'GET' !== $m ) { return self::corp( 404, '{"message":"Invalid URL"}' ); } if ( 1 !== ( $s['comenzi'][ $id ]['status'] ?? 0 ) ) { return self::da( array(), true, array( 'Order cannot be acknowledged' ) ); }
			if ( ! empty( $s['la_ack'] ) ) { $s['comenzi'][ $id ] = $s['la_ack'] + $s['comenzi'][ $id ]; $s['la_ack'] = null; } else { $s['comenzi'][ $id ]['status'] = 2; } $s['comenzi'][ $id ]['modified'] = wp_date( 'Y-m-d H:i:s' ); self::scrie( $s ); return self::da( array() ); // „la_ack”: clientul a schimbat sau a anulat comanda chiar inainte
		}
		if ( 'order/save' === $cale ) { return self::scrie_comenzi( $s, $d ); }
		if ( 'order/attachments/save' === $cale ) {
			foreach ( array_is_list( $d ) ? $d : array( $d ) as $x ) { if ( empty( $x['order_id'] ) || ! isset( $s['comenzi'][ $x['order_id'] ] ) || empty( $x['order_type'] ) || mb_strlen( $x['name'] ?? '' ) > 60 || ! preg_match( '~^https?://.+\.pdf$~', $x['url'] ?? '' ) ) { return self::da( array(), true, array( 'Invalid attachment' ) ); } $s['atasamente'][] = $x; $s['comenzi'][ $x['order_id'] ]['attachments'][] = $x; } self::scrie( $s ); return self::da( array() );
		}
		if ( 'awb/save' === $cale ) { return self::scrie_awb( $s, $d ); }
		if ( 'awb/read' === $cale && in_array( (int) ( $f['emag_id'] ?? 0 ), $s['awb_refuza'] ?? array(), true ) ) { return self::da( array(), true, array( 'AWB not found' ) ); }
		if ( 'awb/read' === $cale ) { $l = array_filter( $s['awb'], fn( $x ) => $in( $x['emag_id'], $f['emag_id'] ?? $x['emag_id'] ) && $in( $x['reservation_id'], $f['reservation_id'] ?? $x['reservation_id'] ) ); if ( ! empty( $s['awb_toate'] ) ) { $l = $s['awb']; } if ( ! empty( $s['awb_fara_comanda'] ) ) { $l = array_map( fn( $x ) => array_diff_key( $x, array( 'order_id' => 1 ) ), $l ); } return self::da( $pag( $l ) ); } // „awb_toate”: nu tine cont de filtru; „awb_fara_comanda”: fara numarul comenzii
		if ( 'awb/read_pdf' === $cale ) { return isset( $s['awb'][ $q['emag_id'] ?? 0 ] ) ? self::corp( 200, "%PDF-1.4 eticheta {$q['emag_id']} " . ( $q['awb_format'] ?? '' ) ) : self::corp( 404, '{"message":"AWB not found"}' ); }
		if ( 'rma/read' === $cale ) { return self::da( $pag( $s['rma'] ) ); }
		return self::corp( 404, '{"message":"Invalid URL"}' );
	}

	/** Raspunsul la o lista de produse, in una dintre cele trei forme vazute la eMAG: pe id („dict”), ca lista de randuri, sau cu eroarea in afara, si atunci nu s-a salvat nimic. */
	private static function scrie_oferte( array $s, array $d, bool $usor ): array {
		if ( ! array_is_list( $d ) ) { return self::da( array(), true, array( 'Data should be a list' ) ); } if ( count( $d ) > 50 ) { return self::da( array(), true, array( 'Maximum input vars of 4000 exceeded' ), 400 ); } $r = array(); $o = $s['oferte'];
		foreach ( $d as $x ) { $id = (int) ( $x['id'] ?? 0 ); $e = $s['refuza'][ $id ] ?? array(); $nou = array(); if ( ! $e ) { list( $e, $nou ) = $usor ? self::usor( $s, $x, $o[ $id ] ?? null ) : self::greu( $s, $o, $x, $o[ $id ] ?? null ); } $r[ $id ] = $e; if ( ! $e ) { $o[ $id ] = $nou; } }
		$rele = array_filter( $r );
		if ( 'afara' === $s['forma'] ) { if ( $rele ) { $m = array(); foreach ( $rele as $id => $e ) { $m[] = implode( ' ', $e ) . " - Product id: $id"; } return self::da( array(), true, $m ); } $s['oferte'] = $o; self::scrie( $s ); return self::da( array() ); }
		$s['oferte'] = $o; self::scrie( $s ); $rez = array(); foreach ( $r as $id => $e ) { $y = array( 'isError' => (bool) $e, 'messages' => $e ?: array( "Offer $id updated successfully" ) ); if ( 'lista' === $s['forma'] ) { $rez[] = array( 'id' => $id ) + $y; } else { $rez[ $id ] = $y; } } return self::da( $rez );
	}
	private static function preturi( array $s, array $x, array $y ): array {
		$e = array(); $p = (float) ( $x['sale_price'] ?? $y['sale_price'] ?? 0 ); $min = (float) ( $x['min_sale_price'] ?? $y['min'] ?? 0 ); $max = (float) ( $x['max_sale_price'] ?? $y['max'] ?? 0 );
		if ( isset( $x['sale_price'] ) && ( $p <= 0 || strlen( (string) strrchr( (string) $x['sale_price'], '.' ) ) > 5 ) ) { $e[] = 'Invalid sale price'; } if ( $min > 0 && $p < $min || $max > 0 && $p > $max ) { $e[] = "Sale price $p is not between $min and $max"; } if ( isset( $x['recommended_price'] ) && $x['recommended_price'] <= $p ) { $e[] = 'Recommended price must be greater than sale price'; }
		if ( isset( $x['currency_type'] ) && ! in_array( $x['currency_type'], array( 'EUR', 'PLN' ), true ) ) { $e[] = 'Invalid currency'; } // cheia se trimite doar cand moneda e alta decat a tarii
		if ( isset( $x['vat_id'] ) && ! in_array( (int) $x['vat_id'], array_column( $s['tva'], 'vat_id' ), true ) ) { $e[] = 'Invalid VAT'; } if ( isset( $x['status'] ) && ! in_array( (int) $x['status'], array( 0, 1, 2 ), true ) ) { $e[] = 'Invalid status'; }
		foreach ( $x['stock'] ?? array() as $w ) { if ( 1 !== ( $w['warehouse_id'] ?? 0 ) || ! is_int( $w['value'] ?? null ) || $w['value'] < 0 || $w['value'] > 65535 ) { $e[] = 'Stock should be 0 or more'; } } foreach ( $x['handling_time'] ?? array() as $w ) { if ( 1 !== ( $w['warehouse_id'] ?? 0 ) || ! in_array( $w['value'] ?? -1, self::timpi(), true ) ) { $e[] = 'Invalid handling time'; } } return $e;
	}
	private static function aduna( array $y, array $x ): array {
		foreach ( array( 'sale_price', 'recommended_price', 'vat_id', 'status', 'name', 'brand', 'part_number', 'part_number_key', 'category_id', 'description', 'url', 'warranty', 'images', 'characteristics', 'family', 'ean', 'safety_information', 'manufacturer', 'eu_representative', 'green_tax' ) as $k ) { if ( isset( $x[ $k ] ) ) { $y[ $k ] = $x[ $k ]; } }
		if ( isset( $x['stock'] ) ) { $y['general_stock'] = $y['estimated_stock'] = $x['stock'][0]['value']; } if ( isset( $x['handling_time'] ) ) { $y['handling_time'] = $x['handling_time']; } foreach ( array( 'min' => 'min_sale_price', 'max' => 'max_sale_price' ) as $k => $v ) { if ( isset( $x[ $v ] ) ) { $y[ $k ] = $x[ $v ]; } } return $y;
	}
	private static function usor( array $s, array $x, ?array $y ): array {
		if ( ! $y ) { return array( array( 'Offer does not exist' ), array() ); } $e = array_map( fn( $k ) => "Unknown key $k", array_diff( array_keys( $x ), self::OFERTA ) ); $e = array_merge( $e, self::preturi( $s, $x, $y ) ); return array( $e, self::aduna( $y, $x ) );
	}
	private static function greu( array $s, array $o, array $x, ?array $y ): array {
		$e = array_map( fn( $k ) => "Unknown key $k", array_diff( array_keys( $x ), self::OFERTA, self::PRODUS ) ); $e = array_merge( $e, self::preturi( $s, $x, $y ?? array() ) ); $id = (int) ( $x['id'] ?? 0 ); if ( $id < 1 || $id > 16777215 ) { $e[] = 'Invalid id'; }
		if ( ! $y ) { foreach ( array( 'name', 'sale_price', 'min_sale_price', 'max_sale_price', 'vat_id', 'stock', 'handling_time', 'status', 'warranty' ) as $k ) { if ( ! isset( $x[ $k ] ) || '' === $x[ $k ] ) { $e[] = "Missing $k"; } } }
		if ( mb_strlen( $x['name'] ?? '' ) > 255 || strlen( $x['part_number'] ?? '' ) > 25 || preg_match( '/[ ,;]/', $x['part_number'] ?? '' ) ) { $e[] = 'Name or part number too long'; } foreach ( $x['manufacturer'] ?? array() as $f ) { if ( empty( $f['name'] ) || empty( $f['address'] ) || ! is_email( $f['email'] ?? '' ) ) { $e[] = 'Invalid manufacturer'; } }
		foreach ( $o as $i => $z ) { if ( $i !== $id && ! empty( $x['part_number'] ) && $z['part_number'] === $x['part_number'] ) { $e[] = 'Part number already used'; } if ( $i !== $id && array_intersect( (array) ( $x['ean'] ?? array() ), (array) $z['ean'] ) ) { $e[] = 'EAN already used on another product'; } }
		$baza = $y ?? array( 'id' => $id, 'part_number_key' => 'DN' . $id . 'BM', 'part_number' => '', 'ean' => array(), 'ownership' => 1, 'recommended_price' => null, 'currency' => 'RON', 'number_of_offers' => 1, 'buy_button_rank' => 1, 'validation_status' => array( array( 'value' => 1, 'description' => 'New', 'errors' => null ) ), 'offer_validation_status' => array( 'value' => 1, 'description' => 'Saleable' ) );
		if ( isset( $x['part_number_key'] ) ) {
			$c = array_filter( $s['catalog'], fn( $z ) => $z['part_number_key'] === $x['part_number_key'] ); if ( ! $c ) { $e[] = 'Invalid part number key'; } if ( isset( $x['ean'] ) ) { $e[] = 'Send either ean or part_number_key'; } if ( ! $y && array_filter( $o, fn( $z ) => $z['part_number_key'] === $x['part_number_key'] ) ) { $e[] = 'You already hold an offer associated with this PNK'; } $baza['ownership'] = 2; $baza['validation_status'] = array( array( 'value' => 9, 'description' => 'Approved', 'errors' => null ) );
		} else {
			$cat = self::categorii()[ (int) ( $x['category_id'] ?? 0 ) ] ?? null; if ( ! $cat || ! $cat['is_allowed'] ) { return array( array_merge( $e, array( 'Category not allowed' ) ), array() ); } foreach ( array( 'brand', 'part_number' ) as $k ) { if ( empty( $x[ $k ] ) ) { $e[] = "Missing $k"; } } if ( $cat['is_ean_mandatory'] && empty( $x['ean'] ) ) { $e[] = 'EAN is mandatory'; }
			$are = array(); foreach ( $x['characteristics'] ?? array() as $c ) { $are[ (int) $c['id'] ][] = $c['value']; } foreach ( $cat['characteristics'] as $c ) { if ( $c['is_mandatory'] && empty( $are[ $c['id'] ] ) ) { $e[] = "Characteristic {$c['name']} is mandatory"; } if ( ! $c['allow_new_value'] ) { foreach ( $are[ $c['id'] ] ?? array() as $v ) { if ( ! in_array( $v, $c['values'], true ) ) { $e[] = "Value $v is not allowed for {$c['name']}"; } } } } if ( array_diff( array_keys( $are ), array_column( $cat['characteristics'], 'id' ) ) ) { $e[] = 'Unknown characteristic'; }
			foreach ( $x['images'] ?? array() as $i ) { if ( ! preg_match( '~^https?://.+\.(jpe?g|png)$~i', $i['url'] ?? '' ) ) { $e[] = 'Invalid image ' . ( $i['url'] ?? '' ); } } foreach ( (array) ( $x['ean'] ?? array() ) as $c ) { if ( ! preg_match( '/^\d{6,14}$/', (string) $c ) ) { $e[] = 'Invalid EAN'; } }
			if ( ! empty( $s['fisa_gresita'] ) ) { $baza['validation_status'] = array( array( 'value' => 8, 'description' => 'Rejected documentation', 'errors' => array( 'Title is not according to the standard' ) ) ); }
			$fam = $x['family'] ?? array(); if ( ! empty( $fam['id'] ) && ! in_array( (int) ( $fam['family_type_id'] ?? 0 ), array_column( $cat['family_types'], 'id' ), true ) ) { $e[] = 'Invalid family'; } if ( $y && 9 === ( $y['validation_status'][0]['value'] ?? 0 ) ) { $baza['validation_status'] = array( array( 'value' => 11, 'description' => 'Update in validation', 'errors' => null ) ); }
		}
		return array( $e, self::aduna( $baza, $x ) );
	}
	private static function scrie_comenzi( array $s, array $d ): array {
		if ( ! array_is_list( $d ) || ! $d ) { return self::da( array(), true, array( 'Data should be a list' ) ); }
		foreach ( $d as $x ) {
			$id = (int) ( $x['id'] ?? 0 ); $o = $s['comenzi'][ $id ] ?? null; if ( ! $o ) { return self::da( array(), true, array( 'Order not found' ) ); } $lipsa = array_diff( array_keys( $o ), array_keys( $x ) ); if ( $lipsa ) { return self::da( array(), true, array( 'Missing fields: ' . implode( ', ', $lipsa ) ) ); }
			$din = $o['status']; $in = (int) $x['status']; $merge = array( 2 => array( 2, 3, 4, 0 ), 3 => array( 3, 4, 0 ), 4 => array( 3, 4, 0, 5 ), 0 => array( 0, 2, 3, 4 ) )[ $din ] ?? array(); if ( ! in_array( $in, $merge, true ) ) { return self::da( array(), true, array( "Order status cannot be changed from $din to $in" ) ); }
			if ( 0 === $in && empty( $x['reason_cancellation'] ) ) { return self::da( array(), true, array( 'Cancellation reason is mandatory' ) ); } $s['comenzi'][ $id ] = array( 'modified' => wp_date( 'Y-m-d H:i:s' ) ) + $x;
		} self::scrie( $s ); return self::da( array() );
	}
	private static function scrie_awb( array $s, array $d ): array {
		$e = array(); foreach ( array( 'order_id', 'sender', 'receiver', 'is_oversize', 'envelope_number', 'parcel_number', 'cod' ) as $k ) { if ( ! isset( $d[ $k ] ) ) { $e[] = "Missing $k"; } } $o = $s['comenzi'][ (int) ( $d['order_id'] ?? 0 ) ] ?? null; if ( ! $o ) { $e[] = 'Order not found'; }
		foreach ( array( 'sender', 'receiver' ) as $k ) { $y = $d[ $k ] ?? array(); foreach ( array( 'name', 'contact', 'phone1', 'locality_id', 'street' ) as $c ) { if ( empty( $y[ $c ] ) ) { $e[] = "Missing $k $c"; } } if ( ! preg_match( '/^\+?\d{8,11}$/', (string) ( $y['phone1'] ?? '' ) ) || mb_strlen( $y['name'] ?? '' ) < 3 || mb_strlen( $y['street'] ?? '' ) < 3 ) { $e[] = "Invalid $k"; } }
		if ( isset( $d['courier_account_id'] ) && ! in_array( (int) $d['courier_account_id'], array( 10667, 20001 ), true ) ) { $e[] = 'Invalid courier account'; } if ( $o && 'pickup' === $o['delivery_mode'] && ( $d['locker_id'] ?? '' ) !== $o['details']['locker_id'] ) { $e[] = 'Invalid locker'; } if ( ! ( ( $d['parcel_number'] ?? 0 ) + ( $d['envelope_number'] ?? 0 ) ) ) { $e[] = 'No parcels'; } if ( $e ) { return self::da( array(), true, $e ); }
		$id = 9755000 + count( $s['awb'] ) + 1; $nr = "2EMG$id"; $cont = 'pickup' === $o['delivery_mode'] ? 20001 : (int) ( $d['courier_account_id'] ?? 10667 );
		$s['awb'][ $id ] = array( 'emag_id' => $id, 'reservation_id' => $id + 500000, 'order_id' => $o['id'], 'type' => 3, 'weight' => $d['weight'] ?? 1, 'awb' => array( array( 'emag_id' => $id, 'awb_number' => $nr, 'awb_barcode' => "{$nr}001" ) ), 'status' => array( 'code' => 'REG', 'name' => 'Registered', 'description' => 'AWB registered' ), 'courier' => array( 'courier_account_id' => $cont, 'courier_name' => 20001 === $cont ? 'Sameday' : 'FAN Courier' ), 'cerut' => $d );
		$s['comenzi'][ $o['id'] ]['status'] = 4; $s['comenzi'][ $o['id'] ]['modified'] = wp_date( 'Y-m-d H:i:s' ); self::scrie( $s );
		return self::da( array( array( 'reservation_id' => $id + 500000, 'courier_name' => $s['awb'][ $id ]['courier']['courier_name'], 'awb' => empty( $s['awb_intarzie'] ) ? $s['awb'][ $id ]['awb'] : array() ) ) ); // „awb_intarzie”: da intai doar numarul rezervarii
	}
}
