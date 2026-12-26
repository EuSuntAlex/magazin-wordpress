<?php
/** FAN Courier: livrare la adresa sau la FANbox, cu AWB, eticheta si stari, direct cu contul selfAWB al magazinului. Legatura e in fan.php, partea comuna a curierilor in nucleu/curier.php. */
defined( 'ABSPATH' ) || exit;
foreach ( array( 'fan', 'punct', 'caseta' ) as $f ) { require_once __DIR__ . "/$f.php"; }
return array(
	'titlu' => 'FAN Courier', 'grup' => 'comanda', 'implicit' => false,
	'descriere' => 'Livrare la adresă sau la un FANbox ales din listă, direct cu contul tău selfAWB, fără alt plugin. Aici pui prețurile finale; transportul gratuit și prețurile pe zone merg ca la Sameday. AWB-ul, eticheta și chemarea curierului se fac din comenzi, iar starea comenzii se schimbă singură după colet. Pe calculatorul tău nu face AWB-uri.',
	'setari' => mro_curier_setari( 'FAN Courier la adresă', 'FANbox', 'un FANbox', '43 x 42 x 38', 29, 'Sertarul mare are 45 × 44,3 × 40,4 cm; aici am lăsat loc de ambalaj.' ) + array(
		'client'     => array( 'eticheta' => 'ID-ul de client', 'tip' => 'text', 'implicit' => '', 'ajutor' => 'Numărul punctului de lucru din selfAWB, primit la contract.' ),
		'utilizator' => array( 'eticheta' => 'Utilizatorul selfAWB', 'tip' => 'text', 'implicit' => '' ),
		'parola'     => array( 'eticheta' => 'Parola selfAWB', 'tip' => 'parola', 'implicit' => '', 'tine_de' => 'utilizator', 'ajutor' => 'Se păstrează criptată și nu se mai afișează.' ),
		'cutie'      => array( 'eticheta' => 'Cutia obișnuită (cm)', 'tip' => 'text', 'implicit' => '30 x 20 x 15', 'ajutor' => 'Se scrie pe AWB când produsele încap în ea sau nu au dimensiuni. O poți schimba la fiecare comandă.' ),
		'deschidere' => array( 'eticheta' => 'Clientul poate deschide coletul înainte să plătească', 'tip' => 'da_nu', 'implicit' => 0, 'ajutor' => 'FAN o taxează separat. Se poate schimba la fiecare AWB.' ),
		'epod'       => array( 'eticheta' => 'Etichetă mică, A6 (ePOD)', 'tip' => 'da_nu', 'implicit' => 0, 'ajutor' => 'Doar dacă ai ePOD în contractul cu FAN.' ),
		'ridicare'   => array( 'eticheta' => 'Între ce ore poate veni curierul', 'tip' => 'text', 'implicit' => '14–18', 'ajutor' => 'Pentru „Cheamă curierul” din lista de comenzi. Un AWB singur nu aduce curierul. Dacă ai ridicare zilnică în contract, nu ai nevoie de asta.' ),
	),
	'porneste' => function () {
		$f = new MRO_Fan(); $f->porneste(); did_action( 'woocommerce_shipping_init' ) ? require_once __DIR__ . '/metode.php' : add_action( 'woocommerce_shipping_init', fn() => require_once __DIR__ . '/metode.php' ); add_filter( 'woocommerce_shipping_methods', fn( $l ) => $l + array( 'mro_fan' => 'MRO_Livrare_Fan', 'mro_fanbox' => 'MRO_Livrare_Fanbox' ) );
		mro_fanbox_porneste( $f ); if ( is_admin() ) { mro_fan_panou( $f ); }
		// Lista de FANbox-uri vine o data pe zi si imediat dupa ce scrii contul.
		mro_cron( 'mro_fan_zilnic', 'daily' ); add_action( 'mro_fan_zilnic', function () use ( $f ) { if ( $f->cont() ) { try { $f->adu_puncte(); } catch ( MRO_Curier_Eroare $e ) { return; } } } );
		add_action( 'update_option_mro_setari', function ( $v, $n ) use ( $f ) {
			$c = fn( $x ) => array_intersect_key( $x['fan'] ?? array(), array_flip( array( 'client', 'utilizator', 'parola' ) ) ); if ( $c( $v ) === $c( $n ) ) { return; } delete_transient( 'mro_fan_jeton' ); if ( ! $f->cont() || ! did_action( 'admin_post_mro_salveaza' ) ) { return; }
			try { $r = array( 1, $f->proba() . ' ' . mro_cate( $f->adu_puncte(), 'FANbox', 'FANbox-uri' ) . ' în listă.' ); WC_Cache_Helper::get_transient_version( 'shipping', true ); } catch ( MRO_Curier_Eroare $e ) { $r = array( 0, $e->getMessage() ); } set_transient( 'mro_fan_rezultat', $r, 5 * MINUTE_IN_SECONDS );
		}, 10, 2 );
		add_action( 'admin_notices', function () { $r = 'toplevel_page_magazin-ro' === ( get_current_screen()->id ?? '' ) ? get_transient( 'mro_fan_rezultat' ) : null; if ( $r ) { delete_transient( 'mro_fan_rezultat' ); echo '<div class="notice notice-' . ( $r[0] ? 'success' : 'error' ) . '"><p>' . esc_html( $r[1] ) . '</p></div>'; } } );
	},
);
