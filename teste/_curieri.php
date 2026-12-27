<?php
/**
 * Inlocuitori pentru curieri: pluginurile Cargus, GLS si Packeta (doar ce atinge magazinul: metodele de livrare, optiunile, locul in care isi tin AWB-ul) si serverele Cargus, GLS si
 * FAN Courier. Scrisi de noi dupa felul in care se poarta cele adevarate, nu copiati din ele. Se vad doar cei trecuti in optiunea proba_curieri; ce raspund serverele se scrie in
 * proba_curieri_raspuns, iar cererile primite se aduna in proba_curieri_cereri. In paginile cerute de la server ii incarca un mu-plugin scris de curieri.php.
 */
namespace Packetery\Module {
	if ( in_array( 'packeta', (array) \get_option( 'proba_curieri', array() ), true ) && ! class_exists( __NAMESPACE__ . '\Plugin', false ) ) { class Plugin {} }
}
namespace {
	defined( 'ABSPATH' ) || exit;
	function curieri_falsi( string $k ): bool { return in_array( $k, (array) get_option( 'proba_curieri', array() ), true ); }
	/** Raspunsul pregatit de proba: curieri_raspuns( 'gls', 'cont' ). */
	function curieri_raspuns( string $k, string $ce, $rezerva = null ) { return ( (array) get_option( 'proba_curieri_raspuns', array() ) )[ $k ][ $ce ] ?? $rezerva; }

	if ( curieri_falsi( 'gls' ) ) { foreach ( array( 'ZONES', 'PARCEL_LOCKER_ZONES', 'PARCEL_SHOP_ZONES' ) as $x ) { defined( "GLS_SHIPPING_METHOD_{$x}_ID" ) || define( "GLS_SHIPPING_METHOD_{$x}_ID", 'gls_shipping_method_' . strtolower( $x ) ); } }
	if ( curieri_falsi( 'cargus' ) && ! class_exists( 'Cargus_Admin', false ) ) {
		class Cargus_Admin {
			/** Pluginul scrie AWB-ul in tabelul vechi de comenzi si, daca i-ai cerut asta in setari, schimba starea comenzii. */
			public static function cargus_create_awb( $id ) {
				$x = curieri_raspuns( 'cargus', 'face', 'bun' ); if ( 'bun' !== $x ) { return array( 'status' => 'error', 'message' => $x ); }
				update_option( 'proba_cargus_awb', 1 + (int) get_option( 'proba_cargus_awb' ) ); update_post_meta( $id, '_cargus_awb', (string) ( 1100000000 + $id ) ); $s = (string) ( get_option( 'woocommerce_cargus_settings' )['order_status_create_awb'] ?? '' ); if ( $s ) { wc_get_order( $id )->update_status( substr( $s, 3 ) ); } return array( 'status' => 'success' );
			}
		}
	}

