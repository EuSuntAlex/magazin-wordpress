<?php
/**
 * Ce spune Sameday despre un colet si ce inseamna asta pentru comanda. Cererile pleaca prin pluginul oficial, cu contul si jetonul lui.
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

	/**
	 * Raspunsul API pentru un AWB => ultimul eveniment: cod, etapa, text, cand. Se uita la tot istoricul: dupa un refuz, coletul trece din nou
	 * prin depozite, iar „in tranzit” nu inseamna atunci ca merge spre client.
	 */
	function mro_sameday_citeste( array $j ): array {
		$et = array(); foreach ( mro_sameday_etape() as $e => $l ) { $et += array_fill_keys( $l, $e ); }
		$ev = function ( $x ) use ( $et ): array { $x = is_array( $x ) ? $x : array(); $c = (int) ( $x['statusId'] ?? 0 ); return array( 'cod' => $c, 'etapa' => $et[ $c ] ?? '', 'text' => sanitize_text_field( (string) ( ( $x['status'] ?? '' ) ?: ( $x['statusLabel'] ?? '' ) ) ), 'cand' => (int) strtotime( (string) ( $x['statusDate'] ?? '' ) ) ); };
		$l = array_filter( array_map( $ev, array_merge( array_values( (array) ( $j['expeditionHistory'] ?? array() ) ), array( $j['expeditionStatus'] ?? array() ) ) ), fn( $x ) => $x['cod'] > 0 );
		usort( $l, fn( $a, $b ) => $a['cand'] <=> $b['cand'] );
		$r = array( 'cod' => 0, 'etapa' => '', 'text' => '', 'cand' => 0 ); $inapoi = '';
		foreach ( $l as $x ) {
			if ( '' === $x['etapa'] ) { continue; }
			if ( 'retur' === $inapoi && in_array( $x['etapa'], array( 'drum', 'livrare', 'punct', 'esuat', 'refuzat' ), true ) || 'refuzat' === $inapoi && 'drum' === $x['etapa'] ) { $x['etapa'] = $inapoi; }
			$inapoi = in_array( $x['etapa'], array( 'refuzat', 'retur' ), true ) ? $x['etapa'] : ''; $r = $x;
		}
		// Comanda in mai multe colete: e livrata doar cand au ajuns toate.
		$p = array_map( fn( $x ) => $ev( $x )['etapa'], array_values( (array) ( $j['parcelsStatus'] ?? array() ) ) ); $int = array( 'refuzat', 'retur', 'returnat', 'problema' );
		if ( count( $p ) > 1 && count( array_unique( $p ) ) > 1 && in_array( 'livrat', $p, true ) ) {
			if ( array_intersect( $p, $int ) ) { $r['etapa'] = 'problema'; $r['text'] = 'O parte din colete au ajuns la client, celelalte nu.'; }
			elseif ( 'livrat' === $r['etapa'] ) { $r['etapa'] = 'drum'; }
		}
		return $r;
	}

	/** Ultima veste despre coletul comenzii, daca e despre AWB-ul de acum. */
	function mro_colet( WC_Order $o ): array {
		$c = apply_filters( 'mro_colet', $o->get_meta( '_mro_colet' ), $o ); $n = function_exists( 'mro_awb_al' ) ? mro_awb_al( $o )[0] : '';
		return is_array( $c ) && ( '' === $n || $n === $c['awb'] ) ? $c : array();
	}
	/** Sameday isi scrie vestile doar in romana. In alta limba, clientul vede etapa coletului, spusa de noi. */
	function mro_colet_text( WC_Order $o ): string {
		$c = mro_colet( $o ); if ( empty( $c['text'] ) ) { return ''; } $t = 'ro' === mro_limba() ? $c['text'] : ( mro_colet_etapa( (string) ( $c['etapa'] ?? '' ) ) ?: $c['text'] );
		return rtrim( $t, '. ' ) . ( $c['cand'] ? ', ' . wp_date( 'j M, H:i', $c['cand'] ) : '' );
	}
	function mro_colet_etapa( string $e ): string {
		return array(
			'inregistrat' => 'Coletul e înregistrat la curier', 'drum' => 'Coletul e pe drum', 'livrare' => 'Curierul e pe drum spre tine', 'punct' => 'Coletul te așteaptă la punctul de ridicare', 'esuat' => 'Curierul nu te-a găsit și mai încearcă', 'livrat' => 'Coletul a fost livrat',
			'refuzat' => 'Coletul nu a fost ridicat', 'retur' => 'Coletul se întoarce la noi', 'returnat' => 'Coletul s-a întors la noi', 'anulat' => 'AWB-ul a fost anulat', 'problema' => 'Curierul a anunțat o problemă cu coletul',
		)[ $e ] ?? '';
	}

	/** Trece comanda in starea pe care o arata coletul. Doar la o veste noua: daca schimbi tu starea dupa aceea, ramane cum ai pus-o. */
	function mro_colet_aplica( WC_Order $o, string $awb, array $e ): void {
		$v = $o->get_meta( '_mro_colet' ); $nou = array( 'awb' => $awb ) + $e;
		if ( ! $e['cod'] || ( is_array( $v ) && array_intersect_key( $v, array_flip( array( 'awb', 'cod', 'cand', 'etapa' ) ) ) == array_intersect_key( $nou, array_flip( array( 'awb', 'cod', 'cand', 'etapa' ) ) ) ) ) { return; } // phpcs:ignore
		$din = array( 'processing', 'on-hold' ); $spre = '';
		switch ( $e['etapa'] ) {
			case 'drum': case 'livrare': case 'punct': case 'esuat': $spre = $o->has_status( $din ) ? 'expediata' : ''; break;
			case 'livrat': $spre = $o->has_status( array( 'processing', 'on-hold', 'expediata', 'refuzata' ) ) ? 'completed' : ''; break;
			case 'refuzat': case 'retur': $spre = $o->has_status( array( 'processing', 'on-hold', 'expediata' ) ) ? 'refuzata' : ''; break;
			case 'returnat': $spre = $o->has_status( array( 'processing', 'on-hold', 'expediata', 'refuzata' ) ) ? 'returnata' : ''; break;
		}
		$nota = 'Sameday: ' . $e['text'] . ( $e['cand'] ? ' (' . wp_date( 'j M Y, H:i', $e['cand'] ) . ')' : '' );
		$o->update_meta_data( '_mro_colet', $nou );
		$rau = in_array( $e['etapa'], array( 'problema', 'anulat' ), true );
		if ( $rau ) { $o->update_meta_data( '_mro_colet_problema', $e['text'] ); } else { $o->delete_meta_data( '_mro_colet_problema' ); }
		if ( 'completed' === $spre && ! $o->get_meta( '_mro_plecata' ) ) { $o->update_meta_data( '_mro_plecata', $e['cand'] ?: time() ); } // a ajuns inainte sa apucam sa intrebam: emailul spune „a ajuns”, nu „a plecat”
		if ( $spre ) { $o->set_status( $spre, $nota ); }
		$o->save();
		if ( ! $spre && $rau ) { $o->add_order_note( $nota ); }
	}

	/** Coletele despre care mai e ceva de aflat: comanda => AWB. */
	function mro_colete_pe_drum(): array {
		global $wpdb; $r = array(); $q = array( 'type' => 'shop_order', 'status' => array( 'processing', 'on-hold', 'expediata', 'refuzata' ), 'date_created' => '>' . ( time() - 90 * DAY_IN_SECONDS ), 'limit' => -1 );
		foreach ( array_chunk( array_map( 'absint', wc_get_orders( array( 'return' => 'ids' ) + $q ) ), 500 ) as $ids ) {
			foreach ( $wpdb->get_results( "SELECT order_id, awb_number FROM {$wpdb->prefix}sameday_awb WHERE order_id IN (" . implode( ',', $ids ) . ') ORDER BY id' ) as $x ) { $r[ (int) $x->order_id ] = (string) $x->awb_number; } // phpcs:ignore
		}
		foreach ( wc_get_orders( array( 'meta_key' => '_mro_curier', 'meta_value' => 'sameday' ) + $q ) as $o ) { if ( $o->get_meta( '_mro_awb' ) ) { $r[ $o->get_id() ] = (string) $o->get_meta( '_mro_awb' ); } } // phpcs:ignore
		return array_filter( $r );
	}

	/**
	 * La 15 minute: o cerere pe colet, intai cele neintrebate de mult, cel mult una pe ora pentru fiecare. Dupa o pauza a cron-ului, prima trecere
	 * recupereaza singura, fiindca intreaba de starea de acum, nu de ce s-a schimbat intre timp.
	 */
	function mro_colete_verifica(): void {
		if ( ! mro_set( 'stari-comanda', 'sameday' ) || get_transient( 'mro_colete_lucru' ) ) { return; }
		try { $c = mro_sameday_client(); } catch ( Throwable $e ) { $c = null; }
		if ( ! $c || ! ( $l = mro_colete_pe_drum() ) ) { return; }
		set_transient( 'mro_colete_lucru', 1, 5 * MINUTE_IN_SECONDS );
		$cand = array_intersect_key( (array) get_option( 'mro_colete_cand', array() ), $l ); $n = 0; $esec = 0; $start = time(); $eroare = '';
		uksort( $l, fn( $a, $b ) => ( $cand[ $a ] ?? 0 ) <=> ( $cand[ $b ] ?? 0 ) );
		foreach ( $l as $id => $awb ) {
			if ( time() - ( $cand[ $id ] ?? 0 ) < 45 * MINUTE_IN_SECONDS || ++$n > 60 || time() - $start > 40 ) { break; }
			try {
				$j = json_decode( (string) $c->sendRequest( ( new \Sameday\Requests\SamedayGetAwbStatusHistoryRequest( rawurlencode( $awb ) ) )->buildRequest() )->getBody(), true );
			} catch ( \Sameday\Exceptions\SamedayNotFoundException | \Sameday\Exceptions\SamedayBadRequestException $e ) {
				$j = null; // AWB sters sau facut din alt cont: nu are ce spune despre el
			} catch ( Throwable $e ) {
				$cont = $e instanceof \Sameday\Exceptions\SamedayAuthorizationException || $e instanceof \Sameday\Exceptions\SamedayAuthenticationException; $eroare = $cont ? 'Contul Sameday nu mai e acceptat. Verifică utilizatorul și parola.' : 'Sameday nu răspunde.';
				// Un singur colet la care raspunde cu eroare nu le tine pe loc pe celelalte: trece la coada si incearca urmatorul.
				if ( $cont || ++$esec > 1 ) { break; } $cand[ $id ] = time() - 30 * MINUTE_IN_SECONDS; continue;
			}
			$esec = 0; $eroare = ''; $cand[ $id ] = time(); $o = is_array( $j ) ? wc_get_order( $id ) : null; if ( $o ) { mro_colet_aplica( $o, $awb, mro_sameday_citeste( $j ) ); }
		}
		update_option( 'mro_colete_cand', $cand, false );
		if ( $eroare ) { $v = get_option( 'mro_colete_eroare', array() ); update_option( 'mro_colete_eroare', array( 'de_la' => $v['de_la'] ?? time(), 'text' => $eroare ), false ); } elseif ( $n ) { delete_option( 'mro_colete_eroare' ); }
		delete_transient( 'mro_colete_lucru' );
	}

	function mro_sameday_awb( int $id ): string { global $wpdb; return (string) $wpdb->get_var( $wpdb->prepare( "SELECT awb_number FROM {$wpdb->prefix}sameday_awb WHERE order_id=%d ORDER BY id DESC LIMIT 1", $id ) ); }
	/** Programeaza AWB-ul automat peste $minute, daca functia e pornita si comanda merge cu Sameday. */
	function mro_awb_programeaza( WC_Order $o, int $minute ): void {
		if ( $minute < 1 || (int) mro_set( 'stari-comanda', 'awb_auto' ) < 1 || ! $o->has_status( 'processing' ) || ! array_filter( $o->get_shipping_methods(), fn( $x ) => 'samedaycourier' === $x->get_method_id() ) ) { return; }
		if ( ! as_has_scheduled_action( 'mro_awb_singur', array( $o->get_id() ) ) ) { as_schedule_single_action( time() + $minute * MINUTE_IN_SECONDS, 'mro_awb_singur', array( $o->get_id() ), 'magazin-ro' ); }
	}
	/** AWB-ul facut singur, cu aceleasi reguli ca butonul „Generează AWB” din plugin. O nereusita ramane scrisa in comanda si nu se reia singura, ca sa nu iasa doua AWB-uri. */
	function mro_awb_singur( int $id ): void {
		$o = wc_get_order( $id ); $n = '\SamedayCourier\Shipping\\';
		if ( ! $o instanceof WC_Order || mro_local() || ! $o->has_status( 'processing' ) || 'yes' === $o->get_meta( '_order_withdrawal_requested' ) || $o->get_meta( '_mro_awb' ) || mro_sameday_awb( $id ) ) { return; }
		// O comanda neconfirmata de client sau de unit cu alta isi asteapta raspunsul. Functia care o tine pe loc o porneste apoi, cu mro_awb_programeaza().
		if ( apply_filters( 'mro_awb_asteapta', false, $o ) ) { return; }
		// In vacanta nu e cine sa dea coletul curierului: AWB-ul se face in dimineata in care te intorci.
		if ( function_exists( 'mro_in_vacanta' ) && mro_activ( 'vacanta' ) && mro_in_vacanta() ) { as_schedule_single_action( mro_vacanta_din()->getTimestamp(), 'mro_awb_singur', array( $id ), 'magazin-ro' ); return; }
		$err = 'Lipsește pluginul Sameday sau versiunea lui nu e cunoscută.';
		if ( class_exists( $n . 'Infrastructure\Wordpress\Http\Factories\GenerateAwbRequestFromOrderFactory' ) ) {
			try {
				$db = new ( $n . 'Infrastructure\Wordpress\Handlers\DbHandler' )(); $rep = $n . 'Infrastructure\Wordpress\Sql\Repository\Sameday\\'; $woo = $n . 'Infrastructure\Woo\Services\\'; $fab = $n . 'Infrastructure\Wordpress\Http\Factories\\'; $serv = new ( $rep . 'SamedayServiceRepository' )( $db );
				$cerere = new ( $fab . 'GenerateAwbRequestFromOrderFactory' )( new ( $woo . 'WooGenerateAwbOrderProvider' )(), new ( $woo . 'WooOrderWeightCalculator' )(), new ( $woo . 'WooOpenPackageOrderDataHandler' )(), new ( $rep . 'SamedayPickupPointRepository' )( $db ), $serv, new ( $n . 'Domain\CarrierServiceRules' )( $serv ), ( $fab . 'GenerateAwbRequestFactory' )::createWithDbHandler( $db ) );
				$r = ( $fab . 'GenerateAwbFactory' )::create()->execute( $cerere->fromOrderId( $id ) ); $err = $r->hasError() ? $r->getNoticeMessage() : '';
			} catch ( Throwable $e ) { $err = $e->getMessage(); }
		}
		$o = wc_get_order( $id );
		if ( '' === $err ) { $o->add_order_note( 'AWB făcut singur: ' . mro_sameday_awb( $id ) ); return; }
		$err = mro_sameday_eroare( $err ); $o->update_meta_data( '_mro_colet_problema', "AWB-ul nu s-a făcut singur: $err" ); $o->save(); $o->add_order_note( "AWB-ul nu s-a făcut singur: $err Fă-l din butonul „Generează AWB”." );
	}
	/** Mesajele pluginului, in romana. Cele venite din API raman cum le trimite Sameday. */
	function mro_sameday_eroare( string $m ): string {
		foreach ( array( '/Default pickup point could not be found/' => 'nu ai ales un punct de ridicare implicit în setările Sameday.', '/has no shipping lines|No shipping lines/' => 'comanda nu are livrare.', '/could not be resolved for order|Selected service could not/' => 'livrarea aleasă nu e una Sameday.', '/Selected pickup point/' => 'punctul de ridicare nu mai există.', '/phone number/' => 'lipsește telefonul.', '/complete email/' => 'lipsește emailul.', '/destination country|does not deliver to/' => 'Sameday nu livrează în țara aceasta.', '/valid credentials/' => 'contul Sameday nu e conectat.' ) as $k => $t ) { if ( preg_match( $k, $m ) ) { return $t; } }
		$m = trim( wp_strip_all_tags( $m ) ); return rtrim( mb_substr( $m, 0, 300 ), '. ' ) . '.';
	}
}
