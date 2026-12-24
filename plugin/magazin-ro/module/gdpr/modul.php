<?php
/** Cererile GDPR din contul clientului, prin mecanismul nativ WordPress (Instrumente > Export / Stergere date). */
defined( 'ABSPATH' ) || exit;
return array(
	'titlu' => 'Cereri GDPR din cont', 'grup' => 'legal',
	'descriere' => 'Clientul cere din contul lui o copie a datelor sau ștergerea contului. Cererea apare în Instrumente, după ce o confirmă pe email.',
	'porneste' => function () {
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