	/** Metodele de livrare. Clasa WooCommerce nu exista inca atunci cand se incarca fisierul. */
	function curieri_falsi_metode(): void {
		if ( class_exists( 'Curier_Fals', false ) ) { return; }
		/** O metoda cu un singur pret, ca la pluginurile adevarate: pretul lor e fara TVA. */
		class Curier_Fals extends WC_Shipping_Method {
			const ID = ''; const PE_ZONA = true; const CU_INSTANTA = false;
			public function __construct( $i = 0 ) { parent::__construct( $i ); $this->id = static::ID; $this->instance_id = absint( $i ); $this->method_title = 'Curier de proba ' . static::ID; $this->supports = static::PE_ZONA ? array( 'shipping-zones' ) : array(); if ( static::PE_ZONA && static::CU_INSTANTA ) { $this->supports[] = 'instance-settings'; $this->supports[] = 'instance-settings-modal'; } $this->enabled = 'yes'; $this->title = 'Nume din plugin'; $this->tax_status = 'taxable'; }
			protected function rand(): array { return array( 'id' => $this->id, 'label' => $this->title, 'cost' => 77 ); }
			public function calculate_shipping( $p = array() ) { $this->add_rate( $this->rand() ); }
		}
		class Cargus_Fals extends Curier_Fals {
			const ID = 'cargus';
			public function __construct( $i = 0 ) { parent::__construct( $i ); $this->form_fields = array( 'apikey' => array( 'type' => 'text', 'title' => 'Cheia' ), 'username' => array( 'type' => 'text', 'title' => 'Utilizator' ), 'password' => array( 'type' => 'text', 'title' => 'Parola' ) ); $this->init_settings(); }
			// Fara pret fix, intreaba serverul lor; cand nu are raspuns, livrarea lipseste.
			public function calculate_shipping( $p = array() ) { $f = (string) ( get_option( 'woocommerce_' . static::ID . '_settings', array() )['fixed'] ?? '' ); if ( '' !== $f ) { $this->add_rate( array( 'cost' => (float) $f ) + $this->rand() ); } }
		}
		class Cargus_Fals_Punct extends Cargus_Fals { const ID = 'cargus_ship_and_go'; }
		class Gls_Fals extends Curier_Fals {
			const ID = 'gls_shipping_method_zones'; const CU_INSTANTA = true;
			public function __construct( $i = 0 ) { parent::__construct( $i ); $this->instance_form_fields = array( 'title' => array( 'type' => 'text', 'title' => 'Titlu', 'default' => 'GLS' ), 'shipping_price' => array( 'type' => 'text', 'title' => 'Pret', 'default' => '0' ) ); if ( static::PE_ZONA ) { $this->title = $this->get_instance_option( 'title' ); } }
		}
		class Gls_Fals_Locker extends Gls_Fals { const ID = 'gls_shipping_method_parcel_locker_zones'; }
		class Gls_Fals_Magazin extends Gls_Fals { const ID = 'gls_shipping_method_parcel_shop_zones'; }
		class Gls_Fals_Peste_Tot extends Gls_Fals { const ID = 'gls_shipping_method'; const PE_ZONA = false; }
		class Packeta_Falsa extends Curier_Fals {
			const ID = 'packeta_method_zpointro'; const CU_INSTANTA = true;
			// Un curier din lista lor apare doar daca e pornit si are un pret pentru greutatea cosului.
			public function calculate_shipping( $p = array() ) { $s = get_option( 'packetery_carrier_' . substr( static::ID, 15 ), array() ); $l = $s['weight_limits'] ?? array(); if ( ! empty( $s['active'] ) && $l && WC()->cart->get_cart_contents_weight() <= $l[0]['weight'] ) { $this->add_rate( array( 'id' => static::ID . ':' . $this->instance_id, 'cost' => $l[0]['price'] ) + $this->rand() ); } }
		}
		class Packeta_Falsa_Acasa extends Packeta_Falsa { const ID = 'packeta_method_590'; }
	}
	did_action( 'woocommerce_shipping_init' ) ? curieri_falsi_metode() : add_action( 'woocommerce_shipping_init', 'curieri_falsi_metode' );
	add_filter( 'woocommerce_shipping_methods', function ( $l ) {
		if ( curieri_falsi( 'cargus' ) ) { $l += array( 'cargus' => 'Cargus_Fals', 'cargus_ship_and_go' => 'Cargus_Fals_Punct' ); } if ( curieri_falsi( 'packeta' ) ) { $l += array( 'packeta_method_zpointro' => 'Packeta_Falsa' ) + ( curieri_raspuns( 'packeta', 'lista', true ) ? array( 'packeta_method_590' => 'Packeta_Falsa_Acasa' ) : array() ); }
		if ( curieri_falsi( 'gls' ) ) { $l += array( 'gls_shipping_method' => 'Gls_Fals_Peste_Tot', 'gls_shipping_method_zones' => 'Gls_Fals', 'gls_shipping_method_parcel_locker_zones' => 'Gls_Fals_Locker', 'gls_shipping_method_parcel_shop_zones' => 'Gls_Fals_Magazin' ); } return $l;
	} );

