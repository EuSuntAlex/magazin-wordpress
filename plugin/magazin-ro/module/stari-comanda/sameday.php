<?php
/**
 * Ce spune Sameday despre un colet si AWB-ul facut singur. Cererile pleaca prin pluginul oficial, cu contul si jetonul lui. Ce inseamna vestea pentru comanda e in colete.php.
 * Codurile sunt din lista publica Sameday (api.sameday.ro/api/public/status-list, citita pe 24 decembrie 2026); impartirea pe etape e a noastra.
 * Un cod care nu e aici nu schimba nimic.
 */
defined( 'ABSPATH' ) || exit;
if ( ! function_exists( 'mro_sameday_etape' ) ) {
	function mro_sameday_etape(): array {
		return array(
			'inregistrat' => array( 1, 18, 23, 73, 147 ),
			'drum'        => array( 4, 5, 6, 7, 13, 17, 26, 38, 56, 63, 65, 84, 87, 98, 99, 100, 101, 132, 135, 137, 141, 145, 157, 159, 180, 183, 187, 188, 189 ),
			'livrare'     => array( 33 ), // curierul e pe drum spre client
			'punct'       => array( 68, 78, 166 ), // asteapta in easybox sau in agentie
			'esuat'       => array( 10, 55, 127, 181 ), // nu a reusit acum, mai incearca
			'livrat'      => array( 9, 149 ),
			'refuzat'     => array( 11, 79, 128 ), // refuzat, anulat de client sau neridicat la timp
			'retur'       => array( 29, 35, 81, 93, 96 ), // pe drumul inapoi
			'returnat'    => array( 16, 46, 75, 154 ),
			'anulat'      => array( 15, 111, 151, 152, 153, 178 ),
			'problema'    => array( 19, 20, 49, 51, 53, 54, 62, 83, 94, 97, 107, 110, 119, 120, 131, 155 ), // pierdut, stricat, despagubire
		);
	}

	/** Clientul API al pluginului Sameday, sau null fara plugin ori fara cont. */
	function mro_sameday_client(): ?object {
		$k = '\SamedayCourier\Shipping\Infrastructure\SamedayApi\SdkInitiator';
		return class_exists( $k ) && ! empty( get_option( 'woocommerce_samedaycourier_settings', array() )['user'] ) ? ( new $k() )->init() : null;
	}

	/** Raspunsul API pentru un AWB => ultimul eveniment: cod, etapa, text, cand. */
	function mro_sameday_citeste( array $j ): array {
		$et = array(); foreach ( mro_sameday_etape() as $e => $l ) { $et += array_fill_keys( $l, $e ); }
		$ev = function ( $x ) use ( $et ): array { $x = is_array( $x ) ? $x : array(); $c = (int) ( $x['statusId'] ?? 0 ); return array( 'cod' => $c, 'etapa' => $et[ $c ] ?? '', 'text' => sanitize_text_field( (string) ( ( $x['status'] ?? '' ) ?: ( $x['statusLabel'] ?? '' ) ) ), 'cand' => (int) strtotime( (string) ( $x['statusDate'] ?? '' ) ) ); };
		$l = array_filter( array_map( $ev, array_merge( array_values( (array) ( $j['expeditionHistory'] ?? array() ) ), array( $j['expeditionStatus'] ?? array() ) ) ), fn( $x ) => $x['cod'] > 0 ); $r = mro_colet_din_istoric( $l, false );
		// Comanda in mai multe colete: e livrata doar cand au ajuns toate.
		$p = array_map( fn( $x ) => $ev( $x )['etapa'], array_values( (array) ( $j['parcelsStatus'] ?? array() ) ) ); $int = array( 'refuzat', 'retur', 'returnat', 'problema' );
		if ( count( $p ) > 1 && count( array_unique( $p ) ) > 1 && in_array( 'livrat', $p, true ) ) {
			if ( array_intersect( $p, $int ) ) { $r['etapa'] = 'problema'; $r['text'] = 'O parte din colete au ajuns la client, celelalte nu.'; }
			elseif ( 'livrat' === $r['etapa'] ) { $r['etapa'] = 'drum'; }
		}
		return $r;
	}

	function mro_sameday_awb( int $id ): string { global $wpdb; return (string) $wpdb->get_var( $wpdb->prepare( "SELECT awb_number FROM {$wpdb->prefix}sameday_awb WHERE order_id=%d ORDER BY id DESC LIMIT 1", $id ) ); }
	/** Face AWB-ul cu aceleasi reguli ca butonul „Generează AWB” din plugin. Da motivul pentru care nu s-a putut, sau '' cand a mers. */
	function mro_sameday_fa_awb( int $id ): string {
		$n = '\SamedayCourier\Shipping\\'; if ( ! class_exists( $n . 'Infrastructure\Wordpress\Http\Factories\GenerateAwbRequestFromOrderFactory' ) ) { return 'Lipsește pluginul Sameday sau versiunea lui nu e cunoscută.'; }
		try {
			$db = new ( $n . 'Infrastructure\Wordpress\Handlers\DbHandler' )(); $rep = $n . 'Infrastructure\Wordpress\Sql\Repository\Sameday\\'; $woo = $n . 'Infrastructure\Woo\Services\\'; $fab = $n . 'Infrastructure\Wordpress\Http\Factories\\'; $serv = new ( $rep . 'SamedayServiceRepository' )( $db );
			$cerere = new ( $fab . 'GenerateAwbRequestFromOrderFactory' )( new ( $woo . 'WooGenerateAwbOrderProvider' )(), new ( $woo . 'WooOrderWeightCalculator' )(), new ( $woo . 'WooOpenPackageOrderDataHandler' )(), new ( $rep . 'SamedayPickupPointRepository' )( $db ), $serv, new ( $n . 'Domain\CarrierServiceRules' )( $serv ), ( $fab . 'GenerateAwbRequestFactory' )::createWithDbHandler( $db ) );
			$r = ( $fab . 'GenerateAwbFactory' )::create()->execute( $cerere->fromOrderId( $id ) ); $err = $r->hasError() ? $r->getNoticeMessage() : '';
		} catch ( Throwable $e ) { $err = $e->getMessage(); }
		return '' === $err ? '' : mro_sameday_eroare( $err );
	}
	/** Mesajele pluginului, in romana. Cele venite din API raman cum le trimite Sameday. */
	function mro_sameday_eroare( string $m ): string {
		foreach ( array( '/Default pickup point could not be found/' => 'nu ai ales un punct de ridicare implicit în setările Sameday.', '/has no shipping lines|No shipping lines/' => 'comanda nu are livrare.', '/could not be resolved for order|Selected service could not/' => 'livrarea aleasă nu e una Sameday.', '/Selected pickup point/' => 'punctul de ridicare nu mai există.', '/phone number/' => 'lipsește telefonul.', '/complete email/' => 'lipsește emailul.', '/destination country|does not deliver to/' => 'Sameday nu livrează în țara aceasta.', '/valid credentials/' => 'contul Sameday nu e conectat.' ) as $k => $t ) { if ( preg_match( $k, $m ) ) { return $t; } }
		$m = trim( wp_strip_all_tags( $m ) ); return rtrim( mb_substr( $m, 0, 300 ), '. ' ) . '.';
	}
}

