<?php
/**
 * AWB-ul de retur facut prin Sameday, cu serviciul „Locker Retur”: clientul primeste un cod si lasa coletul in orice easybox, fara eticheta. Cererea pleaca
 * prin SDK-ul pluginului oficial, cu contul lui: clientul e expeditorul, iar punctul de ridicare implicit e destinatarul. Raspunsul se citeste direct, fiindca
 * SDK-ul nu are camp pentru cod (lockerReturnChargeCode).
 */
defined( 'ABSPATH' ) || exit;
if ( function_exists( 'mro_awb_retur_serviciu' ) ) { return; }

/** Un depozit de date al pluginului Sameday: servicii sau puncte de ridicare. null fara plugin. */
function mro_awb_retur_date( string $ce ): ?object { $n = '\SamedayCourier\Shipping\Infrastructure\Wordpress\\'; $k = "{$n}Sql\Repository\Sameday\Sameday{$ce}Repository"; $h = "{$n}Handlers\DbHandler"; return class_exists( $k ) && class_exists( $h ) ? new $k( new $h() ) : null; }

/** Serviciul de retur al contului. null = fara cont Sameday conectat, 0 = contul nu are serviciul. In setari poti scrie codul sau id-ul lui, daca nu il gaseste singur. */
function mro_awb_retur_serviciu(): ?int {
	$d = empty( ( (array) get_option( 'woocommerce_samedaycourier_settings', array() ) )['user'] ) ? null : mro_awb_retur_date( 'Service' ); if ( ! $d ) { return null; } $s = strtoupper( trim( (string) mro_set( 'awb-retur', 'serviciu' ) ) );
	foreach ( $d->getServices() as $x ) {
		$cod = strtoupper( $x->getSamedayCode() ); $nume = (string) $x->getSamedayName(); if ( '' !== $s ? in_array( $s, array( $cod, (string) $x->getSamedayId() ), true ) : ( 'LR' === $cod || ( preg_match( '/retur/i', $nume ) && preg_match( '/locker|easybox/i', $nume ) ) ) ) { return $x->getSamedayId(); }
	} return ctype_digit( $s ) ? (int) $s : 0;
}

/** Ce a raspuns Sameday cand nu a vrut, pe scurt: „telefon: numarul nu e bun”. */
function mro_awb_retur_refuz( Throwable $e ): string {
	$l = array(); foreach ( method_exists( $e, 'getErrors' ) ? (array) $e->getErrors() : array() as $x ) { $l[] = implode( ', ', array_filter( (array) ( $x['errors'] ?? array() ), 'is_string' ) ); } $l = array_filter( $l );
	$m = $l ? implode( '; ', $l ) : trim( $e->getMessage() ); return '' === $m ? 'Sameday nu răspunde. Încearcă din nou peste câteva minute.' : 'Sameday a refuzat AWB-ul: ' . rtrim( mb_substr( wp_strip_all_tags( $m ), 0, 300 ), '. ' ) . '.';
}

/** Greutatea produselor returnate, cel putin 1 kg. */
function mro_awb_retur_kg( WC_Order $o, array $q ): float { $g = 0.0; foreach ( $q as $id => $n ) { $p = $o->get_item( $id )?->get_product(); $g += $p ? (float) wc_get_weight( (float) $p->get_weight(), 'kg' ) * $n : 0; } return max( 1.0, round( $g, 2 ) ); }

/** Face AWB-ul. Intoarce [nr, pin, curier, cost, prin] sau WP_Error. */
function mro_awb_retur_fa( WC_Order $o, array $r ) {
	if ( mro_local() ) { return new WP_Error( 'awb', 'Pe calculatorul tău nu se fac AWB-uri. Debifează „Fă AWB-ul prin Sameday” ca să accepți returul.' ); }
	$s = mro_awb_retur_serviciu(); if ( ! $s || ! function_exists( 'mro_sameday_client' ) ) { return new WP_Error( 'awb', 'Contul Sameday nu are serviciul de retur prin easybox.' ); }
	$rep = mro_awb_retur_date( 'PickupPoint' ); $pid = $rep->getDefaultPickupPointId(); $d = $pid ? $rep->getPickupPointSameday( $pid ) : null; if ( ! $d ) { return new WP_Error( 'awb', 'Nu ai ales un punct de ridicare implicit în setările Sameday. Acolo ajunge coletul de retur.' ); }
	$a = fn( $k ) => (string) ( $o->{"get_shipping_$k"}() ?: $o->{"get_billing_$k"}() ); $judet = WC()->countries->get_states( $a( 'country' ) ?: 'RO' )[ $a( 'state' ) ] ?? $a( 'state' ); $nr = $o->get_order_number(); $obj = '\Sameday\Objects\PostAwb\Request\\';
	try {
		$cerere = new \Sameday\Requests\SamedayPostAwbRequest( $pid, null, new \Sameday\Objects\Types\PackageType( 0 ), array( new \Sameday\Objects\ParcelDimensionsObject( mro_awb_retur_kg( $o, $r['acc'] ) ) ), $s, new \Sameday\Objects\Types\AwbPaymentType( 1 ),
			new ( $obj . 'AwbRecipientEntityObject' )( $d->getCity(), $d->getCounty(), $d->getAddress(), mro_firma( 'denumire' ) ?: get_bloginfo( 'name' ), mro_firma( 'telefon' ), mro_firma( 'email' ) ?: get_option( 'admin_email' ) ), 0, 0, null,
			new ( $obj . 'ThirdPartyPickupEntityObject' )( $a( 'city' ), $judet, trim( $a( 'address_1' ) . ' ' . $a( 'address_2' ) ), $o->get_formatted_billing_full_name(), $o->get_billing_phone() ), array(), null, "R{$r['nr']}-$nr", "Retur, comanda $nr" );
		$x = json_decode( (string) mro_sameday_client()->sendRequest( $cerere->buildRequest() )->getBody(), true );
	} catch ( Throwable $e ) { return new WP_Error( 'awb', mro_awb_retur_refuz( $e ) ); }
	if ( empty( $x['awbNumber'] ) ) { return new WP_Error( 'awb', 'Sameday nu a spus ce număr are AWB-ul de retur. Caută-l în contul tău Sameday înainte să încerci din nou.' ); }
	return array( 'prin' => 'sameday', 'curier' => 'Sameday', 'nr' => sanitize_text_field( (string) $x['awbNumber'] ), 'pin' => sanitize_text_field( (string) ( $x['lockerReturnChargeCode'] ?? '' ) ), 'cost' => mro_bani( $x['awbCost'] ?? 0 ) );
}