	/** Tabelele Packeta, doar cu coloanele citite de magazin. */
	function curieri_packeta_tabele(): void {
		global $wpdb; $wpdb->query( "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}packetery_order (id bigint unsigned NOT NULL PRIMARY KEY, carrier_id varchar(15) NOT NULL DEFAULT '', packet_id varchar(15) NULL, packet_status varchar(30) NULL)" ); $wpdb->query( "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}packetery_carrier (id int NOT NULL PRIMARY KEY, name varchar(255) NOT NULL, is_pickup_points tinyint NOT NULL, country varchar(255) NOT NULL, disallows_cod tinyint NOT NULL DEFAULT 0, max_weight float NOT NULL DEFAULT 30, available tinyint NOT NULL DEFAULT 1, deleted tinyint NOT NULL DEFAULT 0)" );
		$wpdb->query( "REPLACE INTO {$wpdb->prefix}packetery_carrier (id, name, is_pickup_points, country) VALUES (590,'RO Packeta la adresa',0,'ro'),(591,'RO Alt curier la adresa',0,'ro'),(592,'RO Puncte ale altcuiva',1,'ro'),(80,'CZ Curier',0,'cz')" );
	}

	// Serverele lor. Cererile se tin minte cu tot cu ce s-a trimis; parolele raman doar aici, in proba.
	add_filter( 'pre_http_request', function ( $r, $a, $u ) {
		if ( false !== $r ) { return $r; } $k = str_contains( $u, 'urgentcargus' ) ? 'cargus' : ( str_contains( $u, 'mygls' ) ? 'gls' : ( str_contains( $u, 'api.fancourier.ro' ) ? 'fan' : '' ) ); if ( ! $k ) { return $r; }
		wp_cache_delete( 'proba_curieri_cereri', 'options' ); $m = $a['method'] ?? 'GET'; $cale = (string) wp_parse_url( $u, PHP_URL_PATH ); $q = array(); wp_parse_str( (string) wp_parse_url( $u, PHP_URL_QUERY ), $q ); $d = is_string( $a['body'] ?? null ) ? json_decode( $a['body'], true ) : null;
		update_option( 'proba_curieri_cereri', array_merge( (array) get_option( 'proba_curieri_cereri', array() ), array( array( 'curier' => $k, 'metoda' => $m, 'cale' => $cale, 'q' => $q, 'corp' => $d, 'url' => $u, 'antete' => $a['headers'] ?? array() ) ) ), false );
		$da = fn( $c, int $cod = 200 ) => array( 'headers' => array(), 'cookies' => array(), 'filename' => null, 'response' => array( 'code' => $cod, 'message' => '' ), 'body' => is_string( $c ) && str_starts_with( $c, '%PDF' ) ? $c : wp_json_encode( $c ) ); $cade = new WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out' );
		$cont = curieri_raspuns( $k, 'cont', 'bun' ); if ( 'cade' === $cont ) { return $cade; } return ( 'curieri_server_' . $k )( $m, $cale, $q, $d, $a, $cont, $da, $cade );
	}, 99, 3 );

