<?php
/**
 * Campanii pe email si SMS: abonatii confirmati ajung singuri in Brevo sau MailPoet, iar dezabonarile merg in ambele sensuri. Campaniile se scriu acolo.
 * Cine e pe lista si ce pleaca: contacte.php. Serviciile: brevo.php si mailpoet.php. Acordul clientului: acord.php. Panoul: pagina.php.
 */
defined( 'ABSPATH' ) || exit;
foreach ( array( 'contacte', 'brevo', 'mailpoet', 'acord', 'pagina' ) as $f ) { require_once __DIR__ . "/$f.php"; }
// In afara lui „porneste”: ce a ajuns deja la serviciu trebuie sa se poata sterge si dupa ce functia e oprita, iar fisierul clientului cere pluginul inainte ca ea sa mearga.
if ( ! has_filter( 'mro_integrari', 'mro_camp_integrari' ) ) {
	add_filter( 'mro_integrari', 'mro_camp_integrari', 10, 2 );
	add_filter( 'mro_gdpr_locuri', fn( $l ) => $l + array( 'campanii' => array( 'Acordul pentru oferte pe SMS', 'email', array(), array( 'telefon' => 'Telefon', 'sms_cand' => 'Data acordului', 'sms_sursa' => 'De unde' ) ) ) );
	add_filter( 'wp_privacy_personal_data_erasers', fn( $l ) => $l + array( 'mro-campanii' => array( 'eraser_friendly_name' => 'Contactul din serviciul de campanii', 'callback' => 'mro_camp_gdpr_sterge' ) ) );
}
if ( ! function_exists( 'mro_camp_integrari' ) ) {
	/** MailPoet se instaleaza singur cand fisierul clientului il alege. */
	function mro_camp_integrari( array $l, array $j ): array { if ( ! empty( $j['module']['campanii'] ) && 'mailpoet' === ( $j['setari']['campanii']['serviciu'] ?? '' ) ) { $l[] = 'mailpoet'; } return $l; }
}
return array(
	'titlu' => 'Campanii pe email și SMS', 'grup' => 'marketing', 'implicit' => false,
	'descriere' => 'Abonații care au confirmat ajung singuri în Brevo sau MailPoet, de unde trimiți campaniile. Cine se dezabonează acolo iese și din magazin, și invers. Cu Brevo poți cere la comandă și acordul pentru oferte pe SMS. Starea lor o vezi în Magazin > Campanii.',
	'setari' => array(
		'serviciu'   => array( 'eticheta' => 'Prin ce trimiți campaniile', 'tip' => 'alege', 'implicit' => '', 'optiuni' => array( '' => 'Niciunul', 'brevo' => 'Brevo (email și SMS)', 'mailpoet' => 'MailPoet (doar email, din WordPress)' ), 'ajutor' => 'MailPoet e un plugin care trebuie instalat. Pentru Brevo ajunge cheia de mai jos, fără plugin.' ),
		'cheie'      => array( 'eticheta' => 'Cheia API din Brevo', 'tip' => 'parola', 'implicit' => '', 'tine_de' => 'serviciu', 'ajutor' => 'În contul Brevo: SMTP & API > API Keys > Generate a new API key. Se păstrează criptată și nu se mai afișează.' ),
		'lista'      => array( 'eticheta' => 'Lista în care intră abonații', 'tip' => 'text', 'implicit' => 'Abonați magazin', 'ajutor' => 'Se face singură dacă nu există.' ),
		'sms'        => array( 'eticheta' => 'Cere la comandă și acordul pentru oferte pe SMS', 'tip' => 'da_nu', 'implicit' => 0, 'ajutor' => 'Doar cu Brevo. SMS-urile se plătesc la ei. Bifa e separată de cea pentru email și nu e pusă dinainte, cum cere legea.' ),
		'confirmare' => array( 'eticheta' => 'Lasă MailPoet să mai ceară o confirmare', 'tip' => 'da_nu', 'implicit' => 0, 'ajutor' => 'Doar dacă trimiți prin serviciul MailPoet, unde confirmarea lor nu se poate opri. Clientul primește atunci două emailuri de confirmare: al magazinului și al lor.' ),
	),
	'activare' => function () {
		mro_tabel( 'campanii', "id bigint unsigned NOT NULL AUTO_INCREMENT,\nemail varchar(190) NOT NULL,\ntelefon varchar(20) NOT NULL DEFAULT '',\nsms tinyint NOT NULL DEFAULT 0,\nsms_cand datetime DEFAULT NULL,\nsms_sursa varchar(60) NOT NULL DEFAULT '',\nare_email tinyint NOT NULL DEFAULT 0,\nare_sms tinyint NOT NULL DEFAULT 0,\nde_trimis int unsigned NOT NULL DEFAULT 0,\nincercari tinyint unsigned NOT NULL DEFAULT 0,\neroare varchar(250) NOT NULL DEFAULT '',\nPRIMARY KEY  (id),\nUNIQUE KEY email (email),\nKEY de_trimis (de_trimis),\nKEY telefon (telefon)" );
		mro_pagina( 'stop', 'Nu mai vreau mesaje', '<!-- wp:shortcode -->[stop_mesaje]<!-- /wp:shortcode -->' );
	},
	'porneste' => function () {
		add_action( 'mro_campanii_trimite', 'mro_camp_trimite' ); add_action( 'mro_abonat', fn( $e ) => mro_camp_marcheaza( (string) $e ) ); add_filter( 'mro_abonat_inca', 'mro_camp_inca', 10, 2 );
		mro_cron( 'mro_campanii_ora', 'hourly' ); add_action( 'mro_campanii_ora', fn() => mro_camp_citeste() );
		mro_cron( 'mro_campanii_zi', 'daily' ); add_action( 'mro_campanii_zi', function () { mro_camp_citeste( true ); mro_camp_compara(); mro_camp_programeaza(); } );
		add_action( 'update_option_mro_setari', function ( $v, $n ) {
			if ( ( $v['campanii'] ?? array() ) === ( $n['campanii'] ?? array() ) ) { return; } delete_option( 'mro_campanii_stare' ); if ( ! mro_camp_merge() || mro_camp_lipsa() ) { return; }
			// Cine tocmai a scris cheia afla pe loc daca merge.
			if ( did_action( 'admin_post_mro_salveaza' ) ) { $c = mro_camp_cont( true ); if ( is_wp_error( $c ) ) { mro_camp_stare( $c->get_error_message() ); } set_transient( 'mro_campanii_rezultat', is_wp_error( $c ) ? array( 0, 'Campanii: ' . $c->get_error_message() ) : array( 1, 'Legătura cu ' . mro_camp_nume() . ' merge. Abonații pleacă în câteva minute în lista „' . $c['nume'] . '”.' ), 5 * MINUTE_IN_SECONDS ); }
			mro_camp_programeaza();
		}, 20, 2 );
		add_action( 'admin_notices', function () { $r = 'toplevel_page_magazin-ro' === ( get_current_screen()->id ?? '' ) ? get_transient( 'mro_campanii_rezultat' ) : null; if ( $r ) { delete_transient( 'mro_campanii_rezultat' ); echo '<div class="notice notice-' . ( $r[0] ? 'success' : 'error' ) . '"><p>' . esc_html( $r[1] ) . '</p></div>'; } } );

		// Clientul: bifa de la comanda, alegerile din cont, pagina „Nu mai vreau mesaje”.
		add_action( 'woocommerce_review_order_before_submit', 'mro_camp_bifa', 11 ); add_action( 'woocommerce_checkout_order_processed', 'mro_camp_din_comanda', 11, 3 ); add_action( 'woocommerce_edit_account_form', 'mro_camp_in_cont', 20 );
		$vechi = ''; add_action( 'woocommerce_save_account_details_errors', function () use ( &$vechi ) { $vechi = (string) wp_get_current_user()->user_email; } ); add_action( 'woocommerce_save_account_details', function ( $id ) use ( &$vechi ) { mro_camp_din_cont( (int) $id, $vechi ); } );
		add_shortcode( 'stop_mesaje', 'mro_camp_stop_html' ); mro_ajax( 'stop_mesaje', 'mro_camp_stop' );
		add_filter( 'wp_robots', function ( $r ) { $p = (int) ( get_option( 'mro_pagini', array() )['stop'] ?? 0 ); return $p && is_page( $p ) ? array( 'noindex' => true, 'follow' => true ) + $r : $r; } );
		add_shortcode( 'campanii', function () {
			$s = mro_set( 'campanii', 'serviciu' ); if ( ! $s ) { return ''; } $u = mro_pagina_url( 'stop' ); $sms = mro_camp_sms();
			return '<p>' . ( 'brevo' === $s ? ( mro_activ( 'limbi' ) ? 'Ofertele le trimitem prin Brevo (Sendinblue SAS, Franța), care primește emailul, prenumele și limba celor abonați.' : 'Ofertele le trimitem prin Brevo (Sendinblue SAS, Franța), care primește emailul și prenumele celor abonați.' ) . ( $sms ? ' Telefonul ajunge acolo doar dacă ai cerut oferte pe SMS.' : '' ) : 'Ofertele le trimitem cu MailPoet. Dacă folosim serviciul lui de trimitere, emailul și prenumele celor abonați ajung la firma care îl face, Automattic, pe servere din SUA.' ) . ' Vedem dacă un mesaj a fost deschis și pe ce s-a apăsat în el, ca să trimitem mai puține și mai bune.</p>' . ( $u ? '<p>Te poți răzgândi oricând: din linkul de la sfârșitul emailurilor, din contul tău sau din pagina <a href="' . esc_url( $u ) . '">Nu mai vreau mesaje</a>.</p>' : '' );
		} );

		// Panoul.
		if ( is_admin() ) { mro_camp_porneste_pagina(); }
		add_filter( 'mro_de_facut', function ( $l ) {
			if ( ! mro_camp_merge() ) { return $l; } $s = mro_camp_stare(); $n = mro_camp_nume(); $x = mro_camp_cifre(); $u = 'admin.php?page=mro-campanii';
			// O problema trecatoare nu e o alarma: abia dupa o zi.
			$l[] = array( $s['problema'] && $s['de_la'] < time() - DAY_IN_SECONDS && $x['asteapta'] ? $x['asteapta'] : 0, "abonat nu ajunge în $n de o zi", "abonați nu ajung în $n de o zi", $u ); return $l;
		} );
		add_filter( 'mro_verificare', function ( $l ) {
			$n = mro_camp_nume(); $s = mro_camp_stare(); $u = 'admin.php?page=mro-campanii'; $brevo = 'brevo' === mro_set( 'campanii', 'serviciu' ); $alt = $brevo ? array_filter( (array) get_option( 'active_plugins', array() ), fn( $p ) => preg_match( '~^(mailin|woocommerce-sendinblue-newsletter-subscription)/~', (string) $p ) ) : array();
			$l[] = mro_rand( 'Campanii pe email și SMS', array( mro_camp_lipsa(), mro_activ( 'newsletter' ) ? '' : 'Pornește și funcția „Newsletter cu cupon de bun venit”: de acolo vin abonații.', mro_camp_merge() ? $s['problema'] : '', $alt ? 'E pornit și pluginul oficial Brevo, care își trimite clienții după regulile lui. Oprește-i sincronizarea, altfel ajung în liste și clienți care nu au dat acordul.' : '', mro_set( 'campanii', 'sms' ) && ! $brevo ? 'Ofertele pe SMS merg doar prin Brevo.' : '' ), "Abonații ajung în $n.", 'lansare', $u );
			$p = $n ? get_post( (int) ( get_option( 'mro_pagini', array() )['confidentialitate'] ?? 0 ) ) : null; if ( $p ) { $l[] = mro_rand( 'Campanii, în politica de confidențialitate', array( ! preg_match( '/\[campanii\]|' . preg_quote( $n, '/' ) . '/iu', $p->post_content ) ? "Politica nu spune că abonații ajung în $n. Pune în ea [campanii]: textul se scrie singur, după setări." : '' ), 'Sunt pomenite.', 'lansare', get_edit_post_link( $p, 'raw' ) ?? '' ); }
			return $l;
		} );
	},
);
