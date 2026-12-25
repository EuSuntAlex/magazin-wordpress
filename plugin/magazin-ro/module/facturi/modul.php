<?php
/**
 * Facturile, prin SmartBill sau Oblio. Pleaca singure la starea aleasa, iar rambursarile fac storno. Randurile facturii sunt in randuri.php, cand si cum
 * pleaca in lucru.php, legatura cu fiecare program in smartbill.php si oblio.php, ce se vede in afisare.php.
 */
defined( 'ABSPATH' ) || exit;
foreach ( array( 'randuri', 'lucru', 'smartbill', 'oblio', 'afisare' ) as $f ) { require_once __DIR__ . "/$f.php"; }
return array(
	'titlu' => 'Facturi prin SmartBill sau Oblio', 'grup' => 'comanda',
	'descriere' => 'Factura pleacă singură când comanda ajunge la starea aleasă, iar clientul o primește pe email și în cont. O rambursare sau o comandă anulată face singură stornoul. Dacă o factură nu poate pleca, apare în „De făcut azi”, cu motivul. Pe calculatorul tău nu trimite nimic.',
	'setari' => array(
		'serviciu'  => array( 'eticheta' => 'Programul de facturare', 'tip' => 'alege', 'implicit' => '', 'optiuni' => array( '' => 'Niciunul, fac facturile de mână', 'smartbill' => 'SmartBill', 'oblio' => 'Oblio' ), 'ajutor' => 'Oprește trimiterea facturilor din orice alt plugin, altfel ies dublate.' ),
		'email'     => array( 'eticheta' => 'Emailul contului', 'tip' => 'email', 'implicit' => '' ),
		'cheie'     => array( 'eticheta' => 'Cheia (tokenul) contului', 'tip' => 'parola', 'implicit' => '', 'tine_de' => 'serviciu', 'ajutor' => 'SmartBill: Contul meu > Integrări, la „API”. Oblio: Setări > Date cont, la „API secret”. Se păstrează criptată și nu se mai afișează.' ),
		'serie'     => array( 'eticheta' => 'Seria facturilor', 'tip' => 'text', 'implicit' => '', 'ajutor' => 'Exact ca în cont. Fă una separată pentru magazin, de exemplu WEB.' ),
		'stare'     => array( 'eticheta' => 'Factura pleacă atunci când comanda e', 'tip' => 'alege', 'implicit' => 'expediata', 'optiuni' => array( 'processing' => 'În procesare (la plasare sau după plată)', 'expediata' => 'Expediată', 'completed' => 'Finalizată (livrată)' ) ),
		'trimite'   => array( 'eticheta' => 'Trimite factura clientului pe email', 'tip' => 'da_nu', 'implicit' => 1, 'ajutor' => 'Oprește trimiterea din contul de facturare, altfel o primește de două ori.' ),
		'incasare'  => array( 'eticheta' => 'Trece factura ca încasată dacă banii au venit deja', 'tip' => 'da_nu', 'implicit' => 0, 'ajutor' => 'Pentru card și transfer. Întreabă contabilul: dacă încasările intră din extrasul de cont, ar apărea de două ori.' ),
		'tva_zero'  => array( 'eticheta' => 'Numele cotei de 0%', 'tip' => 'text', 'implicit' => '', 'ajutor' => 'Doar dacă vinzi și produse cu TVA 0%. Se scrie ca în contul de facturare, de exemplu SDD, și îl spune contabilul.' ),
		'spv'       => array( 'eticheta' => 'Oblio: trimite factura în e-Factura imediat', 'tip' => 'da_nu', 'implicit' => 0, 'ajutor' => 'Lasă-l oprit dacă ai pornit în Oblio trimiterea automată. La SmartBill, trimiterea automată se pornește doar în contul lor.' ),
	),
	'porneste' => function () {
		add_action( 'mro_factura', 'mro_factura_lucreaza' ); add_action( 'mro_factura_email', 'mro_factura_email', 10, 2 ); add_action( 'mro_facturi_reia', 'mro_facturi_reia' );
		mro_cron( 'mro_facturi_zilnic', 'daily' ); add_action( 'mro_facturi_zilnic', 'mro_facturi_reia' ); add_action( 'mro_facturi_zilnic', 'mro_efactura_verifica' );
		add_action( 'mro_factura_facuta', function ( $o, $d ) {
			if ( mro_set( 'facturi', 'trimite' ) ) { as_schedule_single_action( time() + 5, 'mro_factura_email', array( $o->get_id(), "{$d['serie']} {$d['numar']}" ), 'magazin-ro' ); }
			if ( mro_set( 'facturi', 'spv' ) && 'oblio' === $d['serviciu'] ) { MRO_Oblio::trimite_spv( $d ); } // daca nu reuseste, o spune verificarea zilnica
		}, 10, 2 );

		// Factura pleaca la intrarea in starea aleasa. O comanda trecuta de ea inainte sa pornesti facturile nu primeste alta; una ramasa pe drum e a ta de hotarat.
		add_action( 'woocommerce_order_status_changed', function ( $id, $din, $in, $o ) {
			if ( ! mro_facturi_merg() ) { return; } $s = mro_facturi_stari(); $noua = ! mro_factura_activa( $o ) && in_array( $in, $s, true ) && ! in_array( $din, $s, true ); $storno = mro_factura_activa( $o ) && ( 'cancelled' === $in || ( 'returnata' === $in && ! $o->get_date_paid() ) );
			if ( $noua && ! mro_factura_documente( $o ) && $o->get_date_created() && $o->get_date_created()->getTimestamp() < (int) get_option( 'mro_facturi_de_la' ) ) { mro_factura_problema( $o, 'Comanda e de dinainte să pornești facturile automate, deci poate are deja una. Dacă nu are, alege „Emite factura acum”. Dacă are, scrie-i numărul în caseta „Factura”.', true ); return; }
			if ( $noua || $storno || $o->get_meta( '_mro_factura_asteapta' ) ) { mro_factura_programeaza( $o ); }
		}, 30, 4 );
		add_action( 'woocommerce_order_refunded', function ( $id ) { $o = wc_get_order( $id ); if ( $o && mro_facturi_merg() && ( mro_factura_activa( $o ) || $o->get_meta( '_mro_factura_asteapta' ) ) ) { mro_factura_programeaza( $o ); } } );
		add_action( 'update_option_mro_setari', function ( $v, $n ) {
			$a = $v['facturi'] ?? array(); $b = $n['facturi'] ?? array(); if ( $a === $b && ( $v['date-firma']['cui'] ?? '' ) === ( $n['date-firma']['cui'] ?? '' ) ) { return; }
			if ( empty( $a['serviciu'] ) && ! empty( $b['serviciu'] ) ) { update_option( 'mro_facturi_de_la', time(), false ); } delete_transient( 'mro_oblio_jeton' ); if ( ! mro_facturi_merg() ) { return; }
			if ( ! is_int( as_next_scheduled_action( 'mro_facturi_reia', array(), 'magazin-ro' ) ) ) { as_schedule_single_action( time() + 10, 'mro_facturi_reia', array(), 'magazin-ro' ); }
			// Cine tocmai a scris cheia afla pe loc daca merge.
			if ( did_action( 'admin_post_mro_salveaza' ) ) { $r = mro_facturi_proba(); set_transient( 'mro_facturi_rezultat', is_wp_error( $r ) ? array( 0, 'Facturi: ' . $r->get_error_message() ) : array( 1, $r ), 5 * MINUTE_IN_SECONDS ); }
		}, 10, 2 );
		add_action( 'admin_notices', function () { $r = 'toplevel_page_magazin-ro' === ( get_current_screen()->id ?? '' ) ? get_transient( 'mro_facturi_rezultat' ) : null; if ( $r ) { delete_transient( 'mro_facturi_rezultat' ); echo '<div class="notice notice-' . ( $r[0] ? 'success' : 'error' ) . '"><p>' . esc_html( $r[1] ) . '</p></div>'; } } );

		// La comanda: in Bucuresti, e-Factura cere sectorul.
		add_action( 'woocommerce_after_checkout_validation', function ( $d, $e ) {
			if ( mro_facturi_serviciu() && 'RO' === ( $d['billing_country'] ?? 'RO' ) && 'B' === ( $d['billing_state'] ?? '' ) && trim( (string) ( $d['billing_city'] ?? '' ) ) && ! mro_factura_sector( (string) $d['billing_city'], (string) ( $d['billing_postcode'] ?? '' ), (string) ( $d['billing_address_1'] ?? '' ) ) ) { $e->add( 'billing_city', 'Pentru București scrie și sectorul, de exemplu „Sector 3”. Îl cere factura.', array( 'id' => 'billing_city' ) ); }
		}, 10, 2 );
		add_filter( 'mro_date_js', fn( $d ) => mro_facturi_serviciu() ? $d + array( 'sector' => 'Sector 1–6' ) : $d );

		// In comanda.
		add_action( 'add_meta_boxes', function ( $e, $x ) {
			$o = $x instanceof WC_Order ? $x : ( $x instanceof WP_Post && 'shop_order' === $x->post_type ? wc_get_order( $x->ID ) : null ); if ( ! $o || ( ! mro_facturi_serviciu() && ! mro_factura_documente( $o ) ) ) { return; }
			add_meta_box( 'mro-factura', 'Factura', fn() => mro_factura_caseta( $o ), $e, 'side', 'high' );
			// Chiar sub „Acțiuni comandă”, de unde se si emite. Cine o muta cu mouse-ul o gaseste unde a lasat-o.
			$l = $GLOBALS['wp_meta_boxes'][ $e ]['side']['high'] ?? array(); $p = array_search( 'woocommerce-order-actions', array_keys( $l ), true );
			if ( false !== $p ) { $c = array( 'mro-factura' => $l['mro-factura'] ); unset( $l['mro-factura'] ); $GLOBALS['wp_meta_boxes'][ $e ]['side']['high'] = array_slice( $l, 0, $p + 1, true ) + $c + $l; } // phpcs:ignore
		}, 40, 2 );
		add_action( 'woocommerce_process_shop_order_meta', function ( $id ) {
			$o = wc_get_order( $id ); $nr = mro_cere( 'mro_factura_leaga' ); if ( ! $o || ! mro_facturi_merg() ) { return; }
			if ( $nr ) { $r = mro_factura_leaga( $o, $nr ); if ( is_wp_error( $r ) ) { WC_Admin_Meta_Boxes::add_error( $r->get_error_message() ); } return; }
			// Poate tocmai ai scris ce lipsea: motivul vechi dispare pe loc, iar daca tot nu poate pleca, apare altul.
			if ( ! $o->get_meta( '_mro_factura_asteapta' ) || str_starts_with( mro_cere( 'wc_order_action' ), 'mro_factura' ) ) { return; }
			if ( ! $o->get_meta( '_mro_factura_de_vazut' ) ) { foreach ( array( '_mro_factura_problema', '_mro_factura_incercari' ) as $k ) { $o->delete_meta_data( $k ); } $o->save(); } mro_factura_programeaza( $o, 5 );
		}, 60 );
		add_filter( 'woocommerce_order_actions', function ( $a, $o = null ) {
			if ( ! $o instanceof WC_Order || ! mro_facturi_merg() ) { return $a; } $are = mro_factura_activa( $o );
			if ( mro_factura_se_poate( $o ) ) { $a['mro_factura'] = 'Emite factura acum'; } elseif ( $are && $o->get_meta( '_mro_factura_asteapta' ) ) { $a['mro_factura'] = 'Trimite stornoul acum'; }
			if ( $are ) { $a += array( 'mro_factura_email' => 'Trimite clientului factura pe email', 'mro_factura_refa' => 'Stornează factura și fă alta' ); }
			if ( $o->get_meta( '_mro_factura_problema' ) || $o->get_meta( '_mro_efactura_problema' ) ) { $a['mro_factura_ok'] = 'Ascunde avertizarea despre factură'; } return $a;
		}, 10, 2 );
		add_action( 'woocommerce_order_action_mro_factura', fn( $o ) => mro_factura_acum( $o, mro_factura_activa( $o ) ? array() : array( 'ceruta' ) ) ); add_action( 'woocommerce_order_action_mro_factura_refa', fn( $o ) => mro_factura_acum( $o, array( 'refa', 'ceruta' ) ) );
		add_action( 'woocommerce_order_action_mro_factura_email', function ( $o ) { $d = mro_factura_activa( $o ); if ( $d ) { mro_factura_email( $o->get_id(), "{$d['serie']} {$d['numar']}" ); } } ); add_action( 'woocommerce_order_action_mro_factura_ok', 'mro_factura_ascunde' );

		// In lista de comenzi: cautarea dupa numar si facturile pentru mai multe comenzi odata.
		foreach ( array( 'woocommerce_order_table_search_query_meta_keys', 'woocommerce_shop_order_search_fields' ) as $h ) { add_filter( $h, fn( $k ) => array_merge( (array) $k, array( '_mro_factura_nr' ) ) ); }
		foreach ( array( 'woocommerce_page_wc-orders', 'edit-shop_order' ) as $e ) {
			add_filter( "bulk_actions-$e", fn( $a ) => mro_facturi_merg() ? $a + array( 'mro_facturi' => 'Emite facturile' ) : $a );
			add_filter( "handle_bulk_actions-$e", function ( $u, $ce, $ids ) {
				if ( 'mro_facturi' !== $ce || ! mro_facturi_merg() ) { return $u; } $n = 0;
				foreach ( array_reverse( $ids ) as $id ) { $o = wc_get_order( $id ); if ( $o instanceof WC_Order && mro_factura_se_poate( $o ) ) { foreach ( array( 'problema', 'de_vazut', 'incercari' ) as $k ) { $o->delete_meta_data( "_mro_factura_$k" ); } $o->update_meta_data( '_mro_factura_ceruta', 1 ); mro_factura_programeaza( $o, 5 + 4 * $n++ ); } }
				return add_query_arg( 'mro_facturi', $n, $u );
			}, 10, 3 );
		}
		add_action( 'admin_notices', function () { if ( isset( $_GET['mro_facturi'] ) && current_user_can( 'edit_shop_orders' ) ) { $n = absint( $_GET['mro_facturi'] ); echo '<div class="notice notice-' . ( $n ? 'success' : 'warning' ) . ' is-dismissible"><p>' . esc_html( $n ? mro_cate( $n, 'factură pleacă', 'facturi pleacă' ) . ' în câteva minute. Cele care nu pot pleca apar în „De făcut azi”.' : 'Comenzile alese au deja factură sau nu au nevoie de una.' ) . '</p></div>'; } } ); // phpcs:ignore

		// „De făcut azi” si verificarea de lansare.
		add_filter( 'mro_liste_comenzi', fn( $l ) => $l + array( 'facturi' => array( 'cu o problemă la factură', '_mro_factura_problema' ), 'efactura' => array( 'cu factura neajunsă în e-Factura', '_mro_efactura_problema' ) ) );
		add_filter( 'mro_de_facut', function ( $l ) {
			if ( ! mro_facturi_serviciu() ) { return $l; } mro_facturi_intarziate();
			$l[] = array( mro_numara_comenzi( '_mro_factura_problema' ), 'factură care nu a plecat sau trebuie verificată', 'facturi care nu au plecat sau trebuie verificate', 'admin.php?page=wc-orders&mro_lista=facturi' );
			$l[] = array( mro_numara_comenzi( '_mro_efactura_problema' ), 'factură care nu a ajuns în e-Factura', 'facturi care nu au ajuns în e-Factura', 'admin.php?page=wc-orders&mro_lista=efactura' ); return $l;
		} );
		add_filter( 'mro_verificare', function ( $r ) {
			$s = mro_facturi_serviciu(); $e = $s ? array( mro_facturi_lipsa() ?: ( mro_facturi_amprenta() !== get_option( 'mro_facturi_proba' ) ? 'Legătura cu ' . $s::NUME . ' nu a fost probată. Apasă mai jos „Probează legătura”.' : '' ) ) : array();
			$spv = 'smartbill' === mro_set( 'facturi', 'serviciu' ) ? ' Pornește în SmartBill trimiterea automată în e-Factura: de aici nu se vede dacă au ajuns.' : ' Verifică zilnic dacă au ajuns în e-Factura.';
			$r[] = mro_rand( 'Facturi', $e, $s ? 'Pleacă singure prin ' . $s::NUME . ".$spv" : 'Nu e ales un program de facturare: le faci de mână sau din alt plugin.', 'lansare', 'admin.php?page=magazin-ro#modul-facturi' ); return $r;
		} );
		add_action( 'mro_verificare_jos', function () {
			$s = mro_facturi_serviciu(); if ( ! $s ) { return; }
			echo '<h2>Legătura cu ' . esc_html( $s::NUME ) . '</h2><p>Citește din cont seriile de facturi și cotele de TVA. Nu face nicio factură.</p><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="mro_facturi_proba">' . wp_nonce_field( 'mro_facturi_proba', '_wpnonce', true, false ) . '<button class="button button-primary">Probează legătura</button></form>'; // phpcs:ignore
		} );
		add_action( 'admin_post_mro_facturi_proba', function () {
			check_admin_referer( 'mro_facturi_proba' ); if ( ! current_user_can( 'manage_options' ) ) { wp_die( 'Nu ai acces.' ); }
			$r = mro_facturi_proba(); set_transient( 'mro_email_rezultat', is_wp_error( $r ) ? array( 0, $r->get_error_message() ) : array( 1, $r ), 5 * MINUTE_IN_SECONDS ); wp_safe_redirect( admin_url( 'admin.php?page=mro-verificare' ) ); exit;
		} );

		// In contul clientului. Pagina de multumire arata si ea detaliile comenzii, dar o poate deschide oricine are linkul, deci acolo factura nu apare.
		add_filter( 'woocommerce_my_account_my_orders_actions', function ( $a, $o ) {
			$d = is_wc_endpoint_url( 'view-order' ) ? null : mro_factura_activa( $o ); return $d && $d['link'] ? $a + array( 'mro_factura' => array( 'url' => $d['link'], 'name' => 'Factura', 'aria-label' => 'Vezi factura comenzii ' . $o->get_order_number() ) ) : $a;
		}, 20, 2 );
		add_action( 'woocommerce_order_details_after_order_table', function ( $o ) {
			$l = is_wc_endpoint_url( 'view-order' ) && get_current_user_id() && get_current_user_id() === $o->get_customer_id() ? mro_factura_documente( $o ) : array(); if ( ! $l ) { return; }
			echo '<section class="mro-facturi"><h2>Facturi</h2><ul>'; foreach ( $l as $d ) { echo '<li>' . mro_factura_link( $d, 'Factura ' ) . '<span>' . esc_html( mro_factura_data( $d['data'] ) . ', ' . mro_factura_lei( $d['total'] ) ) . '</span></li>'; } echo '</ul></section>'; // phpcs:ignore
		} );
		// La stergerea datelor, WooCommerce goleste comanda; copia clientului de pe factura pleaca si ea. Documentele raman, cat cere legea contabila.
		add_filter( 'woocommerce_privacy_remove_order_personal_data_meta', fn( $l ) => $l + array( '_mro_factura_client' => 'text', '_mro_factura_trimite' => 'text' ) );
		add_filter( 'woocommerce_privacy_remove_order_personal_data_meta_value', fn( $v, $k ) => in_array( $k, array( '_mro_factura_client', '_mro_factura_trimite' ), true ) ? '' : $v, 10, 2 );
	},
);
