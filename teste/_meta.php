<?php
/**
 * Partea din pluginul Meta simulat care, si la ei, se incarca abia la plugins_loaded 10: functia facebook_for_woocommerce() si clasele. O cheama _retele.php.
 * Pixelul se construieste la init 10, o singura data, si doar daca pluginul are codul lui.
 */
defined( 'ABSPATH' ) || exit;

function facebook_for_woocommerce() { static $i; return $i ??= new WC_Facebookcommerce(); }
class WC_Facebookcommerce {
	private $integration = null;
	public function __construct() { add_action( 'init', array( $this, 'get_integration' ) ); }
	public function get_id() { return 'facebook_for_woocommerce'; }
	public function get_integration() { return $this->integration ??= get_option( 'wc_facebook_pixel_id' ) ? new WC_Facebookcommerce_EventsTracker() : new stdClass(); }
}
class WC_Facebookcommerce_EventsTracker {
	private $is_pixel_enabled = null; private array $amanate = array();
	public function __construct() {
		if ( ! $this->is_pixel_enabled() ) { return; }
		add_action( 'wp_head', array( $this, 'inject_base_pixel' ) ); add_action( 'woocommerce_after_single_product', array( $this, 'inject_view_content_event' ) ); add_action( 'woocommerce_add_to_cart', array( $this, 'inject_add_to_cart_event' ), 40, 4 );
		add_action( 'woocommerce_after_checkout_form', array( $this, 'inject_initiate_checkout_event' ) ); add_action( 'woocommerce_blocks_checkout_enqueue_data', array( $this, 'inject_initiate_checkout_event' ) );
		add_action( 'woocommerce_new_order', array( $this, 'inject_purchase_event' ), 10, 2 ); add_action( 'woocommerce_process_shop_order_meta', array( $this, 'inject_purchase_event' ), 20 ); add_action( 'woocommerce_checkout_update_order_meta', array( $this, 'inject_purchase_event' ), 30 );
		add_action( 'woocommerce_thankyou', array( $this, 'inject_purchase_event' ), 40 ); add_action( 'shutdown', array( $this, 'inject_deferred_purchase_events' ), 5 );
	}
	private function is_pixel_enabled() { return $this->is_pixel_enabled ??= (bool) apply_filters( 'facebook_for_woocommerce_integration_pixel_enabled', true ); }
	private function trimite( string $ce, string $cod = '', int $id = 0, bool $server = true, bool $scrie = true ): void { if ( ! $this->is_pixel_enabled() ) { return; } $cod = $cod ?: wp_generate_uuid4(); if ( $server ) { proba_retea( 'meta', $ce, $cod, $id ); } if ( $scrie ) { echo "<!--meta:$ce:$cod-->"; } } // phpcs:ignore
	public function inject_base_pixel() { echo '<script>/* https://connect.facebook.net/en_US/fbevents.js */</script>'; $this->trimite( 'PageView' ); }
	public function inject_view_content_event() { $this->trimite( 'ViewContent' ); }
	public function inject_add_to_cart_event() { $this->trimite( 'AddToCart', '', 0, true, false ); }
	public function inject_initiate_checkout_event() { $this->trimite( 'InitiateCheckout' ); }
	public function inject_deferred_purchase_events() { $l = $this->amanate; $this->amanate = array(); foreach ( array_keys( $l ) as $id ) { $o = wc_get_order( $id ); if ( $o && $o->get_items() ) { $this->inject_purchase_event( $id, $o ); } } }
	public function inject_purchase_event( $order_id, $order = null ) {
		if ( ! $this->is_pixel_enabled() ) { return; } if ( ! $order instanceof WC_Order || $order->get_id() !== (int) $order_id ) { $order = wc_get_order( $order_id ); } if ( ! $order || 'shop_order' !== $order->get_type() || current_user_can( 'manage_woocommerce' ) ) { return; }
		if ( 'woocommerce_new_order' === current_action() && ! $order->get_items() ) { $this->amanate[ $order_id ] = true; return; }
		$br = 'woocommerce_thankyou' === current_action(); $semn = '_meta_purchase_tracked_' . ( $br ? 'browser' : 'server' ); $server = ! $order->meta_exists( '_meta_purchase_tracked_server' );
		if ( ! in_array( $order->get_status(), array( 'processing', 'completed', 'on-hold', 'pending' ), true ) || $order->meta_exists( $semn ) || 'yes' === get_transient( "_wc_facebook_for_woocommerce_purchase_tracked_{$order_id}_" . ( $br ? 'browser' : 'server' ) ) ) { return; }
		$cod = $order->get_meta( '_meta_event_id' ); if ( ! $cod ) { $cod = wp_generate_uuid4(); $order->add_meta_data( '_meta_event_id', $cod, true ); } set_transient( "_wc_facebook_for_woocommerce_purchase_tracked_{$order_id}_" . ( $br ? 'browser' : 'server' ), 'yes', 45 * MINUTE_IN_SECONDS );
		$order->add_meta_data( $semn, true, true ); $order->save_meta_data(); $this->trimite( 'Purchase', $cod, (int) $order_id, $server, $br );
	}
}
