<?php
defined( 'ABSPATH' ) || exit;
return array(
	'titlu' => 'Alertă la erori', 'grup' => 'tehnic', 'descriere' => 'Când o pagină se oprește cu eroare, apare în WooCommerce > Stare > Jurnale și primești un email, cel mult unul pe oră pentru aceeași eroare. Când un email nu pleacă, vezi în administrare care și către cine; despre asta nu te poate anunța tot un email.',
	'setari' => array( 'email' => array( 'eticheta' => 'Emailul care primește alertele', 'tip' => 'email', 'implicit' => '', 'ajutor' => 'Gol = fără email, doar jurnal.' ) ),
	'porneste' => function () {
		$scrie = function ( string $t ) {
			if ( function_exists( 'wc_get_logger' ) ) { wc_get_logger()->error( $t, array( 'source' => 'magazin-ro' ) ); }
			$e = mro_set( 'erori', 'email' ); $k = 'mro_er_' . md5( $t );
			if ( is_email( $e ) && ! get_transient( $k ) ) { set_transient( $k, 1, HOUR_IN_SECONDS ); wp_mail( $e, '[' . get_bloginfo( 'name' ) . '] Eroare în magazin', $t . "\n\n" . home_url( add_query_arg( array() ) ) ); }
		};
		register_shutdown_function( function () use ( $scrie ) { $e = error_get_last(); if ( $e && in_array( $e['type'], array( E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR ), true ) && ! ( defined( 'WP_CLI' ) && WP_CLI ) ) { $scrie( strtok( $e['message'], "\n" ) . ' în ' . str_replace( ABSPATH, '', $e['file'] ) . ':' . $e['line'] ); } } );
		add_action( 'wp_mail_failed', function ( $e ) {
			$d = (array) $e->get_error_data(); wc_get_logger()->error( 'Email netrimis: ' . $e->get_error_message(), array( 'source' => 'magazin-ro' ) );
			$l = (array) get_option( 'mro_emailuri_picate', array() ); array_unshift( $l, array( 'cand' => time(), 'catre' => implode( ', ', (array) ( $d['to'] ?? array() ) ), 'subiect' => (string) ( $d['subject'] ?? '' ), 'de_ce' => $e->get_error_message() ) );
			update_option( 'mro_emailuri_picate', array_slice( array_filter( $l, fn( $x ) => $x['cand'] > time() - 14 * DAY_IN_SECONDS ), 0, 20 ), false );
		} );
		add_action( 'admin_post_mro_emailuri_vazut', function () { check_admin_referer( 'mro_emailuri' ); if ( current_user_can( 'manage_woocommerce' ) ) { delete_option( 'mro_emailuri_picate' ); } wp_safe_redirect( wp_get_referer() ?: admin_url() ); exit; } );
		add_action( 'admin_notices', function () {
			$l = array_filter( (array) get_option( 'mro_emailuri_picate', array() ), fn( $x ) => $x['cand'] > time() - 14 * DAY_IN_SECONDS ); if ( ! $l || ! current_user_can( 'manage_woocommerce' ) || ! in_array( get_current_screen()->id ?? '', array( 'dashboard', 'woocommerce_page_wc-orders', 'toplevel_page_magazin-ro' ), true ) ) { return; }
			echo '<div class="notice notice-error"><p><strong>' . esc_html( mro_cate( count( $l ), 'email nu a plecat', 'emailuri nu au plecat' ) ) . '.</strong> Clientul nu l-a primit: scrie-i sau sună-l, apoi verifică setările din Magazin &gt; Funcții &gt; Email prin SMTP.</p><ul style="list-style:disc;padding-left:1.6em">';
			foreach ( array_slice( $l, 0, 5 ) as $x ) { echo '<li>' . esc_html( wp_date( 'j M, H:i', $x['cand'] ) . ' · ' . $x['catre'] . ' · ' . $x['subiect'] ) . ' <span style="color:#646970">(' . esc_html( mb_substr( wp_strip_all_tags( $x['de_ce'] ), 0, 160 ) ) . ')</span></li>'; }
			echo '</ul><p><a class="button" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=mro_emailuri_vazut' ), 'mro_emailuri' ) ) . '">Am rezolvat, ascunde</a></p></div>';
		} );
	},
);
