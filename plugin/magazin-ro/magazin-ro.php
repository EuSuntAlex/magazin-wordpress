<?php
/**
 * Plugin Name: Magazin RO
 * Description: Funcții pentru magazine online din România, care se pornesc și se opresc separat. Aspectul vine din temă.
 * Version: 1.19.1
 * Requires at least: 6.9
 * Requires PHP: 8.1
 * Requires Plugins: woocommerce
 * Author: Tender Digital
 * Text Domain: magazin-ro
 * Update URI: https://magazin-ro.invalid/magazin-ro
 */
defined( 'ABSPATH' ) || exit;

define( 'MRO_VERSIUNE', '1.19.1' );
define( 'MRO_DIR', plugin_dir_path( __FILE__ ) );
define( 'MRO_URL', plugin_dir_url( __FILE__ ) );
define( 'MRO_FISIER', __FILE__ );

require MRO_DIR . 'nucleu/limba.php';
require MRO_DIR . 'nucleu/ajutor.php';
require MRO_DIR . 'nucleu/module.php';
require MRO_DIR . 'nucleu/zone.php';
require MRO_DIR . 'nucleu/alege.php';
require MRO_DIR . 'nucleu/resurse.php';
require MRO_DIR . 'nucleu/preturi.php';
require MRO_DIR . 'nucleu/curs.php';
require MRO_DIR . 'nucleu/stari.php';
require MRO_DIR . 'nucleu/vanzari.php';
require MRO_DIR . 'nucleu/cont.php';
require MRO_DIR . 'nucleu/csv.php';
require MRO_DIR . 'nucleu/fise.php';
require MRO_DIR . 'nucleu/unitate.php';
require MRO_DIR . 'nucleu/foaie.php';
require MRO_DIR . 'nucleu/curier.php';
require MRO_DIR . 'nucleu/verificare.php';
if ( is_admin() ) {
	require MRO_DIR . 'nucleu/panou.php';
	require MRO_DIR . 'nucleu/admin.php';
}
if ( defined( 'WP_CLI' ) && WP_CLI ) {
	require MRO_DIR . 'nucleu/cli.php';
}

add_action( 'before_woocommerce_init', function () {
	if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', MRO_FISIER, true );
		// Campurile de firma, ramburs si easybox merg pe checkout-ul clasic (vezi README, "De ce checkout clasic").
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', MRO_FISIER, false );
	}
} );

add_action( 'plugins_loaded', function () {
	if ( class_exists( 'WooCommerce' ) ) {
		mro_porneste_modulele();
	}
}, 5 );

register_activation_hook( __FILE__, function () {
	set_transient( 'mro_reactiveaza', 1, HOUR_IN_SECONDS );
} );
register_deactivation_hook( __FILE__, function () {
	foreach ( array_keys( _get_cron_array() ?: array() ) as $t ) {
		foreach ( array_keys( _get_cron_array()[ $t ] ?? array() ) as $h ) {
			if ( str_starts_with( $h, 'mro_' ) ) {
				wp_clear_scheduled_hook( $h );
			}
		}
	}
	flush_rewrite_rules();
} );
