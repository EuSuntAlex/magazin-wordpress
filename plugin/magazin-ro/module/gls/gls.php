<?php
/**
 * GLS, prin pluginul lor oficial (GLS Shipping for WooCommerce). Pluginul tine contul, harta cu lockere si etichetele; de aici vin pretul, numele si starea coletului.
 * Codurile de stare sunt din manualul MyGLS API; impartirea pe etape e a noastra, iar un cod care nu e aici nu schimba nimic.
 */
defined( 'ABSPATH' ) || exit;
if ( class_exists( 'MRO_Gls', false ) ) { return; }

final class MRO_Gls extends MRO_Curier {
	public string $cheie = 'gls'; public string $nume = 'GLS'; public string $plugin = 'gls-shipping-for-woocommerce'; public int $bucata = 50; public bool $arata_punct = true; public array $mete = array( '_gls_pickup_info' );
	const METODE = array( 'gls_shipping_method_zones' => 'acasa', 'gls_shipping_method_parcel_locker_zones' => 'punct', 'gls_shipping_method_parcel_shop_zones' => 'punct' );
	const ETAPE = array(
		'inregistrat' => array( 51, 52, 83, 84, 85 ),
		'drum'        => array( 1, 2, 3, 6, 7, 9, 10, 13, 21, 22, 24, 25, 26, 27, 37, 41, 46, 47, 53, 80, 86, 401, 402, 404, 420 ),
		'livrare'     => array( 4, 32 ),
		'punct'       => array( 8, 54, 55, 56, 97 ),
		'esuat'       => array( 11, 12, 14, 15, 16, 19, 33, 36, 38, 69 ),
		'adresa'      => array( 18, 20 ),
		'livrat'      => array( 5, 58, 92, 93 ),
		'refuzat'     => array( 17, 34, 35, 57, 68 ),
		'retur'       => array( 23, 40 ),
		'problema'    => array( 28, 29, 30, 31, 42, 43, 44, 75, 403 ),
	);

	public function e(): bool { return defined( 'GLS_SHIPPING_METHOD_ZONES_ID' ); }
	public function fel( string $l ): string { return self::METODE[ strtok( $l, ':' ) ] ?? ''; }
	public function metoda( string $fel ): string { return 'punct' === $fel ? 'gls_shipping_method_parcel_locker_zones' : 'gls_shipping_method_zones'; }
	public function instanta( string $fel, float $net ): array { return array( 'title' => $this->numele( $this->metoda( $fel ) ), 'shipping_price' => (string) $net ); }
	/** Lockerul si magazinul partener sunt doua livrari diferite: cu acelasi nume, clientul nu ar sti ce alege. */
	public function numele( string $l ): string { return 'gls_shipping_method_parcel_shop_zones' === strtok( $l, ':' ) ? 'Magazin partener GLS' : parent::numele( $l ); }
	/** Aceleasi livrari, dar fara zone: pluginul le arata peste tot, cu preturile lui. */
	public function in_plus( string $l ): bool { return in_array( strtok( $l, ':' ), array( 'gls_shipping_method', 'gls_shipping_method_parcel_locker', 'gls_shipping_method_parcel_shop' ), true ); }

	private function lor(): array { return (array) get_option( 'woocommerce_gls_shipping_method_settings', array() ); }
	/** Contul din plugin; cand sunt mai multe, cel ales de ei. */
	private function contul(): array {
		$s = $this->lor(); if ( 'multiple' !== ( $s['account_mode'] ?? '' ) ) { return $s; } $l = $s['gls_accounts_grid'] ?? array(); $l = is_string( $l ) ? ( json_decode( $l, true ) ?: maybe_unserialize( $l ) ) : $l;
		foreach ( is_array( $l ) ? $l : array() as $c ) { if ( is_array( $c ) && ! empty( $c['active'] ) ) { return $c; } } return array();
	}
	public function cont(): bool { $c = $this->contul(); return ! empty( $c['client_id'] ) && ! empty( $c['username'] ) && ! empty( $c['password'] ); }
	public function cont_url(): string { return 'admin.php?page=wc-settings&tab=shipping&section=gls_shipping_method'; }
	protected function cont_probleme(): array { return array( 'production' !== ( $this->contul()['mode'] ?? '' ) ? 'E în mod de test: AWB-urile nu sunt reale.' : '' ); }

	private function coduri( $v ): array { return array_values( array_filter( array_map( fn( $x ) => trim( (string) $x ), (array) $v ), 'strlen' ) ); }
	/** O comanda in mai multe colete are cate un numar pentru fiecare; clientul il vede pe primul. */
	public function awburi( array $ids ): array { return array_filter( array_map( fn( $v ) => $this->coduri( $v )[0] ?? '', mro_meta_comenzi( '_gls_tracking_codes', $ids ) ), 'strlen' ); }
	public function dupa_awb( array $awb ): array {
		static $toate = null; $r = array(); // pluginul tine numerele impreuna, deci nu se pot cauta unul cate unul
		if ( null === $toate ) { $toate = array(); $l = wc_get_orders( array( 'type' => 'shop_order', 'limit' => -1, 'return' => 'ids', 'date_created' => '>' . ( time() - 180 * DAY_IN_SECONDS ), 'meta_key' => '_gls_tracking_codes', 'meta_compare' => 'EXISTS' ) ); foreach ( array_chunk( $l, 500 ) as $b ) { foreach ( mro_meta_comenzi( '_gls_tracking_codes', $b ) as $id => $v ) { foreach ( $this->coduri( $v ) as $n ) { $toate[ $n ] = $id; } } } } // phpcs:ignore
		foreach ( $awb as $a ) { if ( isset( $toate[ $a ] ) ) { $r[ $toate[ $a ] ] = (string) $a; } } return $r;
	}

