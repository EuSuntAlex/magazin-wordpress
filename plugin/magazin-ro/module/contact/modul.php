<?php
defined( 'ABSPATH' ) || exit;
return array(
	'titlu' => 'Formular de contact', 'grup' => 'tehnic', 'descriere' => 'Formular [contact], cu protecție anti-spam. Mesajele ajung pe email și rămân salvate în administrare.',
	'lista' => array( 'titlu' => 'Mesaje', 'tabel' => 'mesaje', 'coloane' => array( 'nume' => 'Nume', 'email' => 'Email', 'telefon' => 'Telefon', 'mesaj' => 'Mesaj', 'creat' => 'Data' ) ),
	'activare' => fn() => mro_tabel( 'mesaje', "id bigint unsigned NOT NULL AUTO_INCREMENT,\nnume varchar(100) NOT NULL,\nemail varchar(190) NOT NULL,\ntelefon varchar(40) NOT NULL DEFAULT '',\nmesaj text NOT NULL,\ncreat datetime NOT NULL,\nPRIMARY KEY  (id)" ),
	'porneste' => function () {
		add_shortcode( 'contact', fn() => mro_sablon( 'contact', 'formular' ) );
		mro_ajax( 'contact', function () {
			global $wpdb; $e = sanitize_email( mro_cere( 'email' ) ); $m = mb_substr( sanitize_textarea_field( wp_unslash( $_POST['mesaj'] ?? '' ) ), 0, 5000 ); // phpcs:ignore
			if ( mro_cere( 'site_web' ) || time() - (int) mro_cere( 'ora' ) < 2 ) { return array( 'mesaj' => 'Mulțumim!' ); }
			if ( ! mro_cere( 'nume' ) || ! is_email( $e ) || mb_strlen( $m ) < 5 ) { return new WP_Error( 'camp', 'Completează numele, emailul și mesajul.' ); }
			if ( mro_prea_des( 'contact', 6, HOUR_IN_SECONDS ) ) { return new WP_Error( 'des', 'Ai trimis mai multe mesaje. Încearcă peste o oră.' ); }
			$d = array( 'nume' => mb_substr( mro_cere( 'nume' ), 0, 100 ), 'email' => $e, 'telefon' => mb_substr( mro_cere( 'telefon' ), 0, 40 ), 'mesaj' => $m, 'creat' => current_time( 'mysql', true ) ); $wpdb->insert( $wpdb->prefix . 'mro_mesaje', $d );
			mro_email( mro_firma( 'email' ) ?: get_option( 'admin_email' ), 'Mesaj de la ' . $d['nume'], 'Mesaj din formularul de contact', '<p>' . esc_html( $d['nume'] ) . '<br>' . esc_html( $e ) . '<br>' . esc_html( $d['telefon'] ) . '</p><p>' . nl2br( esc_html( $m ) ) . '</p>', array( 'Reply-To: ' . $e ) );
			return array( 'mesaj' => 'Am primit mesajul. Îți răspundem cât putem de repede.' );
		} );
	},
);
