<?php
/**
 * Pluginurile oficiale Meta for WooCommerce 3.7.10 si TikTok 1.4.5, simulate dupa codul lor: aceleasi clase, aceleasi carlige si prioritati, aceeasi ordine a
 * verificarilor, cu greselile lor cu tot (TikTok trimite aceeasi vanzare de doua ori, Meta numara si comenzi neplatite). Ce ar pleca de pe server se scrie in
 * proba_retele: [reteaua, evenimentul, codul lui, comanda]. Ce ar primi browserul apare in pagina ca <!--retea:eveniment:cod-->.
 */
defined( 'ABSPATH' ) || exit;

function proba_retea( string $retea, string $ce, string $cod, int $comanda = 0 ): void { global $wpdb; $wpdb->insert( $wpdb->options, array( 'option_name' => 'proba_retele_' . uniqid( '', true ), 'option_value' => wp_json_encode( array( $retea, $ce, $cod, $comanda ) ), 'autoload' => 'off' ) ); }
/** Ce a plecat pana acum spre serverele lor, in ordine. */
function proba_retele_plecate( string $retea = '', string $ce = '' ): array { global $wpdb; return array_values( array_filter( array_map( fn( $x ) => json_decode( $x, true ), $wpdb->get_col( "SELECT option_value FROM $wpdb->options WHERE option_name LIKE 'proba\\_retele\\_%' ORDER BY option_id" ) ), fn( $x ) => ( ! $retea || $retea === $x[0] ) && ( ! $ce || $ce === $x[1] ) ) ); }

function proba_meta_incarca(): void { require_once __DIR__ . '/_meta.php'; facebook_for_woocommerce(); }
/** Incarcatorul Meta, singurul lucru din fisierul lor principal. Pana la plugins_loaded 10 nu exista nimic altceva de la ei. PROBA_META_NOU: o versiune viitoare, cu alt nume aici. */
if ( ! defined( 'PROBA_META_NOU' ) ) { class WC_Facebook_Loader { public function __construct() { add_action( 'plugins_loaded', 'proba_meta_incarca' ); } } }

class Tt4b_Pixel_Class {
	private static array $events = array();
	private static function trimite( string $ce, int $id = 0 ): void { if ( ! did_action( 'woocommerce_loaded' ) || false === get_option( 'tt4b_access_token' ) || false === get_option( 'tt4b_pixel_code' ) || false === get_option( 'tt4b_advertiser_id' ) ) { return; } $cod = uniqid() . '_proba'; proba_retea( 'tiktok', $ce, $cod, $id ); self::$events[] = "<!--tiktok:$ce:$cod-->"; }
	public static function print_script() { if ( get_option( 'tt4b_pixel_code' ) ) { wp_register_script( 'tiktok-pixel-tracking-handle-header', '', array(), 'v1', false ); wp_enqueue_script( 'tiktok-pixel-tracking-handle-header' ); wp_add_inline_script( 'tiktok-pixel-tracking-handle-header', '/* https://analytics.tiktok.com/i18n/pixel/events.js */' ); self::trimite( 'Pageview' ); } }
	public static function flush_events() { if ( self::$events && get_option( 'tt4b_pixel_code' ) ) { echo implode( '', self::$events ); self::$events = array(); } } // phpcs:ignore
	public static function add_ajax_snippet() {}
	public static function set_ttclid() { if ( isset( $_GET['ttclid'] ) ) { setcookie( 'tiktok_ttclid', sanitize_text_field( wp_unslash( $_GET['ttclid'] ) ), time() + 30 * 86400, '/' ); } } // phpcs:ignore
	public static function inject_view_content_event() { self::trimite( 'ViewContent' ); }
	public static function inject_add_to_cart_event() { self::trimite( 'AddToCart' ); }
	public static function inject_initiate_checkout_event() { self::trimite( 'InitiateCheckout' ); }
	public static function inject_purchase_event( $order_id ) { if ( wc_get_order( $order_id ) ) { self::trimite( 'Purchase', (int) $order_id ); } }
}

if ( defined( 'WP_CLI' ) && WP_CLI ) { return; } // in procesul testelor sunt doar clasele; legaturile de mai jos sunt cele dintr-un magazin deschis in browser
defined( 'PROBA_META_NOU' ) ? add_action( 'plugins_loaded', 'proba_meta_incarca' ) : new WC_Facebook_Loader();
add_action( 'woocommerce_add_to_cart', array( 'Tt4b_Pixel_Class', 'inject_add_to_cart_event' ), 40, 4 );
add_action( 'woocommerce_before_single_product_summary', array( 'Tt4b_Pixel_Class', 'inject_view_content_event' ) );
add_action( 'woocommerce_payment_complete', array( 'Tt4b_Pixel_Class', 'inject_purchase_event' ) );
add_action( 'woocommerce_thankyou', array( 'Tt4b_Pixel_Class', 'inject_purchase_event' ) );
add_action( 'woocommerce_after_checkout_form', array( 'Tt4b_Pixel_Class', 'inject_initiate_checkout_event' ) );
add_action( 'woocommerce_blocks_checkout_enqueue_data', array( 'Tt4b_Pixel_Class', 'inject_initiate_checkout_event' ) );
add_action( 'wp_enqueue_scripts', array( 'Tt4b_Pixel_Class', 'print_script' ), 5 );
add_action( 'wp_footer', array( 'Tt4b_Pixel_Class', 'flush_events' ), 5 );
add_action( 'init', array( 'Tt4b_Pixel_Class', 'set_ttclid' ) );
add_action( 'wp_enqueue_scripts', array( 'Tt4b_Pixel_Class', 'add_ajax_snippet' ) );
