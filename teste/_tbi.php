<?php
/**
 * Inlocuitor pentru Fusion Pay by tbi bank 3.3, facut dupa codul lui public: aceeasi metoda, aceleasi optiuni, acelasi buton pe produs si in cos, aceeasi cerere pentru rata si
 * acelasi semn in comanda. Confirmarea bancii vine la aceeasi adresa, dar fara semnatura si criptare. Se vede doar cu optiunea proba_tbi; serverul lor e simulat cu
 * proba_tbi => bun | cade | eroare, iar cererile primite se numara in proba_tbi_cereri. Il incarca un mu-plugin scris de rate.php.
 */
defined( 'ABSPATH' ) || exit;
if ( ! defined( 'FUSIPATB_TEST_ENV' ) ) { define( 'FUSIPATB_TEST_ENV', 'real' !== get_option( 'proba_tbi' ) ); }

class Tbi_Fals extends WC_Payment_Gateway {
	public function __construct() {
		$this->id = 'tbi_bank'; $this->method_title = 'Pay in installments with tbi bank'; $this->has_fields = false; $this->supports = array( 'products' );
		$this->form_fields = array( 'enabled' => array( 'type' => 'checkbox', 'default' => 'yes' ), 'title' => array( 'type' => 'text', 'default' => 'In rate online, fara card de cumparaturi' ), 'description' => array( 'type' => 'text', 'default' => '' ) );
		$this->init_settings(); $this->enabled = $this->get_option( 'enabled' ); $this->title = $this->get_option( 'title' ); $this->description = $this->get_option( 'description' );
	}
	public function is_available() { return parent::is_available() && get_option( 'fusipatb_reseller_code' ) && get_option( 'fusipatb_reseller_key' ); }
	public function process_payment( $id ) {
		$o = wc_get_order( $id ); $o->set_status( get_option( 'fusipatb_default_status' ), 'Order is created programmatically' ); $o->update_meta_data( '_fusipatb_checkout_status', 'Draft' ); $o->save();
		WC()->cart->empty_cart(); return array( 'result' => 'success', 'redirect' => 'https://ro.tbi-uat.online/application/' . $id );
	}
}
/** Ca InstallmentCalculator::calculate(): o cerere la fiecare afisare, fara sa tina minte nimic. */
function fusipatb_calculate_installments( $suma ) {
	$r = wp_remote_post( 'https://ro.tbi-uat.online/admin-0071/merchant_settings/render-button', array( 'timeout' => 10, 'body' => array( 'reseller_code' => get_option( 'fusipatb_reseller_code' ), 'reseller_key' => get_option( 'fusipatb_reseller_key' ), 'amount' => number_format( (float) $suma, 2, '.', '' ), 'currency' => 'RON' ) ) );
	if ( is_wp_error( $r ) || 200 !== wp_remote_retrieve_response_code( $r ) ) { return array( 'success' => false ); } $j = json_decode( wp_remote_retrieve_body( $r ), true ); return isset( $j['error'] ) && ! $j['error'] ? array( 'success' => true, 'data' => $j['data'] ) : array( 'success' => false );
}
// Serverul bancii.
add_filter( 'pre_http_request', function ( $r, $a, $u ) {
	if ( false !== $r || ! str_contains( $u, 'tbi-uat.online' ) ) { return $r; } update_option( 'proba_tbi_cereri', (int) get_option( 'proba_tbi_cereri' ) + 1 ); update_option( 'proba_tbi_asteapta', $a['timeout'] );
	$x = 'cade' === get_option( 'proba_tbi' ) ? new WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out' ) : array( 'headers' => array(), 'cookies' => array(), 'filename' => null, 'response' => array( 'code' => 200, 'message' => 'OK' ), 'body' => wp_json_encode( 'eroare' === get_option( 'proba_tbi' ) ? array( 'error' => 7 ) : array( 'error' => 0, 'data' => array( 'button_text' => 'de la {installment} LEI / lună', 'installment_amount' => round( (float) $a['body']['amount'] * 1.6 / 36, 2 ), 'installments' => 36 ) ) ) );
	do_action( 'http_api_debug', $x, 'response', 'WpOrg\\Requests\\Requests', $a, $u ); return $x; // WordPress il anunta doar dupa o cerere adevarata
}, 99, 3 );
add_filter( 'woocommerce_payment_gateways', fn( $l ) => get_option( 'proba_tbi' ) ? array_merge( $l, array( 'Tbi_Fals' ) ) : $l );
add_action( 'init', function () {
	if ( ! get_option( 'proba_tbi' ) ) { return; }
	add_action( get_option( 'fusipatb_button_placement', 'woocommerce_after_add_to_cart_button' ), function () {
		global $product; if ( ! $product || ! get_option( 'fusipatb_product_checked', 2 ) || ! get_option( 'fusipatb_checkout_status' ) ) { return; } $pret = (float) wc_get_price_including_tax( $product ); $mic = $pret < 100; $c = $mic ? array( 'success' => false ) : fusipatb_calculate_installments( $pret );
		echo '<div class="tbi_button_container2" id="tbi_button_container"' . ( $mic ? ' style="display:none"' : '' ) . '><div class="tbi_button2" id="tbi_button"><div class="tbi_button_body2" id="tbi_button_body" data-price="' . esc_attr( $pret ) . '"><div class="tbi_button_line">Cumpără cu <b>tbi bank</b></div><div class="tbi_button_line">' . esc_html( $c['success'] ? str_replace( '{installment}', (string) $c['data']['installment_amount'], $c['data']['button_text'] ) : 'de la {installment} LEI / lună' ) . '</div></div></div></div>';
	}, 1 );
	add_action( 'woocommerce_after_cart_totals', fn() => get_option( 'fusipatb_cart_checked', 2 ) ? print '<div class="tbi_button_container2" id="tbi_button_container"><div class="tbi_button2" id="tbi_button">tbi bank</div></div>' : null );
	add_action( 'wp_enqueue_scripts', fn() => wp_enqueue_style( 'googlFonts', 'https://fonts.googleapis.com/css2?family=Inter', array(), null ) ); // phpcs:ignore
} );
add_action( 'rest_api_init', fn() => register_rest_route( 'api/tbi/v1', '/tbi-api-gateway', array( 'methods' => 'POST', 'permission_callback' => '__return_true', 'callback' => function ( $r ) {
	$o = wc_get_order( (int) $r['order_id'] ); if ( $o ) { $o->update_meta_data( '_fusipatb_checkout_status', (string) $r['status'] ); $o->save(); } return array( 'order_id' => (int) $r['order_id'], 'key' => 0 );
} ) ) );
