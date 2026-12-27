<?php
/**
 * Creditul prin tbi bank, cu pluginul lor oficial, Fusion Pay by tbi bank (3.3): el arata butonul cu rata pe produs si in cos, calculatorul si metoda de plata.
 * Aici e ce ii lipseste. Comanda asteapta banca fara sa para platita, afla singura raspunsul si nu ramane blocata; calculul ratei se tine minte, ca pagina
 * produsului sa nu astepte dupa serverul lor; langa buton sta ce cere legea. Scris dupa codul lor public si incercat cu un inlocuitor, nu cu un cont adevarat.
 */
defined( 'ABSPATH' ) || exit;
if ( function_exists( 'mro_tbi_e' ) ) { return; }

function mro_tbi_integrari( array $l, array $j ): array { if ( ! empty( $j['module']['rate'] ) && ! empty( $j['setari']['rate']['tbi'] ) ) { $l[] = 'fusion-pay-tbi'; } return $l; }
function mro_tbi_e( WC_Order $o ): bool { return 'tbi_bank' === $o->get_payment_method(); }
/** Banca plateste magazinul, iar clientul plateste banca: nu e nici card, nici transfer. */
function mro_tbi_fel( string $f, WC_Order $o ): string { return mro_tbi_e( $o ) ? 'credit' : $f; }
/** Raspunsul bancii, asa cum il scrie pluginul lor in comanda: codul (0 anulat, 1 aprobat, 2 in lucru, 3 respins) sau cuvantul in engleza. */
function mro_tbi_raspuns( WC_Order $o ): string {
	return array( '1' => 'aprobat', 'approved' => 'aprobat', '3' => 'respins', 'rejected' => 'respins', '0' => 'anulat', 'canceled' => 'anulat', 'cancelled' => 'anulat' )[ strtolower( trim( (string) $o->get_meta( '_fusipatb_checkout_status' ) ) ) ] ?? '';
}
/** Pune raspunsul in starea comenzii, o singura data. Unul venit prea tarziu ca sa mai schimbe ceva singur ajunge in „De făcut azi”. */
function mro_tbi_aplica( int $id ): void {
	if ( ! mro_zavor( "mro_tbi_$id", 60 ) ) { return; } try { mro_proaspat( $id ); $o = wc_get_order( $id ); if ( $o instanceof WC_Order && mro_tbi_nou( $o ) ) { mro_tbi_pune( $o, mro_tbi_raspuns( $o ) ); } } finally { mro_descuie( "mro_tbi_$id" ); }
}
function mro_tbi_nou( WC_Order $o ): bool { $r = mro_tbi_e( $o ) ? mro_tbi_raspuns( $o ) : ''; return $r && $r !== $o->get_meta( '_mro_tbi' ); }
function mro_tbi_pune( WC_Order $o, string $r ): void {
	$da = 'aprobat' === $r; $o->update_meta_data( '_mro_tbi', $r ); $o->delete_meta_data( '_mro_tbi_problema' );
	if ( $da ? $o->has_status( array( 'on-hold', 'pending', 'failed' ) ) : $o->has_status( array( 'on-hold', 'pending' ) ) ) {
		$o->save(); if ( $da ) { $o->add_order_note( 'tbi bank a aprobat creditul.' ); $o->payment_complete(); } else { $o->update_status( 'failed', 'respins' === $r ? 'tbi bank nu a aprobat creditul.' : 'Cererea de rate a fost anulată la tbi bank.' ); } return;
	}
	$p = $da ? ( $o->has_status( 'cancelled' ) ? 'tbi bank a aprobat creditul, dar comanda e anulată. Ori o pornești din nou, ori îi anunți să închidă creditul.' : '' ) : ( $o->has_status( array( 'cancelled', 'refunded', 'failed', 'returnata' ) ) ? '' : 'Creditul a fost ' . ( 'anulat' === $r ? 'anulat' : 'respins' ) . ' la tbi bank după ce comanda a pornit. Vorbește cu ei înainte să mai trimiți ceva.' );
	if ( $p ) { $o->update_meta_data( '_mro_tbi_problema', $p ); $o->add_order_note( $p ); } $o->save();
}
/** In fiecare ora: raspunsurile scapate si cererile la care banca nu a mai raspuns. */
function mro_tbi_ora(): void {
	$z = (int) mro_set( 'rate', 'zile' );
	foreach ( wc_get_orders( array( 'type' => 'shop_order', 'status' => array( 'on-hold', 'pending' ), 'payment_method' => 'tbi_bank', 'limit' => -1 ) ) as $o ) {
		if ( mro_tbi_nou( $o ) ) { mro_tbi_aplica( $o->get_id() ); continue; } $d = $o->get_date_created();
		if ( $z < 1 || ! $d || $d->getTimestamp() > time() - $z * DAY_IN_SECONDS ) { continue; } $o = mro_mai_e( $o, 'on-hold', 'pending' ); // poate a raspuns chiar cat treceam prin celelalte
		if ( ! $o || mro_tbi_nou( $o ) || function_exists( 'mro_awb_al' ) && mro_awb_al( $o )[0] ) { continue; } // cu AWB facut, hotaraste magazinul
		$o->update_status( 'failed', 'tbi bank nu a răspuns în ' . mro_cate( $z, 'zi', 'zile' ) . '.' );
	}
}
/** Calculul ratei, cerut de pluginul lor la fiecare afisare a produsului, cu asteptare de pana la 10 secunde. Il tinem minte cateva ore, iar o cadere a lor nu tine pagina in loc. */
function mro_tbi_calcul_tine(): void {
	$e = fn( $u ) => str_contains( (string) $u, 'tbi' ) && str_ends_with( (string) strtok( (string) $u, '?' ), '/render-button' ); $k = fn( $u, $a ) => 'mro_tbi_' . md5( $u . wp_json_encode( $a['body'] ?? '' ) );
	add_filter( 'http_request_args', fn( $a, $u ) => $e( $u ) ? array( 'timeout' => 4 ) + $a : $a, 20, 2 );
	add_filter( 'pre_http_request', function ( $r, $a, $u ) use ( $e, $k ) {
		if ( false !== $r || ! $e( $u ) ) { return $r; } $x = get_transient( $k( $u, $a ) ); if ( is_array( $x ) ) { return $x; } return get_transient( 'mro_tbi_cazut' ) ? new WP_Error( 'http_request_failed', 'tbi bank nu răspunde acum.' ) : $r;
	}, 10, 3 );
	add_action( 'http_api_debug', function ( $r, $c, $t, $a, $u ) use ( $e, $k ) {
		if ( ! $e( $u ) ) { return; } if ( is_wp_error( $r ) || wp_remote_retrieve_response_code( $r ) >= 500 ) { set_transient( 'mro_tbi_cazut', 1, 5 * MINUTE_IN_SECONDS ); return; }
		$j = json_decode( (string) wp_remote_retrieve_body( $r ), true ); if ( 200 === wp_remote_retrieve_response_code( $r ) && isset( $j['error'] ) && ! $j['error'] ) { set_transient( $k( $u, $a ), array( 'headers' => array(), 'body' => $r['body'], 'response' => $r['response'], 'cookies' => array(), 'filename' => null ), 6 * HOUR_IN_SECONDS ); }
	}, 10, 5 );
}

