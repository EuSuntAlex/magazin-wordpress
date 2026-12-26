<?php
/**
 * Procesatoarele stiute: pluginul, metoda vazuta de client, unde isi tin cheile si ce setari se potrivesc aici. Cheile se scriu in panou, nu in fisierul
 * clientului. Unul nou se adauga in lista de mai jos sau cu filtrul mro_procesatoare; restul functiei merge la fel pentru oricare.
 * Verificate pe pluginurile lor, Stripe 11.3.0, PayU 2.12.4 si Netopia 1.4.4, cu raspunsurile bancii simulate.
 */
defined( 'ABSPATH' ) || exit;
if ( function_exists( 'mro_procesatoare' ) ) { return; }

/**
 * metoda     id-ul metodei din WooCommerce; ale_lui: cu ce incep id-urile tuturor metodelor din plugin
 * api        cu ce incepe adresa la care confirma plata (?wc-api=…), daca raspunsurile lui trebuie pazite; vezi „raspunsurile bancii” in modul.php
 * tranzactie incercarea despre care e raspunsul; reia: o plata anulata inainte sa treaca lasa comanda de platit, nu o inchide
 * test       e pe modul de test?
 * lipsa      cheile necompletate, pentru modul de test sau pentru cel real; ascunde: pluginul arata metoda si fara ele; chei_in: pagina unde se scriu, daca nu e cea a metodei
 * primeste   procesatorul recunoaste cheile? lipseste unde nu se poate afla fara o plata
 * probleme   setari care strica ceva, spuse pe intelesul celui care le poate schimba
 * setari     puse cand il alegi, pe metode; optiuni: la fel, pentru setarile tinute in alta parte; pe_test: doar daca nu are inca cheile reale
 * texte      ce spune pluginul in engleza sau fara diacritice, clientului ori in notele comenzii
 * porneste   ce mai trebuie potrivit in pluginul lui, la fiecare pagina
 * rambursare ce scrie in comanda, daca banii nu se pot da inapoi din ea
 * rate       false: nu are rate cu cardurile din Romania, deci functia „Rate” nu le arata
 */
