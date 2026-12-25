<?php
/**
 * Procesatoarele stiute: pluginul, metoda vazuta de client, unde isi tin cheile si ce setari se potrivesc aici. Cheile se scriu in panou, nu in fisierul
 * clientului. Unul nou se adauga in lista de mai jos sau cu filtrul mro_procesatoare; restul functiei merge la fel pentru oricare.
 * Numele setarilor sunt din codul lor public: Stripe 11.3.0, PayU 2.12.4, Netopia 1.4.4.
 */
defined( 'ABSPATH' ) || exit;
if ( function_exists( 'mro_procesatoare' ) ) { return; }

/**
 * metoda     id-ul metodei din WooCommerce; ale_lui: cu ce incep id-urile tuturor metodelor din plugin
 * api        cu ce incepe adresa la care confirma plata (?wc-api=…), daca raspunsurile lui trebuie pazite; vezi „raspunsurile bancii” in modul.php
 * test       e pe modul de test?
 * lipsa      cheile necompletate, pentru modul de test sau pentru cel real
 * probleme   setari care strica ceva, spuse pe intelesul celui care le poate schimba
 * setari     puse cand il alegi, pe metode; optiuni: la fel, pentru setarile tinute in alta parte; pe_test: doar daca nu are inca cheile reale
 * rambursare ce scrie in comanda, daca banii nu se pot da inapoi din ea
 */
