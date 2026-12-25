<?php
defined( 'ABSPATH' ) || exit;
return array(
	'titlu' => 'Întrebări despre produs', 'grup' => 'produs', 'descriere' => 'Clienții întreabă pe pagina produsului. Răspunzi din administrare; clientul primește răspunsul pe email, iar întrebarea apare public.',
	'lista' => array( 'titlu' => 'Întrebări', 'tabel' => 'intrebari', 'coloane' => array( 'produs' => 'Produs', 'nume' => 'Nume', 'email' => 'Email', 'intrebare' => 'Întrebare', 'raspuns' => 'Răspuns', 'creat' => 'Data' ), 'editeaza' => 'raspuns', 'ordine' => "raspuns='' DESC, id DESC" ),
	'activare' => fn() => mro_tabel( 'intrebari', "id bigint unsigned NOT NULL AUTO_INCREMENT,\nprodus bigint unsigned NOT NULL,\nnume varchar(100) NOT NULL,\nemail varchar(190) NOT NULL,\nintrebare text NOT NULL,\nraspuns text NOT NULL,\nlimba varchar(5) NOT NULL DEFAULT 'ro',\ncreat datetime NOT NULL,\nPRIMARY KEY  (id),\nKEY produs (produs)" ),
	'porneste' => function () {
		add_action( 'mro_zona_produs-jos', function ( $p ) {
			global $wpdb; if ( ! $p ) { return; }
			$l = $wpdb->get_results( $wpdb->prepare( "SELECT nume,intrebare,raspuns FROM {$wpdb->prefix}mro_intrebari WHERE produs=%d AND raspuns<>'' ORDER BY id DESC LIMIT 20", $p->get_id() ) );
			echo mro_sablon( 'intrebari', 'lista', array( 'l' => $l, 'p' => $p ) ); // phpcs:ignore
		}, 30 );
		mro_ajax( 'intrebare', function () {
			global $wpdb;
			$p = wc_get_product( absint( mro_cere( 'produs' ) ) ); $e = sanitize_email( mro_cere( 'email' ) ); $t = sanitize_textarea_field( wp_unslash( $_POST['intrebare'] ?? '' ) ); // phpcs:ignore
			if ( mro_cere( 'site_web' ) ) { return array( 'mesaj' => 'Mulțumim!' ); }
			if ( ! $p || ! is_email( $e ) || mb_strlen( $t ) < 5 || ! mro_cere( 'nume' ) ) { return new WP_Error( 'camp', 'Completează numele, emailul și întrebarea.' ); }
			if ( mro_prea_des( 'intrebare', 5, HOUR_IN_SECONDS ) ) { return new WP_Error( 'des', 'Ai trimis deja mai multe întrebări. Încearcă peste o oră.' ); }
			$wpdb->insert( $wpdb->prefix . 'mro_intrebari', array( 'produs' => $p->get_id(), 'nume' => mb_substr( mro_cere( 'nume' ), 0, 100 ), 'email' => $e, 'intrebare' => mb_substr( $t, 0, 1000 ), 'raspuns' => '', 'limba' => mro_limba(), 'creat' => current_time( 'mysql', true ) ) );
			mro_email( get_option( 'admin_email' ), 'Întrebare despre ' . $p->get_name(), 'Întrebare nouă', '<p>' . esc_html( mro_cere( 'nume' ) ) . ' întreabă despre <a href="' . esc_url( $p->get_permalink() ) . '">' . esc_html( $p->get_name() ) . '</a>:</p><blockquote>' . nl2br( esc_html( $t ) ) . '</blockquote>' . mro_buton_email( admin_url( 'admin.php?page=mro-intrebari' ), 'Răspunde' ) );
			return array( 'mesaj' => 'Am primit întrebarea. Îți răspundem pe email.' );
		} );
		add_action( 'mro_lista_salvat_intrebari', function ( $r ) {
			$p = wc_get_product( $r->produs );
			if ( $p && $r->raspuns ) { mro_in_limba( $r->limba, fn() => mro_email( $r->email, 'Răspuns despre ' . $p->get_name(), 'Ți-am răspuns', '<p>Ai întrebat: ' . nl2br( esc_html( $r->intrebare ) ) . '</p><p>' . nl2br( esc_html( $r->raspuns ) ) . '</p>' . mro_buton_email( $p->get_permalink(), 'Vezi produsul' ) ) ); }
		} );
	},
);