function mro_procesatoare(): array {
	$o = fn( string $k ): array => (array) get_option( $k, array() ); $gol = fn( array $s, array $chei ): array => array_values( array_filter( $chei, fn( $k ) => '' === trim( (string) ( $s[ $k ] ?? '' ) ), ARRAY_FILTER_USE_KEY ) );
	return (array) apply_filters( 'mro_procesatoare', array(
		'stripe'  => array(
			'nume' => 'Stripe', 'plugin' => 'woocommerce-gateway-stripe', 'metoda' => 'stripe', 'ale_lui' => 'stripe', 'rambursare' => '', 'rate' => false,
			'cookies' => '__stripe_mid (1 an) și __stripe_sid (30 de minute): le pune Stripe pe pagina de comandă, ca să recunoască încercările de fraudă.',
			'test'     => fn() => 'no' !== ( $o( 'woocommerce_stripe_settings' )['testmode'] ?? 'yes' ),
			'lipsa'    => function ( bool $test ) use ( $o, $gol ) { $t = $test ? 'test_' : ''; return $gol( $o( 'woocommerce_stripe_settings' ), array( "{$t}publishable_key" => 'cheia publicabilă', "{$t}secret_key" => 'cheia secretă' ) ); },
			'primeste' => function () { $c = class_exists( 'WC_Stripe' ) ? WC_Stripe::get_instance()->account ?? null : null; return ! is_callable( array( $c, 'get_cached_account_data' ) ) || $c->get_cached_account_data(); },
			'probleme' => function () use ( $o ) {
				$s = $o( 'woocommerce_stripe_settings' ); $t = 'no' !== ( $s['testmode'] ?? 'yes' ) ? 'test_' : ''; $e = array();
				if ( ! empty( $s[ "{$t}secret_key" ] ) && empty( $s[ "{$t}webhook_secret" ] ) ) { $e[] = 'Lipsește secretul webhookului: o plată aprobată după ce clientul a închis pagina ar rămâne neconfirmată, iar banii dați înapoi din contul Stripe nu ar apărea în comandă.'; }
				if ( 'no' !== ( $s['express_checkout'] ?? 'yes' ) && mro_activ( 'comenzi-false' ) && ! mro_set( 'comenzi-false', 'api' ) ) { $e[] = 'Butoanele Apple Pay și Google Pay sunt pornite în Stripe, dar clienții nu le văd: ele comandă prin API, iar comenzile prin API sunt oprite. Oprește-le din setările Stripe sau, dacă le vrei, pornește „Permite comenzi prin API” la Protecție la comenzi false.'; }
				if ( ! glob( WP_LANG_DIR . '/plugins/woocommerce-gateway-stripe-ro_RO.*' ) ) { $e[] = 'Mesajele Stripe către client sunt în engleză. Apasă „Actualizează traducerile” în Panou control > Actualizări.'; } return $e;
			},
			// Doar cardul. Butonul Link si salvarea cardurilor pornesc singure; a doua ar tine la noi ultimele cifre ale cardului. Celelalte doua pornesc cand te
			// conectezi cu butonul Stripe: schimba formularul si ofera clientului plata in alta moneda, cu comision.
			'setari'   => array( 'stripe' => array( 'enabled' => 'yes', 'express_checkout' => 'no', 'upe_checkout_experience_accepted_payments' => array( 'card' ), 'saved_cards' => 'no', 'optimized_checkout_element' => 'no', 'adaptive_pricing' => 'no' ) ), 'pe_test' => array( 'stripe' => array( 'testmode' => 'yes' ) ),
			// Restul vine din traducerea lor. Numele acesta se scrie in comanda, deci ar aparea in emailuri si in cont in locul celui ales de tine.
			'texte'    => fn() => array( 'Credit / Debit Card' => (string) mro_set( 'plata-card', 'titlu' ) ),
			'porneste' => function () {
				// Scriptul Stripe pune cookie-uri, deci se incarca unde se plateste, nu si pe pagina produsului sau in cos.
				foreach ( array( 'product', 'cart' ) as $x ) { add_filter( "wc_stripe_load_scripts_on_{$x}_page_when_prbs_disabled", '__return_false' ); }
				// Butoanele rapide comanda prin API. Cand te conectezi cu butonul Stripe, le porneste contul lor, orice ar scrie in setarile de aici.
				if ( mro_activ( 'comenzi-false' ) && ! mro_set( 'comenzi-false', 'api' ) ) {
					add_filter( 'wc_stripe_hide_payment_request_on_product_page', '__return_true', 99 ); foreach ( array( 'cart', 'checkout' ) as $x ) { add_filter( "wc_stripe_show_payment_request_on_$x", '__return_false', 99 ); }
					add_action( 'wp_footer', fn() => is_product() || is_cart() ? wp_dequeue_script( 'stripe' ) : null, 15 ); // il adauga in subsol, si cand butoanele sunt doar ascunse
				}
			},
		),
		'payu'    => array(
			'nume' => 'PayU', 'plugin' => 'woo-payu-payment-gateway', 'metoda' => 'payustandard', 'ale_lui' => 'payu', 'api' => 'wc_gateway_payu', 'chei_in' => 'admin.php?page=payu-settings', 'rambursare' => '',
			'tranzactie' => fn() => (string) ( json_decode( (string) file_get_contents( 'php://input' ) )->order->orderId ?? '' ),
			'test'     => fn() => 'yes' === ( $o( 'woocommerce_payustandard_settings' )['sandbox'] ?? 'no' ),
			// Cheile sunt cele globale sau, daca debifezi asta la metoda, ale ei.
			'lipsa'    => function ( bool $test ) use ( $o, $gol ) { $s = $o( 'woocommerce_payustandard_settings' ); $g = 'yes' === ( $s['use_global'] ?? 'yes' ); $t = ( $g ? 'global_' : '' ) . ( $test ? 'sandbox_' : '' ); return $gol( $g ? $o( 'payu_settings_option_name' ) : $s, array( "{$t}pos_id" => 'POS ID', "{$t}md5" => 'a doua cheie (MD5)', "{$t}client_id" => 'OAuth client_id', "{$t}client_secret" => 'OAuth client_secret' ) ); },
			// Pluginul le incearca la fiecare comanda si, daca nu merg, ascunde metoda fara sa spuna nimanui.
			'primeste' => fn( $g ) => ! is_callable( array( $g, 'try_retrieve_banks' ) ) || $g->try_retrieve_banks(),
			// „În așteptare” scade stocul si trimite confirmarea inainte ca omul sa plateasca.
			'probleme' => fn() => 'pending' !== ( $o( 'payu_settings_option_name' )['global_default_on_hold_status'] ?? '' ) ? array( 'Cât timp clientul e pe pagina PayU, comanda trebuie să fie „Plată în așteptare”. Altfel stocul scade și confirmarea pleacă înainte de plată.' ) : array(),
			'setari'   => array( 'payustandard' => array( 'enabled' => 'yes', 'description' => 'Introduci datele cardului pe pagina securizată PayU, apoi te întorci aici.' ), 'payulistbanks' => array( 'enabled' => 'no' ), 'payucreditcard' => array( 'enabled' => 'no' ) ),
			// Verificarea lui de pe pagina de multumire o dubleaza pe a noastra, in engleza, si se uita tot in comanda, nu la PayU. Reclama la rate apare implicit pe
			// lista, pe produs, in cos si la comanda; are rost doar cu contract de rate.
			'optiuni'  => array( 'payu_settings_option_name' => array( 'global_default_on_hold_status' => 'pending', 'global_after_canceled_payment_status' => 'failed', 'global_retrieve_payment_status' => 'no' ) + array_fill_keys( array( 'credit_widget_on_listings', 'credit_widget_on_product_page', 'credit_widget_on_cart_page', 'credit_widget_on_checkout_page' ), 'no' ) ), 'pe_test' => array( 'payustandard' => array( 'sandbox' => 'yes' ) ),
			'texte'    => fn() => array_fill_keys( array( 'Payment error: ', 'Payment error. Status code: ' ), 'Plata cu cardul nu a pornit. Încearcă din nou sau alege altă metodă. Codul erorii: ' ) + array(
				'Awaiting PayU payment.' => 'Clientul e pe pagina PayU.', 'Payment has been cancelled.' => 'Plata a fost refuzată sau clientul a renunțat la ea.', 'Payment has been put on hold - merchant must approve this payment manually.' => 'Plata așteaptă să o aprobi în contul PayU.', 'Awaiting receipt of payment' => 'Plată de aprobat în PayU', 'has status' => 'are starea', 'Refund of: ' => 'Rambursare', ' for order: ' => ' pentru comanda ',
				'[PayU] Notification ignored: currency or amount mismatch. PayU status %1$s, PayU order %2$s: %3$s %4$s, order: %5$s %6$s.' => '[PayU] Răspuns nefolosit: suma sau moneda nu se potrivește. Plata %2$s, starea %1$s: %3$s %4$s la PayU, %5$s %6$s în comandă, ambele în bani.',
			),
			'porneste' => fn() => add_action( 'wp_enqueue_scripts', function () { if ( ! is_checkout() ) { wp_dequeue_script( 'payu-gateway' ); wp_dequeue_style( 'payu-gateway' ); } }, 99 ),
		),
		'netopia' => array(
			'nume' => 'Netopia', 'plugin' => 'netopia-payments-payment-gateway', 'metoda' => 'netopiapayments', 'ale_lui' => 'netopiapayments', 'api' => 'netopiapayments', 'reia' => true, 'ascunde' => true,
			'rambursare' => 'După ce îi dai înapoi acolo, rambursarea apare singură în comandă, deci nu o mai scrie aici. Produsele le pui în stoc de mână.',
			'test'     => fn() => 'yes' === ( $o( 'woocommerce_netopiapayments_settings' )['environment'] ?? 'no' ),
			// Daca o versiune noua nu mai cere fisiere, nu stim ce ii lipseste, deci nici nu ii ascundem metoda.
			'lipsa'    => function ( bool $test ) use ( $o, $gol ) {
				$g = WC()->payment_gateways()->payment_gateways()['netopiapayments'] ?? null; if ( $g && ! isset( $g->form_fields['live_cer'] ) ) { return array(); }
				$t = $test ? 'sandbox' : 'live'; $s = $o( 'woocommerce_netopiapayments_settings' ); foreach ( array( 'cer', 'key' ) as $k ) { $s[ $k ] = mro_netopia_cheie_buna( $k, (string) get_option( "woocommerce_netopiapayments_{$t}_{$k}_content", '' ) ) ? 'da' : ''; }
				return $gol( $s, array( 'account_id' => 'semnătura contului', 'cer' => 'certificatul (.cer)', 'key' => 'cheia privată (.key)' ) );
			},
			'probleme' => function () { $d = wp_upload_dir()['basedir']; return array_values( array_map( fn( $f ) => 'Cheia privată Netopia e și în dosarul public uploads, de unde o poate descărca oricine îi știe numele. Șterge fișierul ' . str_replace( ABSPATH, '', $f ) . ': magazinul o ține în baza de date.', array_filter( array_merge( glob( "$d/*.key" ) ?: array(), glob( "$d/[0-9]*/*/*.key" ) ?: array() ), fn( $f ) => str_contains( (string) file_get_contents( $f, false, null, 0, 100 ), 'PRIVATE KEY' ) ) ) ); },
			'setari'   => array( 'netopiapayments' => array( 'enabled' => 'yes', 'description' => 'Introduci datele cardului pe pagina securizată Netopia, apoi te întorci aici.', 'default_status' => 'processing' ) ), 'pe_test' => array( 'netopiapayments' => array( 'environment' => 'yes' ) ),
			'texte'    => fn() => array(
				'Multumim pentru comanda, te redirectionam in pagina de plata NETOPIA payments.' => 'Te ducem pe pagina de plată Netopia. Dacă nu se deschide singură, apasă „Mergi la plată”.', 'Iti multumim pentru comanda. Te redirectionam catre NETOPIA payments pentru plata.' => 'Te ducem pe pagina de plată Netopia.',
				'Plateste prin NETOPIA payments' => 'Mergi la plată', 'Anuleaza comanda &amp; goleste cosul' => 'Anulează comanda', 'Alege metoda de plata.' => 'Alege metoda de plată.',
			),
			'porneste' => fn() => add_action( 'woocommerce_update_options_payment_gateways_netopiapayments', 'mro_netopia_chei', 5 ),
		),
	) );
}

