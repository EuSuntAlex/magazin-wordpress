<?php
defined( 'ABSPATH' ) || exit;
return array(
	'titlu' => 'Securitate', 'grup' => 'tehnic', 'descriere' => 'Limitează încercările de autentificare, închide XML-RPC, ascunde numele utilizatorilor, adaugă antete de securitate și capcană anti-bot la înregistrare și recenzii.',
	'setari' => array( 'incercari' => array( 'eticheta' => 'Încercări greșite permise', 'tip' => 'numar', 'implicit' => 6 ), 'minute' => array( 'eticheta' => 'Blocare (minute)', 'tip' => 'numar', 'implicit' => 20 ) ),
	'porneste' => function () {
		$k = fn() => 'mro_int_' . substr( wp_hash( $_SERVER['REMOTE_ADDR'] ?? '' ), 0, 24 );
		add_filter( 'authenticate', function ( $u, $n ) use ( $k ) { return $n && (int) get_transient( $k() ) >= (int) mro_set( 'securitate', 'incercari' ) ? new WP_Error( 'mro_blocat', 'Prea multe încercări greșite. Încearcă din nou peste ' . (int) mro_set( 'securitate', 'minute' ) . ' de minute.' ) : $u; }, 99, 2 );
		add_action( 'wp_login_failed', function ( $n, $e = null ) use ( $k ) { if ( ! $e || 'mro_blocat' !== $e->get_error_code() ) { set_transient( $k(), (int) get_transient( $k() ) + 1, (int) mro_set( 'securitate', 'minute' ) * MINUTE_IN_SECONDS ); } }, 10, 2 );
		add_action( 'wp_login', fn() => delete_transient( $k() ) );
		add_filter( 'login_errors', fn( $e ) => str_contains( $e, 'Prea multe' ) ? $e : 'Emailul sau parola nu sunt corecte.' );
		add_filter( 'xmlrpc_enabled', '__return_false' ); add_filter( 'xmlrpc_methods', '__return_empty_array' ); add_filter( 'wp_headers', function ( $h ) { unset( $h['X-Pingback'] ); return $h; } );
		add_filter( 'rest_endpoints', function ( $e ) { if ( ! current_user_can( 'list_users' ) ) { foreach ( array_keys( $e ) as $r ) { if ( str_starts_with( $r, '/wp/v2/users' ) && ! str_contains( $r, '/me' ) ) { unset( $e[ $r ] ); } } } return $e; } );
		add_action( 'template_redirect', function () { if ( ( is_author() || isset( $_GET['author'] ) ) && ! is_user_logged_in() ) { wp_safe_redirect( home_url( '/' ), 301 ); exit; } }, 1 ); // phpcs:ignore
		add_action( 'send_headers', function () { header( 'X-Content-Type-Options: nosniff' ); header( 'X-Frame-Options: SAMEORIGIN' ); header( 'Referrer-Policy: strict-origin-when-cross-origin' ); header( 'Permissions-Policy: camera=(), microphone=(), geolocation=(self)' ); if ( is_ssl() ) { header( 'Strict-Transport-Security: max-age=31536000' ); } } );
		if ( ! defined( 'DISALLOW_FILE_EDIT' ) ) { define( 'DISALLOW_FILE_EDIT', true ); }
		$cap = '<input class="mro-capcana" name="mro_site" tabindex="-1" autocomplete="off" aria-hidden="true">';
		add_action( 'woocommerce_register_form', fn() => print $cap ); add_filter( 'woocommerce_registration_errors', function ( $e ) { if ( mro_cere( 'mro_site' ) || ( isset( $_POST['register'] ) && mro_prea_des( 'inreg', 10, HOUR_IN_SECONDS ) ) ) { $e->add( 'mro', 'Nu am putut crea contul. Încearcă mai târziu.' ); } return $e; } ); // phpcs:ignore
		add_filter( 'comment_form_submit_field', fn( $h ) => $cap . $h ); add_filter( 'preprocess_comment', function ( $c ) { if ( mro_cere( 'mro_site' ) ) { wp_die( 'Comentariul nu a fost trimis.', '', array( 'response' => 403, 'back_link' => true ) ); } return $c; } );
	},
);