/** Sameday, intre curierii intrebati de colete. */
final class MRO_Colete_Sameday {
	public string $nume = 'Sameday'; public int $bucata = 1; private ?object $client = null;
	public function cont(): bool { try { return (bool) ( $this->client ??= mro_sameday_client() ); } catch ( Throwable $e ) { return false; } }
	public function cont_url(): string { return 'admin.php?page=wc-settings&tab=shipping&section=samedaycourier'; }
	public function awburi( array $ids ): array {
		global $wpdb; $r = array(); foreach ( $wpdb->get_results( "SELECT order_id, awb_number FROM {$wpdb->prefix}sameday_awb WHERE order_id IN (" . implode( ',', $ids ) . ') ORDER BY id' ) as $x ) { $r[ (int) $x->order_id ] = (string) $x->awb_number; } return $r; // phpcs:ignore
	}
	public function intreaba( array $l ): array {
		$r = array();
		foreach ( $l as $id => $awb ) {
			try {
				$j = json_decode( (string) $this->client->sendRequest( ( new \Sameday\Requests\SamedayGetAwbStatusHistoryRequest( rawurlencode( $awb ) ) )->buildRequest() )->getBody(), true ); if ( is_array( $j ) ) { $r[ $id ] = mro_sameday_citeste( $j ); }
			} catch ( \Sameday\Exceptions\SamedayNotFoundException | \Sameday\Exceptions\SamedayBadRequestException $e ) {
				continue; // AWB sters sau facut din alt cont: nu are ce spune despre el
			} catch ( Throwable $e ) {
				$cont = $e instanceof \Sameday\Exceptions\SamedayAuthorizationException || $e instanceof \Sameday\Exceptions\SamedayAuthenticationException; throw new MRO_Curier_Eroare( $cont ? 'Contul Sameday nu mai e acceptat. Verifică utilizatorul și parola.' : 'Sameday nu răspunde.', $cont );
			}
		}
		return $r;
	}
}