/** Procesatorul ales in setari sau, daca nu s-a ales niciunul, cel al carui plugin e pornit. Gol cand nu se plateste cu cardul. */
function mro_procesator(): array {
	$l = mro_procesatoare(); $k = (string) mro_set( 'plata-card', 'procesator' );
	if ( ! isset( $l[ $k ] ) ) { $k = ''; foreach ( $l as $x => $p ) { if ( preg_grep( '#^' . preg_quote( $p['plugin'], '#' ) . '/#', (array) get_option( 'active_plugins', array() ) ) ) { $k = $x; break; } } }
	return $k ? array( 'cheie' => $k ) + $l[ $k ] + array( 'cookies' => '', 'optiuni' => array(), 'pe_test' => array() ) : array();
}

/** Procesatorul al carui raspuns se scrie chiar acum in comanda, daca e unul dintre cei paziti. Gol in rest. */
function mro_procesator_raspunde(): array {
	$a = preg_grep( '/^woocommerce_api_/', $GLOBALS['wp_current_filter'] ?? array() );
	foreach ( $a ? mro_procesatoare() : array() as $p ) { if ( ! empty( $p['api'] ) && preg_grep( '/^woocommerce_api_' . preg_quote( $p['api'], '/' ) . '/', $a ) ) { return $p; } } return array();
}

