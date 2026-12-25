<?php
/**
 * Retelele masurate prin pluginul lor oficial. Verificate pe codul lor: Meta for WooCommerce 3.7.10, TikTok 1.4.5.
 *
 * plugin   folderul lui; panou: pagina lui din administrare; clasa: cea care leaga si trimite evenimentele
 * pornit   pluginul e activ, dupa ce are in fisierul principal: la plugins_loaded 5, cand pornesc functiile magazinului, Meta inca nu a incarcat restul
 * legat    are si codul pixelului, deci masoara
 * opreste  nu masoara nimic la cererea asta; se cheama inainte sa apuce sa lucreze, si cand pluginul nu e recunoscut
 * vanzare  carligele de pe care trimite vanzarea inainte de pagina de multumire
 * semne    dupa ce se recunoaste pixelul, in Tag Manager si in pagini; pomenita: la fel, reteaua in pagina de cookies
 */
defined( 'ABSPATH' ) || exit;
if ( function_exists( 'mro_retele' ) ) { return; }

function mro_retele(): array {
	return (array) apply_filters( 'mro_retele', array(
		'meta'   => array( 'nume' => 'Meta', 'plugin' => 'facebook-for-woocommerce', 'panou' => 'admin.php?page=wc-facebook', 'clasa' => 'WC_Facebookcommerce_EventsTracker', 'semne' => '#connect\.facebook\.net|\bfbq\(#', 'pomenita' => '#_fbp|\bMeta\b|Facebook#i',
			'pornit' => fn() => class_exists( 'WC_Facebook_Loader', false ), 'legat' => fn() => (bool) get_option( 'wc_facebook_pixel_id' ),
			// Intreaba o data, cand se construieste, deci raspunsul trebuie sa fie gata dinainte.
			'opreste' => fn() => add_filter( 'facebook_for_woocommerce_integration_pixel_enabled', '__return_false', 99 ),
			'vanzare' => array( 'woocommerce_new_order', 'woocommerce_process_shop_order_meta', 'woocommerce_checkout_update_order_meta' ) ),
		'tiktok' => array( 'nume' => 'TikTok', 'plugin' => 'tiktok-for-business', 'panou' => 'admin.php?page=tiktok', 'clasa' => 'Tt4b_Pixel_Class', 'semne' => '#analytics\.tiktok\.com|\bttq\.#', 'pomenita' => '#_ttp|TikTok#i',
			'pornit' => fn() => class_exists( 'Tt4b_Pixel_Class', false ), 'legat' => fn() => (bool) get_option( 'tt4b_pixel_code' ),
			// Nu are nicio oprire a lui, deci i se scot functiile de pe toate carligele, si cele care pun cookie-uri.
			'opreste' => fn() => class_exists( 'Tt4b_Pixel_Class', false ) && array_map( fn( $h ) => mro_retea_scoate( $h, 'Tt4b_Pixel_Class' ), array_keys( $GLOBALS['wp_filter'] ) ),
			'vanzare' => array( 'woocommerce_payment_complete' ) ),
	) );
}
/** Scoate de pe un carlig functiile unei clase din alt plugin, cu orice prioritate ar fi legate. Clasele celorlalte pluginuri nu se incarca: unele nu pot fi inca citite. */
function mro_retea_scoate( string $carlig, string $clasa, string $metoda = '' ): void {
	foreach ( $GLOBALS['wp_filter'][ $carlig ]->callbacks ?? array() as $p => $l ) {
		foreach ( $l as $x ) { $f = $x['function']; $c = is_array( $f ) ? $f[0] ?? null : null; if ( ( $c instanceof $clasa || ( is_string( $c ) && 0 === strcasecmp( $c, $clasa ) ) ) && ( ! $metoda || $metoda === $f[1] ) ) { remove_action( $carlig, $f, $p ); } }
	}
}
/** Reteaua se masoara prin pluginul ei: e legat de cont, iar in setari nu ai ales Tag Manager. */
function mro_retea_prin_plugin( string $k ): bool { $x = mro_retele()[ $k ]; return $x['pornit']() && $x['legat']() && 'gtm' !== mro_set( 'meta-tiktok', $k ); }

/**
 * Ce e in containerul public din Tag Manager: [gasit: da, nu sau null cand Google n-a raspuns; retelele cu etichete acolo]. Se cauta doar in continutul
 * containerului, nu si in codul comun al Google. Se tine minte zece minute.
 */
function mro_gtm_container(): array {
	$id = mro_activ( 'cookies' ) ? (string) mro_set( 'cookies', 'gtm' ) : ''; if ( '' === $id ) { return array( null, array() ); } $r = get_transient( 'mro_gtm' ); if ( is_array( $r ) && $id === $r[0] ) { return $r[1]; }
	$h = wp_remote_get( 'https://www.googletagmanager.com/gtm.js?id=' . rawurlencode( $id ), array( 'timeout' => 6 ) ); $cod = (int) wp_remote_retrieve_response_code( $h ); if ( 200 !== $cod ) { return array( in_array( $cod, array( 400, 404 ), true ) ? false : null, array() ); }
	$t = str_replace( '\\', '', (string) wp_remote_retrieve_body( $h ) ); $a = strpos( $t, 'var data' ); $b = false === $a ? false : strpos( $t, "\n};", $a ); if ( false !== $b ) { $t = substr( $t, $a, $b - $a ); }
	$r = array( true, array_keys( array_filter( mro_retele(), fn( $x ) => preg_match( $x['semne'], $t ) ) ) ); set_transient( 'mro_gtm', array( $id, $r ), 10 * MINUTE_IN_SECONDS ); return $r;
}

/** Retelele al caror pixel e in prima pagina, deschisa ca un vizitator care nu si-a dat acordul. Cand pagina nu se poate deschide de aici, nu spune nimic. */
function mro_retele_fara_acord(): array {
	$t = (string) wp_remote_retrieve_body( wp_remote_get( home_url( '/' ), array( 'timeout' => 8, 'sslverify' => apply_filters( 'https_local_ssl_verify', false ) ) ) );
	return array_keys( array_filter( mro_retele(), fn( $x ) => preg_match( $x['semne'], $t ) ) );
}
