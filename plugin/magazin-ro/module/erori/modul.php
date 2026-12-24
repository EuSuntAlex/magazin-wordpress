<?php
defined( 'ABSPATH' ) || exit;
return array(
	'titlu' => 'Alertă la erori', 'grup' => 'tehnic', 'descriere' => 'Când o pagină se oprește cu eroare sau un email nu pleacă, apare în WooCommerce > Stare > Jurnale și primești un email, cel mult unul pe oră pentru aceeași eroare.',
	'setari' => array( 'email' => array( 'eticheta' => 'Emailul care primește alertele', 'tip' => 'email', 'implicit' => '', 'ajutor' => 'Gol = fără email, doar jurnal.' ) ),
	'porneste' => function () {
		$scrie = function ( string $t ) {
			if ( function_exists( 'wc_get_logger' ) ) { wc_get_logger()->error( $t, array( 'source' => 'magazin-ro' ) ); }
			$e = mro_set( 'erori', 'email' ); $k = 'mro_er_' . md5( $t );
			if ( is_email( $e ) && ! get_transient( $k ) ) { set_transient( $k, 1, HOUR_IN_SECONDS ); wp_mail( $e, '[' . get_bloginfo( 'name' ) . '] Eroare în magazin', $t . "\n\n" . home_url( add_query_arg( array() ) ) ); }
		};
		register_shutdown_function( function () use ( $scrie ) { $e = error_get_last(); if ( $e && in_array( $e['type'], array( E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR ), true ) && ! ( defined( 'WP_CLI' ) && WP_CLI ) ) { $scrie( strtok( $e['message'], "\n" ) . ' în ' . str_replace( ABSPATH, '', $e['file'] ) . ':' . $e['line'] ); } } );
		add_action( 'wp_mail_failed', function ( $e ) { static $o = false; if ( ! $o ) { $o = true; wc_get_logger()->error( 'Email netrimis: ' . $e->get_error_message(), array( 'source' => 'magazin-ro' ) ); $o = false; } } );
	},
);