/**
 * Pune setarile potrivite la procesatorul ales, o singura data, dupa ce pluginul lui e pornit: ce schimbi apoi in panou ramane. Cel de dinainte se
 * opreste, ca un client sa nu vada doua metode cu cardul. Intoarce false cat timp pluginul lipseste.
 */
function mro_procesator_pregateste(): bool {
	$l = mro_procesatoare(); $nou = (string) mro_set( 'plata-card', 'procesator' ); $vechi = (string) get_option( 'mro_procesator', '' ); if ( $nou === $vechi ) { return true; }
	$g = WC()->payment_gateways()->payment_gateways(); $p = $l[ $nou ] ?? null; if ( $p && ! isset( $g[ $p['metoda'] ] ) ) { return false; }
	$pune = function ( array $x ) use ( $g ) { foreach ( $x as $m => $s ) { foreach ( isset( $g[ $m ] ) ? $s : array() as $k => $v ) { $g[ $m ]->update_option( $k, $v ); } } };
	if ( isset( $l[ $vechi ] ) ) { $pune( array_map( fn() => array( 'enabled' => 'no' ), array_filter( $g, fn( $x ) => 'yes' === $x->enabled && str_starts_with( $x->id, $l[ $vechi ]['ale_lui'] ) ) ) ); }
	if ( $p ) {
		$pune( $p['setari'] ); if ( $p['lipsa']( false ) ) { $pune( $p['pe_test'] ?? array() ); } // fara cheile reale, porneste pe test: nimeni nu plateste din greseala
		foreach ( $p['optiuni'] ?? array() as $k => $v ) { update_option( $k, $v + (array) get_option( $k, array() ) ); }
		// Prima in lista, deci si cea aleasa din start: banii vin imediat si nu are taxa. Daca ai mutat-o tu, ramane unde ai pus-o.
		$r = array_filter( (array) get_option( 'woocommerce_gateway_order', array() ), 'is_numeric' ); if ( ! isset( $r[ $p['metoda'] ] ) ) { update_option( 'woocommerce_gateway_order', array( $p['metoda'] => 0 ) + array_map( fn( $n ) => (int) $n + 1, $r ) ); }
	}
	update_option( 'mro_procesator', $nou, false ); return true;
}

