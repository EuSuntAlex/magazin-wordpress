<?php
/**
 * CSS si JS: din modulele active se face un singur fisier de fiecare tip, in uploads/magazin-ro.
 * Tema poate inlocui stilul unui modul cu fisierul magazin-ro/<modul>/stil.css.
 */
defined( 'ABSPATH' ) || exit;

function mro_pachet( string $tip ): string {
	$nume = 'css' === $tip ? 'stil.css' : 'script.js';
	$f    = array( MRO_DIR . "nucleu/$nume" );
	foreach ( array_keys( mro_module() ) as $slug ) {
		if ( ! mro_activ( $slug ) ) {
			continue;
		}
		$t = 'css' === $tip ? locate_template( "magazin-ro/$slug/$nume" ) : '';
		$x = $t ?: MRO_DIR . "module/$slug/$nume";
		if ( is_file( $x ) ) {
			$f[] = $x;
		}
	}
	$amprenta = substr( md5( MRO_VERSIUNE . implode( '|', array_map( fn( $x ) => $x . filemtime( $x ), $f ) ) ), 0, 12 );
	$u        = wp_upload_dir( null, false );
	$dir      = $u['basedir'] . '/magazin-ro';
	$cale     = "$dir/$amprenta.$tip";
	if ( ! is_file( $cale ) ) {
		wp_mkdir_p( $dir );
		foreach ( glob( "$dir/*.$tip" ) ?: array() as $vechi ) {
			if ( filemtime( $vechi ) < time() - WEEK_IN_SECONDS ) {
				wp_delete_file( $vechi );
			}
		}
		$c = '';
		foreach ( $f as $x ) {
			$t  = file_get_contents( $x ); // phpcs:ignore
			$c .= 'js' === $tip && $x !== $f[0] ? "(function(M){\n$t\n})(window.MRO);\n" : "$t\n";
		}
		file_put_contents( $cale, $c, LOCK_EX ); // phpcs:ignore
	}
	return set_url_scheme( $u['baseurl'] . "/magazin-ro/$amprenta.$tip" );
}

add_action( 'wp_enqueue_scripts', function () {
	if ( ! class_exists( 'WooCommerce' ) ) {
		return;
	}
	wp_enqueue_style( 'magazin-ro', mro_pachet( 'css' ), array(), null );
	wp_enqueue_script( 'magazin-ro', mro_pachet( 'js' ), array( 'jquery' ), null, array( 'strategy' => 'defer', 'in_footer' => true ) );
	wp_add_inline_script( 'magazin-ro', 'window.MRO=' . wp_json_encode( apply_filters( 'mro_date_js', array(
		'ajax'  => WC_AJAX::get_endpoint( 'mro_%%' ),
		'jeton' => wp_create_nonce( 'mro' ),
		'cos'   => wc_get_cart_url(),
	) ) ) . ';', 'before' );
} );
mro_ajax( 'jeton', fn() => wp_create_nonce( 'mro' ), false );

// In editor, blocurile arata ca in magazin.
add_action( 'enqueue_block_assets', fn() => is_admin() ? wp_enqueue_style( 'magazin-ro-editor', mro_pachet( 'css' ), array(), null ) : null ); // phpcs:ignore