/** Ce sta langa butonul lor si la comanda: exemplul primit de la banca si avertismentul. */
function mro_tbi_lege(): string { $x = trim( (string) mro_set( 'rate', 'exemplu' ) ); return ( $x ? wpautop( esc_html( $x ) ) : '' ) . '<p>' . mro_rate_avertisment() . '</p>'; }
/** Ce urmeaza, spus clientului cat timp banca nu a raspuns. */
function mro_tbi_urmeaza(): string { $z = (int) mro_set( 'rate', 'zile' ); return 'Comanda ta așteaptă răspunsul de la tbi bank. O pregătim imediat ce aprobă creditul, iar până atunci ținem produsele deoparte' . ( $z > 0 ? ', cel mult ' . mro_cate( $z, 'zi', 'zile' ) : '' ) . '.'; }

function mro_tbi_porneste(): void {
	// Cat banca nu a raspuns, comanda e „În așteptare”: stocul e tinut, nu pleaca nici factura, nici coletul. Alta stare aleasa in pluginul lor ar porni-o neplatita.
	foreach ( array( 'option_', 'default_option_' ) as $x ) { add_filter( "{$x}fusipatb_default_status", fn() => 'wc-on-hold' ); }
	mro_tbi_calcul_tine();
	$de_vazut = array(); add_action( 'woocommerce_after_order_object_save', function ( $o ) use ( &$de_vazut ) { if ( $o instanceof WC_Order && mro_tbi_nou( $o ) ) { $de_vazut[ $o->get_id() ] = 1; } } );
	add_action( 'shutdown', function () use ( &$de_vazut ) { foreach ( array_keys( $de_vazut ) as $id ) { mro_tbi_aplica( $id ); } }, 5 );
	mro_cron( 'mro_tbi_ora', 'hourly' ); add_action( 'mro_tbi_ora', 'mro_tbi_ora' );
	add_action( 'woocommerce_order_status_changed', function ( $id, $din, $in, $o ) { if ( $o->get_meta( '_mro_tbi_problema' ) ) { $o->delete_meta_data( '_mro_tbi_problema' ); $o->save_meta_data(); } }, 5, 4 );

	// Metoda lipseste unde nu poate merge: pe pagina de plata a unei comenzi vechi pluginul trimite bancii ce e in cos, nu ce e in comanda; o copie pe calculatorul tau ar trimite cereri adevarate.
	add_filter( 'woocommerce_available_payment_gateways', function ( $l ) { if ( isset( $l['tbi_bank'] ) && ( is_wc_endpoint_url( 'order-pay' ) || mro_local() && ! ( defined( 'FUSIPATB_TEST_ENV' ) && FUSIPATB_TEST_ENV ) ) ) { unset( $l['tbi_bank'] ); } return $l; }, 30 );
	add_filter( 'mro_plati_telefon', function ( $l ) { unset( $l['tbi_bank'] ); return $l; } );
	add_action( 'woocommerce_after_checkout_validation', function ( $d, $e ) { if ( 'tbi_bank' === ( $d['payment_method'] ?? '' ) && 'pj' === ( $d['billing_tip'] ?? '' ) ) { $e->add( 'payment', 'Creditul tbi bank e doar pentru persoane fizice. Alege altă plată sau cere factura pe persoană fizică.' ); } }, 10, 2 );
	add_filter( 'woocommerce_gateway_title', fn( $t, $id ) => 'tbi_bank' === $id && in_array( trim( (string) $t ), array( '', 'In rate online, fara card de cumparaturi', 'Pay in installments with tbi bank' ), true ) ? 'În rate, prin tbi bank' : $t, 20, 2 );
	add_filter( 'woocommerce_gateway_description', fn( $d, $id ) => 'tbi_bank' === $id && ( ! is_admin() || wp_doing_ajax() ) ? ( trim( (string) $d ) ?: '<p>Completezi cererea pe pagina tbi bank. Comanda pornește după ce o aprobă.</p>' ) . '<div class="mro-rate">' . mro_tbi_lege() . '</div>' : $d, 20, 2 );

	// Sub butonul lor, doar daca s-a afisat. Cand il ascund (pret prea mic), dispare si textul: vezi stil.css.
	$loc = (string) get_option( 'fusipatb_button_placement', '' ) ?: 'woocommerce_after_add_to_cart_button';
	add_action( $loc, fn() => ob_start(), 0 ); add_action( $loc, function () { $h = (string) ob_get_clean(); echo $h . ( str_contains( $h, 'tbi_button_container' ) ? '<div class="mro-rate mro-rate--tbi">' . mro_tbi_lege() . '</div>' : '' ); }, 2 ); // phpcs:ignore
	add_action( 'woocommerce_after_cart_totals', function () { if ( WC()->cart && isset( WC()->payment_gateways()->get_available_payment_gateways()['tbi_bank'] ) && get_option( 'fusipatb_cart_checked', 2 ) ) { echo '<div class="mro-rate mro-rate--tbi">' . mro_tbi_lege() . '</div>'; } }, 11 ); // phpcs:ignore
	// Fontul lor vine de la Google, care ar afla astfel adresa IP a fiecarui vizitator, inainte de orice acord. Butonul il ia pe cel al magazinului.
	add_action( 'wp_enqueue_scripts', fn() => wp_dequeue_style( 'googlFonts' ), 99 );

	// Ce afla clientul.
	add_filter( 'woocommerce_thankyou_order_received_text', fn( $t, $o = null ) => $o instanceof WC_Order && mro_tbi_e( $o ) && $o->has_status( 'on-hold' ) ? esc_html( mro_tbi_urmeaza() ) : $t, 30, 2 );
	add_action( 'woocommerce_email_before_order_table', function ( $o, $admin, $simplu ) { if ( ! $admin && $o instanceof WC_Order && mro_tbi_e( $o ) && $o->has_status( 'on-hold' ) ) { echo $simplu ? mro_tbi_urmeaza() . "\n\n" : '<p>' . esc_html( mro_tbi_urmeaza() ) . '</p>'; } }, 9, 3 ); // phpcs:ignore
	add_filter( 'mro_pas_plata', fn( $x, $o ) => mro_tbi_e( $o ) ? ( $o->get_date_paid() ? array( 'tbi bank a aprobat creditul', $x[1] ?? '' ) : array( 'Așteptăm răspunsul tbi bank', '' ) ) : $x, 10, 2 );
	$al_lui = false; add_action( 'woocommerce_email_header', function ( $h, $e = null ) use ( &$al_lui ) { $o = $e->object ?? null; $al_lui = $o instanceof WC_Order && mro_tbi_e( $o ) && 'customer_failed_order' === $e->id; }, 1, 2 );
	add_filter( 'gettext_woocommerce', function ( $t, $o ) use ( &$al_lui ) { return $al_lui && "Unfortunately, we couldn't complete your order due to an issue with your payment method." === $o ? 'Creditul de la tbi bank nu a fost aprobat sau cererea nu a fost terminată, deci comanda ta nu a pornit încă. Am păstrat-o cum ai făcut-o.' : $t; }, 20, 2 );

	// In panou.
	add_action( 'woocommerce_admin_order_data_after_order_details', function ( $o ) {
		if ( ! mro_tbi_e( $o ) ) { return; } $r = mro_tbi_raspuns( $o ); $p = (string) $o->get_meta( '_mro_tbi_problema' );
		echo '<p class="form-field form-field-wide"><strong>tbi bank:</strong> ' . esc_html( array( 'aprobat' => 'creditul e aprobat.', 'respins' => 'creditul nu a fost aprobat.', 'anulat' => 'cererea a fost anulată.' )[ $r ] ?? 'așteptăm răspunsul. Nu trimite produsele până atunci.' ) . ( $p ? '<br><span style="color:#b32d2e">' . esc_html( $p ) . '</span>' : '' ) . '</p>';
	} );
	add_action( 'woocommerce_order_item_add_action_buttons', function ( $o ) { if ( mro_tbi_e( $o ) && $o->get_date_paid() && (float) $o->get_remaining_refund_amount() > 0 ) { echo '<span class="mro-inapoi" style="display:block;clear:both;padding:10px 0 0;text-align:left;max-width:70ch;color:#8a2424"><strong>Comanda e plătită prin tbi bank.</strong> La retur sau anulare îi anunți pe ei, iar ei închid sau micșorează creditul. Clientului nu îi trimiți tu bani. „Rambursează” de aici doar notează suma în comandă.</span>'; } } );
	add_filter( 'mro_liste_comenzi', fn( $l ) => $l + array( 'rate' => array( 'în rate, cu răspunsul tbi bank de verificat', '_mro_tbi_problema' ) ) );
	add_filter( 'mro_de_facut', function ( $l ) { $l[] = array( mro_numara_comenzi( '_mro_tbi_problema' ), 'comandă în rate, de lămurit cu tbi bank', 'comenzi în rate, de lămurit cu tbi bank', 'admin.php?page=wc-orders&mro_lista=rate' ); return $l; } );
}