/** Un AWB pe care clientul nu il mai foloseste. Daca Sameday nu il mai poate sterge, ramane nefolosit si nu costa nimic. */
function mro_awb_retur_sterge( WC_Order $o, string $awb ): void {
	if ( ! function_exists( 'mro_sameday_client' ) ) { return; }
	try { mro_sameday_client()?->sendRequest( ( new \Sameday\Requests\SamedayDeleteAwbRequest( rawurlencode( $awb ) ) )->buildRequest() ); $o->add_order_note( "AWB-ul de retur $awb e șters de la Sameday." ); }
	catch ( Throwable $e ) { $o->add_order_note( "AWB-ul de retur $awb nu s-a putut șterge de la Sameday. Dacă nu l-a folosit nimeni, îl poți șterge din contul tău." ); }
}

/** Din ora in ora: unde sunt coletele de retur. Se scrie doar cand se schimba ceva. */
function mro_awb_retur_verifica( bool $acum = false ): void {
	if ( ( ! $acum && get_transient( 'mro_awb_retur_lucru' ) ) || ! function_exists( 'mro_sameday_client' ) || ! function_exists( 'mro_retur_deschis' ) ) { return; }
	try { $c = mro_sameday_client(); } catch ( Throwable $e ) { $c = null; } if ( ! $c ) { return; } set_transient( 'mro_awb_retur_lucru', 1, 10 * MINUTE_IN_SECONDS ); $start = time();
	foreach ( wc_get_orders( array( 'type' => 'shop_order', 'limit' => 100, 'orderby' => 'ID', 'order' => 'ASC', 'meta_query' => array( array( 'key' => '_mro_awb_retur', 'value' => array( 'asteapta', 'drum', 'problema' ), 'compare' => 'IN' ) ) ) ) as $o ) { // phpcs:ignore
		$r = mro_retur_deschis( $o ); if ( ! $r || empty( $r['awb']['nr'] ) || time() - $start > 40 ) { continue; }
		try { $j = json_decode( (string) $c->sendRequest( ( new \Sameday\Requests\SamedayGetAwbStatusHistoryRequest( rawurlencode( $r['awb']['nr'] ) ) )->buildRequest() )->getBody(), true ); } catch ( Throwable $e ) { continue; }
		$e = is_array( $j ) ? mro_sameday_citeste( $j ) : array( 'etapa' => '' ); $s = array( '' => '', 'inregistrat' => '', 'livrat' => 'sosit', 'returnat' => 'problema', 'anulat' => 'problema', 'problema' => 'problema', 'refuzat' => 'problema' )[ $e['etapa'] ] ?? 'drum'; if ( ! $s || $s === ( $r['awb']['stare'] ?? '' ) ) { continue; }
		// Cat a raspuns Sameday, poate ai apasat tu ceva la returul asta: vestea se scrie peste cum e el acum, nu peste cum era.
		$nr = $r['awb']['nr']; $z = "mro_retur_pas_{$o->get_id()}"; if ( ! mro_zavor( $z, 60 ) ) { continue; }
		try {
			mro_proaspat( $o->get_id() ); $o = wc_get_order( $o->get_id() ); $r = $o instanceof WC_Order ? mro_retur_deschis( $o ) : null; if ( ! $r || 'acceptat' !== $r['pas'] || $nr !== ( $r['awb']['nr'] ?? '' ) ) { continue; }
			$r['awb'] = array( 'stare' => $s, 'text' => $e['text'], 'cand' => $e['cand'] ) + $r['awb']; mro_retur_salveaza( $o, $r, 'coletul de retur: ' . rtrim( $e['text'], '. ' ) . '.' );
		} finally { mro_descuie( $z ); }
	}
}