	function curieri_server_cargus( $m, $cale, $q, $d, $a, $cont, $da, $cade ) {
		if ( str_ends_with( $cale, '/LoginUser' ) ) { return 'bun' === $cont ? $da( 'jeton-de-proba' ) : $da( array( 'Error' => 'Invalid' ), 401 ); } if ( 'Bearer jeton-de-proba' !== ( $a['headers']['Authorization'] ?? '' ) ) { return $da( '', 401 ); } $n = (string) ( $q['barCode'] ?? '' );
		if ( 'DELETE' === $m ) { return curieri_raspuns( 'cargus', 'sterge', true ) ? $da( true ) : $da( 'AWB-ul e deja preluat', 400 ); } $x = curieri_raspuns( 'cargus', 'colete', array() )[ $n ] ?? null; if ( null === $x ) { return $da( array( 'message' => 'Not found' ), 404 ); }
		// Un AWB poate avea mai multe colete: [ [ [data, text], … ], … ].
		return $da( array_map( fn( $c ) => array( 'Code' => $n, 'Type' => 'Colet', 'Event' => array_map( fn( $e ) => array( 'Date' => $e[0], 'EventId' => crc32( $e[1] ) % 1000, 'Description' => $e[1], 'LocalityName' => 'CLUJ-NAPOCA' ), $c ) ), $x ) );
	}
	function curieri_server_gls( $m, $cale, $q, $d, $a, $cont, $da, $cade ) {
		if ( 'bun' !== $cont || 'proba' !== ( $d['Username'] ?? '' ) || array_values( unpack( 'C*', hash( 'sha512', 'parola-gls', true ) ) ) !== ( $d['Password'] ?? null ) ) { return $da( array( 'GetParcelListStatusesErrors' => array( array( 'ErrorCode' => 14, 'ErrorDescription' => 'Invalid credentials' ) ), 'ParcelList' => array() ) ); }
		$l = array(); $e = array(); foreach ( (array) ( $d['ParcelNumberList'] ?? array() ) as $n ) { $x = curieri_raspuns( 'gls', 'colete', array() )[ $n ] ?? null; if ( null === $x ) { $e[] = array( 'ErrorCode' => 4, 'ErrorDescription' => "Parcel $n not found" ); continue; } $l[] = array( 'ParcelNumber' => $n, 'ParcelStatusList' => array_map( fn( $s ) => array( 'StatusCode' => (string) $s[0], 'StatusDate' => '/Date(' . ( 1000 * strtotime( $s[1] ) ) . '+0200)/', 'StatusDescription' => $s[2], 'StatusInfo' => '', 'DepotCity' => 'Sibiu' ), $x ) ); }
		return $da( array( 'GetParcelListStatusesErrors' => $e, 'ParcelList' => $l ) );
	}
	/** Serverul FAN: jeton cu termen, localitati, FANbox-uri, AWB-uri tinute minte in proba_fan_awb. */
	function curieri_server_fan( $m, $cale, $q, $d, $a, $cont, $da, $cade ) {
		$nr = (int) get_option( 'proba_fan_jeton', 1 ); if ( '/login' === $cale ) { return 'bun' === $cont && 'proba' === ( $q['username'] ?? '' ) && 'p&r=la%1' === ( $q['password'] ?? '' ) ? $da( array( 'status' => 'success', 'data' => array( 'token' => "jeton-$nr", 'expiresAt' => '2026-12-31 00:00:00' ) ) ) : $da( array( 'status' => 'fail', 'message' => 'Unauthorized' ), 401 ); }
		if ( "Bearer jeton-$nr" !== ( $a['headers']['Authorization'] ?? '' ) ) { return $da( array( 'message' => 'Unauthenticated.' ), 401 ); } $facute = (array) get_option( 'proba_fan_awb', array() );
		switch ( "$m $cale" ) {
			case 'GET /reports/services': return $da( array( 'data' => array( array( 'id' => 1, 'name' => 'Standard' ), array( 'id' => 4, 'name' => 'Cont Colector' ), array( 'id' => 27, 'name' => 'FANbox' ) ) ) );
			case 'GET /reports/localities': return $da( array( 'data' => array_map( fn( $n ) => array( 'id' => crc32( $n ), 'name' => $n, 'county' => $q['county'], 'agency' => 'X' ), array( 'Cluj' => array( 'Cluj-Napoca', 'Turda', 'Dej', 'Floresti', 'Barlesti (Bistra)', 'Valea Ierii' ), 'Bistrita-Nasaud' => array( 'Bistrita' ) )[ $q['county'] ] ?? array() ) ) );
			case 'GET /reports/pickup-points':
				$f = fn( $id, $n, $j, $l, $s, $r = '' ) => array( 'id' => $id, 'name' => "FANbox $n", 'description' => $r, 'address' => array( 'county' => $j, 'locality' => $l, 'street' => $s, 'streetNo' => '', 'zipCode' => '400001', 'reference' => '' ), 'latitude' => '46.7', 'longitude' => '23.6', 'schedule' => array(), 'drawer' => array() );
				return $da( array( 'data' => curieri_raspuns( 'fan', 'puncte', true ) ? array( $f( 'FAN0001', 'Mărăști', 'Cluj', 'Cluj-Napoca', 'Str. Aurel Vlaicu 10', 'Lângă farmacie' ), $f( 'FAN0002', 'Gara', 'Cluj', 'Cluj-Napoca', 'Piața Gării 1' ), $f( 'FAN0003', 'Centru', 'Cluj', 'Turda', 'Piața Republicii 5' ), $f( 'FAN0004', 'Unirii', 'Bucuresti', 'Bucuresti', 'Bd. Unirii 7' ) ) : array() ) );
			case 'POST /intern-awb':
				$s = $d['shipments'][0] ?? array(); $ce = curieri_raspuns( 'fan', 'awb', 'bun' ); if ( 'cade' === $ce ) { return $cade; } if ( ! in_array( $ce, array( 'bun', 'cade-dupa' ), true ) ) { return $da( array( 'response' => array( array( 'awbNumber' => null, 'errors' => array( 'recipient.phone' => array( $ce ) ) ) ) ) ); }
				$n = 7000100000001 + count( $facute ); $facute[ $n ] = $s; update_option( 'proba_fan_awb', $facute, false ); return 'bun' === $ce ? $da( array( 'response' => array( array( 'awbNumber' => $n, 'tariff' => 17.35, 'vat' => 3.64, 'office' => 'Cluj', 'estimatedDeliveryTime' => 24, 'errors' => null ) ) ) ) : $cade;
			case 'GET /reports/awb': if ( 'cade' === curieri_raspuns( 'fan', 'borderou' ) ) { return $cade; } $l = array(); foreach ( $facute as $n => $s ) { $l[] = array( 'info' => array( 'awbNumber' => $n, 'content' => $s['info']['content'], 'cost' => 17.35 ) ); } return $da( array( 'data' => 1 === (int) $q['page'] ? $l : array() ) );
			case 'DELETE /awb': if ( isset( $facute[ $q['awb'] ] ) ) { unset( $facute[ $q['awb'] ] ); update_option( 'proba_fan_awb', $facute, false ); return $da( array( 'status' => 'success' ) ); } return $da( array( 'message' => 'AWB inexistent' ), 404 );
			case 'GET /awb/label': return $da( '%PDF-1.4 etichete ' . implode( ' ', (array) ( $q['awbs'] ?? array() ) ) );
			case 'POST /order': return curieri_raspuns( 'fan', 'comanda', true ) ? $da( array( 'status' => 'success', 'data' => array( 'orderId' => 55 ) ) ) : $da( array( 'message' => 'Date invalide', 'errors' => array( 'info.pickupHours' => array( 'Intervalul e prea scurt' ) ) ), 422 );
			case 'GET /reports/awb/tracking':
				$t = curieri_raspuns( 'fan', 'colete', array() ); $l = array(); foreach ( (array) ( $q['awb'] ?? array() ) as $n ) { if ( ! isset( $t[ $n ] ) ) { return $da( array( 'message' => "AWB $n invalid" ), 422 ); } $l[] = array( 'awbNumber' => $n, 'returnAwbNumber' => $t[ $n ]['retur'] ?? null, 'redirectionAwbNumber' => null, 'events' => array_map( fn( $e ) => array( 'id' => $e[0], 'name' => $e[2] ?? "Eveniment $e[0]", 'location' => 'Cluj', 'date' => $e[1] ), $t[ $n ]['ev'] ) ); } return $da( array( 'data' => $l ) );
		}
		return $da( array( 'message' => 'Not found' ), 404 );
	}
}