function mro_netopia_cheie_buna( string $k, string $x ): bool { return str_contains( $x, '-----BEGIN' ) && ( 'cer' === $k ? @openssl_pkey_get_public( $x ) : @openssl_pkey_get_private( $x ) ); } // phpcs:ignore
/**
 * Certificatul si cheia privata din formularul Netopia, direct in baza de date. Pluginul le-ar copia intai in uploads, de unde cheia se poate descarca, iar pe
 * PHP 8.5 nici nu reuseste: WordPress nu mai recunoaste fisierele .cer si .key drept text. O versiune care le tine altfel ramane sa le salveze singura.
 */
function mro_netopia_chei(): void {
	$g = WC()->payment_gateways()->payment_gateways()['netopiapayments'] ?? null; if ( ! is_callable( array( $g, 'updateCertificateContent' ) ) || ! current_user_can( 'manage_woocommerce' ) ) { return; }
	$gata = array(); $rele = array(); foreach ( array( 'live' => 'modul real', 'sandbox' => 'modul de test' ) as $m => $unde ) { foreach ( array( 'cer' => 'certificatul', 'key' => 'cheia privată' ) as $k => $ce ) {
		$c = "woocommerce_netopiapayments_{$m}_{$k}"; $f = $_FILES[ $c ] ?? array(); if ( empty( $f['tmp_name'] ) || ! is_uploaded_file( $f['tmp_name'] ) ) { continue; } // phpcs:ignore
		$x = (string) file_get_contents( $f['tmp_name'], false, null, 0, 20 * KB_IN_BYTES ); $_FILES[ $c ] = array( 'name' => '', 'type' => '', 'tmp_name' => '', 'error' => UPLOAD_ERR_NO_FILE, 'size' => 0 ); // ca si cum nu l-ar fi ales: pluginul nu il mai copiaza
		if ( mro_netopia_cheie_buna( $k, $x ) ) { $g->updateCertificateContent( "{$c}_content", $x ); $gata[] = "$ce pentru $unde"; } else { $rele[] = 'Fișierul ' . sanitize_file_name( $f['name'] ) . " nu e $ce Netopia, deci nu l-am salvat."; }
	} } $gata = implode( ', ', $gata );
	// WooCommerce arata doar erorile, daca sunt; ce s-a salvat se spune deci in acelasi mesaj.
	if ( $rele ) { WC_Admin_Settings::add_error( implode( ' ', $rele ) . ' Descarcă din nou fișierele din contul Netopia și alege-le în câmpul potrivit: certificatul se termină în .cer, cheia privată în .key.' . ( $gata ? " Am salvat doar $gata." : '' ) ); } elseif ( $gata ) { WC_Admin_Settings::add_message( "Am salvat $gata." ); }
}