/** Ce lipseste ca ratele tbi sa mearga, pentru Magazin > Verificare. */
function mro_tbi_probleme(): array {
	$g = WC()->payment_gateways()->payment_gateways()['tbi_bank'] ?? null; $x = trim( (string) mro_set( 'rate', 'exemplu' ) ); if ( ! $g ) { return array( 'Pluginul tbi bank nu e pornit. Instalează „Fusion Pay by tbi bank” din Module > Adaugă modul.' ); }
	$chei = get_option( 'fusipatb_reseller_code' ) && get_option( 'fusipatb_reseller_key' );
	return array_filter( array(
		! $chei ? 'Lipsesc codul și cheia de comerciant. Le primești de la tbi bank și le scrii în pagina pluginului lor.' : ( ! get_option( 'fusipatb_checkout_status' ) ? 'tbi bank nu recunoaște contul, deci nu apar nici butonul, nici metoda de plată. Compară datele din pagina pluginului lor cu cele primite.' : '' ),
		'yes' !== $g->enabled ? 'Metoda tbi bank e oprită în WooCommerce > Setări > Plăți.' : '', $chei && ! get_option( 'fusipatb_product_checked', 2 ) ? 'Butonul cu rata pe produs e oprit în pagina pluginului tbi.' : '',
		'' === $x ? 'Lipsește exemplul de calcul. Cere-l de la tbi bank și scrie-l în Magazin > Funcții > Rate: legea îl cere lângă orice rată.' : ( ! preg_match( '/\bDAE\b/u', $x ) ? 'Exemplul de calcul de la tbi bank nu spune cât e DAE.' : '' ),
	) );
}
