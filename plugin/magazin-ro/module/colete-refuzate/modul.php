<?php
/**
 * Rambursul oprit pentru cine lasa coletele la curier: transportul dus si intors il plateste magazinul. Istoricul e in date.php, ce vede clientul in
 * comanda.php, confirmarea comenzilor in confirmare.php, pagina din panou in pagina.php.
 */
defined( 'ABSPATH' ) || exit;
foreach ( array( 'date', 'comanda', 'confirmare', 'pagina' ) as $f ) { require_once __DIR__ . "/$f.php"; }
// In afara lui „porneste”: termenul de stergere promis clientului curge si cu functia oprita.
if ( ! has_action( 'mro_refuzuri_zilnic', 'mro_refuzuri_sterge_vechi' ) ) { add_action( 'mro_refuzuri_zilnic', 'mro_refuzuri_sterge_vechi' ); }
return array(
	'titlu' => 'Ramburs oprit după colete refuzate', 'grup' => 'comanda',
	'descriere' => 'După două colete refuzate, plata la livrare dispare pentru acel număr de telefon; clientul poate comanda cu altă plată. Istoricul e în Magazin > Colete refuzate, unde poți scoate un refuz, poți permite din nou rambursul sau poți opri tu un număr. Dacă vrei, clientul confirmă întâi comanda, dintr-un buton primit pe email.',
	'setari' => array(
		'cate'       => array( 'eticheta' => 'Câte colete refuzate opresc rambursul (0 = niciodată)', 'tip' => 'numar', 'implicit' => 2, 'pas' => 1, 'ajutor' => 'Se numără comenzile cu ramburs trecute în „Refuzată”. Dacă clientul s-a retras din comandă înainte să ajungă coletul, nu se pune.' ),
		'luni'       => array( 'eticheta' => 'Cât se țin minte (luni)', 'tip' => 'numar', 'implicit' => 12, 'pas' => 1, 'ajutor' => 'Apoi se șterg singure. Termenul apare și în politica de confidențialitate.' ),
		'confirmare' => array( 'eticheta' => 'Cere confirmarea comenzilor cu ramburs', 'tip' => 'alege', 'implicit' => 'nu', 'optiuni' => array( 'nu' => 'Nu', 'refuz' => 'Doar celor care au mai refuzat un colet', 'toate' => 'La toate' ), 'ajutor' => 'Clientul apasă un buton din emailul comenzii. Până atunci, comanda apare în „De făcut azi”, iar AWB-ul automat așteaptă. Din comandă îi poți scrie pe WhatsApp, cu mesajul gata scris.' ),
	),
	'activare' => fn() => mro_tabel( 'refuzuri', "id bigint unsigned NOT NULL AUTO_INCREMENT,\ntelefon char(9) NOT NULL,\nscris varchar(40) NOT NULL DEFAULT '',\nemail varchar(190) NOT NULL DEFAULT '',\ncomanda bigint unsigned NOT NULL DEFAULT 0,\nfel varchar(10) NOT NULL DEFAULT 'refuz',\nsocotit tinyint unsigned NOT NULL DEFAULT 1,\ncand datetime NOT NULL,\nPRIMARY KEY  (id),\nKEY telefon (telefon),\nKEY comanda (comanda),\nKEY cand (cand)" ),
	'porneste' => function () {
		mro_cron( 'mro_refuzuri_zilnic', 'daily' ); mro_refuz_porneste_comanda(); mro_confirma_porneste();
		// Inaintea retururilor, care la starea noua inchid cererea clientului.
		add_action( 'woocommerce_order_status_changed', 'mro_refuz_stare', 15, 4 ); add_action( 'woocommerce_before_delete_order', 'mro_refuz_sterge' );
		add_shortcode( 'colete_refuzate', function ( $a ) {
			$n = mro_refuz_prag(); $l = mro_refuz_luni(); $colete = 1 === $n ? 'un colet refuzat' : mro_cate( $n, '', 'colete refuzate' ); $luni = mro_cate( $l, 'lună', 'luni' );
			if ( 'livrare' === ( $a['unde'] ?? '' ) ) { return ! $n ? '' : '<p>' . esc_html( "Dacă nu ridici coletul, transportul dus și întors îl plătim noi. De aceea, după $colete în $luni, pentru acel număr de telefon nu mai e disponibilă plata la livrare. Celelalte feluri de plată rămân." ) . '</p>'; }
			return ! mro_refuz_tine() && ! mro_refuz_sunt() ? '' : '<p>' . esc_html( "Pentru colete refuzate: dacă alegi plata la livrare și nu ridici coletul, ținem minte telefonul, emailul, numărul comenzii și data, timp de $luni. " . ( $n ? "După $colete, plata la livrare nu mai e disponibilă pentru acel telefon." : 'La comanda următoare te putem ruga să o confirmi.' ) . ' Interesul nostru legitim este să nu plătim la nesfârșit transportul coletelor care se întorc. Dacă e o greșeală sau vrei să te opui, scrie-ne la ' . mro_firma( 'email' ) . ': verifică un om și corectăm.' ) . '</p>';
		} );
		add_filter( 'mro_verificare', function ( $l ) {
			// Politica scrisa de altcineva sau ramasa de la o versiune veche nu primeste singura textul.
			$id = (int) ( get_option( 'mro_pagini', array() )['confidentialitate'] ?? 0 ); $p = $id && mro_refuz_tine() ? get_post( $id ) : null;
			if ( $p ) { $l[] = mro_rand( 'Colete refuzate, în politica de confidențialitate', array( ! preg_match( '/\[colete_refuzate|colet\w*\s+refuzat/u', $p->post_content ) ? 'Politica nu spune că ții minte telefonul celor care refuză colete. Pune în ea [colete_refuzate]: textul se scrie singur, cu termenul din setări.' : '' ), 'Sunt pomenite.', 'lansare', get_edit_post_link( $p, 'raw' ) ?? '' ); }
			$g = array_keys( array_filter( WC()->payment_gateways()->payment_gateways(), fn( $x ) => 'yes' === $x->enabled ) ); if ( ! in_array( 'cod', $g, true ) ) { return $l; }
			$l[] = mro_rand( 'Ramburs oprit după colete refuzate', array( array( 'cod' ) === $g ? 'Rambursul e singura plată pornită. Un client căruia i se oprește nu mai poate comanda deloc: pornește și transferul bancar sau cardul.' : '' ), 'Cui i se oprește rambursul îi rămân celelalte plăți.', 'lansare', 'admin.php?page=wc-settings&tab=checkout' ); return $l;
		} );
		if ( is_admin() ) { mro_refuz_porneste_pagina(); add_action( 'woocommerce_admin_order_data_after_billing_address', 'mro_refuz_in_comanda' ); }
	},
);
