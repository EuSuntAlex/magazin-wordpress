<?php
/**
 * Drumul comenzii dupa ce e platita: Expediata, apoi Finalizata (livrata), Refuzata sau Returnata. Cu contul curierului conectat, starea se schimba
 * singura dupa colet; la ceilalti curieri o schimbi tu, dintr-un clic. Starile in sine sunt in nucleu/stari.php, urmarirea coletului in colete.php.
 */
defined( 'ABSPATH' ) || exit;
foreach ( array( 'colete', 'sameday' ) as $f ) { require_once __DIR__ . "/$f.php"; }
return array(
	'titlu' => 'Starea comenzii după colet', 'grup' => 'comanda',
	'descriere' => 'Stări noi: Expediată, Refuzată, Returnată. Magazinul întreabă curierul la 15 minute ce s-a întâmplat cu coletele și schimbă singur starea: livrat înseamnă Finalizată, refuzat sau neridicat înseamnă Refuzată și nu se mai numără ca vânzare. Merge cu Sameday, Cargus, GLS, Packeta și FAN Courier, dacă au contul conectat, și la comenzile de pe eMAG. La alt curier, AWB-ul scris în comandă o trece în Expediată.',
	'setari' => array(
		'sameday'  => array( 'eticheta' => 'Schimbă starea după ce spune curierul', 'tip' => 'da_nu', 'implicit' => 1, 'ajutor' => 'Cere contul curierului conectat. Oprit, schimbi tu starea din lista de comenzi.' ),
		'stoc'     => array( 'eticheta' => 'La „Returnată”, produsele intră înapoi în stoc', 'tip' => 'da_nu', 'implicit' => 1, 'ajutor' => 'Oprește-l dacă verifici întâi produsele întoarse și corectezi stocul de mână.' ),
		'awb_auto' => array( 'eticheta' => 'AWB făcut singur, la câte minute după comandă (0 = oprit)', 'tip' => 'numar', 'implicit' => 0, 'pas' => '1', 'ajutor' => 'Minutele îți lasă timp să oprești o comandă greșită. Doar pentru livrările Sameday, cu un punct de ridicare implicit ales în setările lor, FAN Courier și comenzile de pe eMAG. Dacă nu reușește, apare în „De făcut azi”.' ),
	),
	'porneste' => function () {
		mro_cron( 'mro_colete', 'mro_15min' ); add_action( 'mro_colete', 'mro_colete_verifica' );
		// Pluginul Sameday citeste jetonul dintr-o optiune care nu exista pana la prima cerere si lasa o eroare in jurnal.
		foreach ( array( 'token', 'expires_at' ) as $k ) { add_filter( "default_option_woocommerce_samedaycourier_settings_$k", fn( $v ) => is_array( $v ) && isset( $v[ $k ] ) ? $v : array( $k => null ) ); }

		add_filter( 'woocommerce_email_actions', fn( $a ) => array_merge( $a, array( 'woocommerce_order_status_expediata' ) ) );
		add_filter( 'woocommerce_email_classes', function ( $e ) { require_once __DIR__ . '/email.php'; if ( class_exists( 'MRO_Email_Expediata' ) ) { $e['MRO_Email_Expediata'] = new MRO_Email_Expediata(); } return $e; } );

		// AWB scris de mana: comanda a plecat. Emailul starii are deja numarul, deci nota catre client nu se mai trimite.
		add_filter( 'mro_awb_scris', function ( $facut, $o ) { if ( $facut || ! $o->has_status( array( 'processing', 'on-hold' ) ) ) { return $facut; } $o->update_status( 'expediata', 'Ai scris AWB-ul.' ); return true; }, 10, 2 );

		// AWB facut singur, dupa minutele din setari. Se programeaza la fiecare intrare in „In procesare”; daca are deja unul, nu face nimic.
		add_action( 'woocommerce_order_status_processing', fn( $id, $o ) => mro_awb_programeaza( $o, (int) mro_set( 'stari-comanda', 'awb_auto' ) ), 20, 2 );
		add_action( 'mro_awb_singur', 'mro_awb_singur' );

		// Ce ramane de facut la o comanda. Semnele se sterg cand schimbi starea, adica dupa ce te-ai ocupat de ea.
		add_action( 'woocommerce_order_status_changed', function ( $id, $din, $in, $o ) {
			$semne = array_filter( array( '_mro_colet_problema', '_mro_de_rambursat' ), fn( $k ) => '' !== $o->get_meta( $k ) );
			$datorie = in_array( $in, array( 'returnata', 'cancelled' ), true ) && 'cod' !== $o->get_payment_method() && ! mro_e_emag( $o ) && $o->get_date_paid() && (float) $o->get_total() - (float) $o->get_total_refunded() > 0 && ! mro_schimb_neincheiat( $o );
			foreach ( $semne as $k ) { $o->delete_meta_data( $k ); } if ( $datorie ) { $o->update_meta_data( '_mro_de_rambursat', 1 ); } if ( $semne || $datorie ) { $o->save(); }
		}, 20, 4 );
		add_action( 'woocommerce_order_refunded', function ( $id ) { $o = wc_get_order( $id ); if ( $o && $o->get_meta( '_mro_de_rambursat' ) ) { $o->delete_meta_data( '_mro_de_rambursat' ); $o->save(); } } );
		add_filter( 'mro_liste_comenzi', fn( $l ) => $l + array( 'colete' => array( 'colete cu probleme', '_mro_colet_problema' ), 'de-rambursat' => array( 'anulate sau returnate, cu banii de dat înapoi', '_mro_de_rambursat' ) ) );
		add_filter( 'mro_de_facut', function ( $l ) {
			$r = array(); foreach ( mro_colete_curieri() as $k => $c ) { $e = get_option( mro_colete_optiune( $k ), array() ); $mult = $e && $e['de_la'] < time() - 6 * HOUR_IN_SECONDS; $r[] = array( $mult ? 1 : 0, "problemă cu legătura la {$c->nume}", '', $c->cont_url(), $mult ? $e['text'] . ' Până atunci, stările comenzilor nu se schimbă singure.' : '' ); }
			return array_merge( $l, array(
				array( mro_numara_comenzi( '_mro_colet_problema' ), 'colet cu probleme', 'colete cu probleme', 'admin.php?page=wc-orders&mro_lista=colete' ),
				array( mro_numara_comenzi( '_mro_de_rambursat' ), 'comandă plătită și apoi anulată sau returnată, cu banii de dat înapoi', 'comenzi plătite și apoi anulate sau returnate, cu banii de dat înapoi', 'admin.php?page=wc-orders&mro_lista=de-rambursat' ),
				array( wc_orders_count( 'refuzata' ), 'colet refuzat, pe drumul înapoi', 'colete refuzate, pe drumul înapoi', 'admin.php?page=wc-orders&status=wc-refuzata' ),
			), $r );
		} );

		// Butoane: in lista, in fereastra de previzualizare si in actiunile pentru mai multe comenzi odata.
		$pasi = function ( WC_Order $o ): array {
			$r = array(); $n = mro_stari() + array( 'completed' => 'Finalizată' ); if ( mro_e_ridicare( $o ) && $o->has_status( 'processing' ) ) { return $r; } // nu pleaca nicaieri: se finalizeaza cand o ia clientul
			foreach ( array( 'processing' => array( 'expediata' ), 'expediata' => array( 'completed', 'refuzata' ), 'refuzata' => array( 'returnata' ) )[ $o->get_status() ] ?? array() as $s ) {
				$r[ 'completed' === $s ? 'complete' : $s ] = array( 'url' => wp_nonce_url( admin_url( "admin-ajax.php?action=woocommerce_mark_order_status&status=$s&order_id=" . $o->get_id() ), 'woocommerce-mark-order-status' ), 'name' => $n[ $s ], 'title' => "Schimbă starea comenzii în „{$n[ $s ]}”", 'action' => 'completed' === $s ? 'complete' : $s );
			}
			return $r;
		};
		add_filter( 'woocommerce_admin_order_actions', fn( $a, $o ) => $pasi( $o ) + $a, 10, 2 );
		add_filter( 'woocommerce_admin_order_preview_actions', function ( $a, $o ) use ( $pasi ) {
			$p = $pasi( $o ); if ( $p ) { $a['status'] = array( 'group' => $a['status']['group'] ?? 'Schimbă starea: ', 'actions' => $p + ( $a['status']['actions'] ?? array() ) ); } return $a;
		}, 10, 2 );
		foreach ( array( 'woocommerce_page_wc-orders', 'edit-shop_order' ) as $e ) {
			add_filter( "bulk_actions-$e", function ( $a ) {
				$r = array(); foreach ( $a as $k => $v ) { $r[ $k ] = $v; if ( 'mark_on-hold' === $k ) { $r['mark_expediata'] = 'Schimbă starea în expediată'; } if ( 'mark_completed' === $k ) { $r += array( 'mark_refuzata' => 'Schimbă starea în refuzată', 'mark_returnata' => 'Schimbă starea în returnată' ); } }
				return $r;
			} );
		}
		add_action( 'admin_head', function () {
			if ( ! in_array( get_current_screen()->id ?? '', array( 'woocommerce_page_wc-orders', 'edit-shop_order' ), true ) ) { return; }
			echo '<style>.widefat .wc-action-button-expediata::after,.widefat .wc-action-button-refuzata::after,.widefat .wc-action-button-returnata::after{font-family:dashicons!important;font-weight:400;font-size:16px;content:"\f344"!important}.widefat .wc-action-button-refuzata::after{content:"\f171"!important}.widefat .wc-action-button-returnata::after{content:"\f340"!important}</style>';
		} );
		add_action( 'woocommerce_admin_order_data_after_shipping_address', function ( $o ) {
			$t = mro_colet_text( $o ); $p = (string) $o->get_meta( '_mro_colet_problema' );
			if ( $t ) { echo '<p class="form-field form-field-wide" style="clear:both"><strong>Ultima veste de la ' . esc_html( mro_colet( $o )['curier'] ?? 'Sameday' ) . '</strong><br>' . esc_html( $t ) . '</p>'; }
			if ( $p && ! str_contains( $t, rtrim( $p, '. ' ) ) ) { echo '<p class="form-field form-field-wide" style="clear:both;color:#b32d2e">' . esc_html( $p ) . '</p>'; }
		}, 20 );
	},
);