function mro_procesatoare(): array {
	$o = fn( string $k ): array => (array) get_option( $k, array() ); $gol = fn( array $s, array $chei ): array => array_values( array_filter( $chei, fn( $k ) => '' === trim( (string) ( $s[ $k ] ?? '' ) ), ARRAY_FILTER_USE_KEY ) );
	return (array) apply_filters( 'mro_procesatoare', array(
		'stripe'  => array(
			'nume' => 'Stripe', 'plugin' => 'woocommerce-gateway-stripe', 'metoda' => 'stripe', 'ale_lui' => 'stripe', 'rambursare' => '',
			'cookies' => '__stripe_mid (1 an) și __stripe_sid (30 de minute): le pune Stripe când plătești cu cardul, ca să recunoască încercările de fraudă.',
			'test'     => fn() => 'no' !== ( $o( 'woocommerce_stripe_settings' )['testmode'] ?? 'yes' ),
			'lipsa'    => function ( bool $test ) use ( $o, $gol ) { $t = $test ? 'test_' : ''; return $gol( $o( 'woocommerce_stripe_settings' ), array( "{$t}publishable_key" => 'cheia publicabilă', "{$t}secret_key" => 'cheia secretă', "{$t}webhook_secret" => 'secretul webhookului' ) ); },
			'probleme' => fn() => 'no' !== ( $o( 'woocommerce_stripe_settings' )['express_checkout'] ?? 'yes' ) && mro_activ( 'comenzi-false' ) && ! mro_set( 'comenzi-false', 'api' ) ? array( 'Butoanele Apple Pay și Google Pay sunt pornite, dar comenzile prin API sunt oprite, deci nu merg. Oprește-le din Stripe sau pornește „Permite comenzi prin API” la Protecție la comenzi false.' ) : array(),
			'setari'   => array( 'stripe' => array( 'enabled' => 'yes', 'express_checkout' => 'no' ) ), 'pe_test' => array( 'stripe' => array( 'testmode' => 'yes' ) ),
		),
		'payu'    => array(
			'nume' => 'PayU', 'plugin' => 'woo-payu-payment-gateway', 'metoda' => 'payustandard', 'ale_lui' => 'payu', 'api' => 'wc_gateway_payu', 'rambursare' => '',
			'test'     => fn() => 'yes' === ( $o( 'woocommerce_payustandard_settings' )['sandbox'] ?? 'no' ),
			// Cheile sunt cele globale sau, daca debifezi asta la metoda, ale ei.
			'lipsa'    => function ( bool $test ) use ( $o, $gol ) { $s = $o( 'woocommerce_payustandard_settings' ); $g = 'yes' === ( $s['use_global'] ?? 'yes' ); $t = ( $g ? 'global_' : '' ) . ( $test ? 'sandbox_' : '' ); return $gol( $g ? $o( 'payu_settings_option_name' ) : $s, array( "{$t}pos_id" => 'POS ID', "{$t}md5" => 'a doua cheie (MD5)', "{$t}client_id" => 'OAuth client_id', "{$t}client_secret" => 'OAuth client_secret' ) ); },
			// „În așteptare” scade stocul si trimite confirmarea inainte ca omul sa plateasca.
			'probleme' => fn() => 'pending' !== ( $o( 'payu_settings_option_name' )['global_default_on_hold_status'] ?? '' ) ? array( 'Cât timp clientul e pe pagina PayU, comanda trebuie să fie „Plată în așteptare”. Altfel stocul scade și confirmarea pleacă înainte de plată.' ) : array(),
			'setari'   => array( 'payustandard' => array( 'enabled' => 'yes', 'description' => 'Introduci datele cardului pe pagina securizată PayU, apoi te întorci aici.' ), 'payulistbanks' => array( 'enabled' => 'no' ), 'payucreditcard' => array( 'enabled' => 'no' ) ),
			// Reclama la rate apare implicit pe lista, pe produs, in cos si la comanda; are rost doar cu contract de rate.
			'optiuni'  => array( 'payu_settings_option_name' => array( 'global_default_on_hold_status' => 'pending', 'global_after_canceled_payment_status' => 'failed' ) + array_fill_keys( array( 'credit_widget_on_listings', 'credit_widget_on_product_page', 'credit_widget_on_cart_page', 'credit_widget_on_checkout_page' ), 'no' ) ), 'pe_test' => array( 'payustandard' => array( 'sandbox' => 'yes' ) ),
		),
		'netopia' => array(
			'nume' => 'Netopia', 'plugin' => 'netopia-payments-payment-gateway', 'metoda' => 'netopiapayments', 'ale_lui' => 'netopiapayments', 'api' => 'netopiapayments',
			'rambursare' => 'După ce îi dai înapoi acolo, rambursarea apare singură în comandă, deci nu o mai scrie aici. Produsele le pui în stoc de mână.',
			'test'     => fn() => 'yes' === ( $o( 'woocommerce_netopiapayments_settings' )['environment'] ?? 'no' ),
			'lipsa'    => function ( bool $test ) use ( $o, $gol ) { $t = $test ? 'sandbox' : 'live'; $s = $o( 'woocommerce_netopiapayments_settings' ); foreach ( array( 'cer', 'key' ) as $k ) { $s[ $k ] = (string) get_option( "woocommerce_netopiapayments_{$t}_{$k}_content", '' ); } return $gol( $s, array( 'account_id' => 'semnătura contului', 'cer' => 'certificatul (.cer)', 'key' => 'cheia privată (.key)' ) ); },
			'probleme' => fn() => array(),
			'setari'   => array( 'netopiapayments' => array( 'enabled' => 'yes', 'description' => 'Introduci datele cardului pe pagina securizată Netopia, apoi te întorci aici.', 'default_status' => 'processing' ) ), 'pe_test' => array( 'netopiapayments' => array( 'environment' => 'yes' ) ),
		),
	) );
}

/** Procesatorul ales in setari sau, daca nu s-a ales niciunul, cel al carui plugin e pornit. Gol cand nu se plateste cu cardul. */
function mro_procesator(): array {
	$l = mro_procesatoare(); $k = (string) mro_set( 'plata-card', 'procesator' );
	if ( ! isset( $l[ $k ] ) ) { $k = ''; foreach ( $l as $x => $p ) { if ( preg_grep( '#^' . preg_quote( $p['plugin'], '#' ) . '/#', (array) get_option( 'active_plugins', array() ) ) ) { $k = $x; break; } } }
	return $k ? array( 'cheie' => $k ) + $l[ $k ] + array( 'cookies' => '', 'optiuni' => array(), 'pe_test' => array() ) : array();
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
