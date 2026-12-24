<?php
/** Cererile GDPR din contul clientului, prin mecanismul nativ WordPress. In administrare au pagina lor, cu termenul de raspuns. */
defined( 'ABSPATH' ) || exit;
return array(
	'titlu' => 'Cereri GDPR din cont', 'grup' => 'legal',
	'descriere' => 'Clientul cere din contul lui o copie a datelor sau ștergerea contului și confirmă pe email. Cererile apar în Magazin > Cereri GDPR, cu termenul de o lună, și se rezolvă de acolo.',
	'porneste' => function () {
		require_once __DIR__ . '/date.php';
		add_filter( 'wp_privacy_personal_data_exporters', fn( $l ) => $l + array( 'magazin-ro' => array( 'exporter_friendly_name' => 'Magazin RO', 'callback' => 'mro_gdpr_exporta' ) ), 50 );
		add_filter( 'wp_privacy_personal_data_erasers', fn( $l ) => $l + array( 'magazin-ro' => array( 'eraser_friendly_name' => 'Magazin RO', 'callback' => 'mro_gdpr_sterge' ), 'magazin-ro-cont' => array( 'eraser_friendly_name' => 'Contul clientului', 'callback' => 'mro_gdpr_sterge_contul' ) ), PHP_INT_MAX );
		// WordPress lasa doar administratorul site-ului sa raspunda la cereri. Raspunsul e insa treaba magazinului.
		add_filter( 'map_meta_cap', fn( $c, $ce ) => in_array( $ce, array( 'export_others_personal_data', 'erase_others_personal_data' ), true ) ? array( 'manage_woocommerce' ) : $c, 10, 2 );
		// Pagina de stergere cere si dreptul de a sterge conturi. Il primeste doar cat raspunde la o cerere, nu si in Utilizatori.
		add_filter( 'user_has_cap', function ( $are ) {
			$aici = 'erase-personal-data.php' === ( $GLOBALS['pagenow'] ?? '' ) || ( wp_doing_ajax() && 'wp-privacy-erase-personal-data' === ( $_POST['action'] ?? '' ) ); // phpcs:ignore
			return $aici && ! empty( $are['manage_woocommerce'] ) ? array( 'delete_users' => true ) + $are : $are;
		} );
		// „Accesul expira” e gol la fisierele fara termen, iar arhiva WordPress nu primeste valori goale.
		add_filter( 'woocommerce_privacy_export_download_personal_data', fn( $l ) => array_filter( $l, fn( $x ) => null !== $x['value'] ) );
		add_action( 'admin_menu', fn() => add_submenu_page( 'magazin-ro', 'Cereri GDPR', 'Cereri GDPR', 'manage_woocommerce', 'mro-gdpr', 'mro_gdpr_pagina' ), 20 );
		$pag = fn() => in_array( $GLOBALS['pagenow'] ?? '', array( 'export-personal-data.php', 'erase-personal-data.php' ), true );
		add_filter( 'parent_file', fn( $f ) => $pag() ? 'magazin-ro' : $f ); add_filter( 'submenu_file', fn( $f ) => $pag() ? 'mro-gdpr' : $f );
		add_filter( 'mro_de_facut', function ( $l ) {
			$c = mro_gdpr_cereri(); if ( $c ) { $l[] = array( count( $c ), 'cerere GDPR de rezolvat', 'cereri GDPR de rezolvat', 'admin.php?page=mro-gdpr', 'până pe ' . wp_date( 'j F', min( array_column( $c, 'termen' ) ) ) ); }
			return $l;
		} );
		add_action( 'woocommerce_after_edit_account_form', function () {
			echo '<section class="mro-gdpr"><h3>Datele tale</h3><p>Îți trimitem un email de confirmare. Datele din facturi se păstrează cât cere legea.</p><div class="mro-rand">';
			foreach ( array( 'export_personal_data' => 'Vreau o copie a datelor', 'remove_personal_data' => 'Vreau ștergerea contului' ) as $k => $e ) {
				echo '<form data-mro-trimite="gdpr"><input type="hidden" name="ce" value="' . esc_attr( $k ) . '"><button type="submit" class="mro-buton mro-buton--contur">' . esc_html( $e ) . '</button><p class="mro-mesaj" role="status" hidden></p></form>';
			}
			echo '</div></section>';
		} );
		mro_ajax( 'gdpr', function () {
			$u = wp_get_current_user(); $ce = mro_cere( 'ce' );
			if ( ! $u->ID || ! in_array( $ce, array( 'export_personal_data', 'remove_personal_data' ), true ) ) {
				return new WP_Error( 'cont', 'Intră în cont ca să trimiți cererea.' );
			}
			$id = wp_create_user_request( $u->user_email, $ce );
			if ( is_wp_error( $id ) ) {
				return new WP_Error( 'dublura', 'Ai deja o cerere în lucru.' );
			}
			wp_send_user_request( $id );
			return array( 'mesaj' => 'Ți-am trimis un email. Confirmă cererea din el.' );
		} );
	},
);