	public function intreaba( array $l ): array {
		$ale = mro_meta_comenzi( '_gls_tracking_codes', array_keys( $l ) ); $c = array(); foreach ( $l as $id => $awb ) { $n = $this->coduri( $ale[ $id ] ?? array() ); $c[ $id ] = in_array( $awb, $n, true ) ? $n : preg_split( '/\D+/', $awb, -1, PREG_SPLIT_NO_EMPTY ); }
		$vesti = array(); foreach ( array_chunk( array_values( array_unique( array_merge( array(), ...array_values( $c ) ) ) ), 100 ) as $b ) { $vesti += $this->cere( $b ); }
		$r = array(); foreach ( $c as $id => $n ) { $x = $n ? mro_colete_impreuna( array_map( fn( $k ) => $vesti[ $k ] ?? array( 'etapa' => '' ), $n ) ) : array(); if ( $x ) { $r[ $id ] = $x; } } return $r;
	}
	/** Ultima veste despre fiecare numar de colet. */
	private function cere( array $numere ): array {
		$c = $this->contul(); $gazda = ( 'production' === ( $c['mode'] ?? '' ) ? 'https://api.mygls.' : 'https://api.test.mygls.' ) . strtolower( (string) ( $c['country'] ?? '' ) ?: 'ro' );
		$r = mro_http( $this->nume, "$gazda/ParcelService.svc/json/GetParcelListStatuses", array( 'method' => 'POST', 'headers' => array( 'Content-Type' => 'application/json', 'Accept' => 'application/json' ), 'body' => wp_json_encode( array( 'Username' => (string) $c['username'], 'Password' => array_values( unpack( 'C*', hash( 'sha512', (string) $c['password'], true ) ) ), 'ParcelNumberList' => array_map( 'intval', $numere ), 'LanguageIsoCode' => 'RO' ) ) ) );
		if ( is_wp_error( $r ) ) { throw new MRO_Curier_Eroare( 'GLS nu răspunde.' ); } list( $cod, , $j ) = $r; if ( ! is_array( $j ) && ! in_array( $cod, array( 401, 403 ), true ) ) { throw new MRO_Curier_Eroare( 'GLS a trimis un răspuns pe care nu îl înțeleg.' ); }
		$rele = array_map( 'intval', array_column( (array) ( $j['GetParcelListStatusesErrors'] ?? array() ), 'ErrorCode' ) ); $lista = (array) ( $j['ParcelList'] ?? array() );
		if ( in_array( $cod, array( 401, 403 ), true ) || ! $lista && array_intersect( $rele, array( 14, 27 ) ) ) { throw new MRO_Curier_Eroare( 'Contul GLS nu e primit. Verifică utilizatorul și parola.', true ); } if ( ! $lista && array_diff( $rele, array( 1, 4, 5, 9, 10, 15, 26 ) ) ) { throw new MRO_Curier_Eroare( 'GLS a răspuns cu o eroare.' ); } // celelalte sunt despre numere pe care nu le stiu
		$et = array(); foreach ( self::ETAPE as $e => $k ) { $et += array_fill_keys( $k, $e ); } $v = array();
		foreach ( $lista as $p ) {
			$ist = array(); foreach ( (array) ( $p['ParcelStatusList'] ?? array() ) as $x ) { $k = (int) ( $x['StatusCode'] ?? 0 ); $ist[] = array( 'cod' => $k, 'etapa' => $et[ $k ] ?? '', 'text' => mro_text_scurt( sanitize_text_field( (string) ( $x['StatusDescription'] ?? '' ) ) ), 'cand' => preg_match( '#/Date\((-?\d+)#', (string) ( $x['StatusDate'] ?? '' ), $m ) ? intdiv( (int) $m[1], 1000 ) : 0 ); }
			$v[ (string) ( $p['ParcelNumber'] ?? '' ) ] = mro_colet_din_istoric( $ist );
		}
		return $v;
	}

	public function punct( WC_Order $o ): string {
		$p = $o->get_meta( '_gls_pickup_info' ); $p = is_string( $p ) ? json_decode( $p, true ) : $p; if ( ! is_array( $p ) || empty( $p['name'] ) ) { return ''; } $c = (array) ( $p['contact'] ?? array() );
		return implode( ', ', array_filter( array_map( fn( $x ) => is_scalar( $x ) ? sanitize_text_field( (string) $x ) : '', array( $p['name'], $c['address'] ?? '', $c['city'] ?? '' ) ), 'strlen' ) );
	}

	public function porneste(): void {
		parent::porneste();
		// „Auto Complete Order” trece comanda in „Finalizată” cand se face eticheta, deci clientul ar afla ca a ajuns inainte sa plece. Cat timp starea o da coletul, nu se aplica.
		add_filter( 'option_woocommerce_gls_shipping_method_settings', fn( $s ) => is_array( $s ) && 'yes' === ( $s['auto_complete_order'] ?? '' ) && mro_activ( 'stari-comanda' ) ? array( 'auto_complete_order' => 'no' ) + $s : $s );
		add_action( 'woocommerce_before_order_object_save', function ( $o ) {
			if ( ! $o instanceof WC_Order || ! function_exists( 'mro_jurnal' ) ) { return; }
			foreach ( $o->get_meta_data() as $m ) { if ( '_gls_tracking_codes' === $m->key && ( empty( $m->id ) || $m->get_changes() ) && $this->coduri( $m->value ) ) { mro_jurnal( 'comanda', $o->get_id(), 'AWB GLS făcut', '', implode( ', ', $this->coduri( $m->value ) ) ); } }
		} );
	}
}
