<?php
/**
 * Cos abandonat: retine cosul dupa ce clientul scrie emailul la comanda si ii trimite cel mult doua mesaje.
 * Sub campul de email scrie ca se intampla asta; fiecare mesaj are link de dezabonare; datele se sterg dupa 60 de zile.
 */
defined( 'ABSPATH' ) || exit;
return array(
	'titlu' => 'Recuperare coș abandonat', 'grup' => 'vanzare',
	'descriere' => 'Două emailuri către cine a început comanda și nu a terminat-o, cu link care reface coșul. Opțional, reducere în al doilea.',
	'setari' => array(
		'ore1' => array( 'eticheta' => 'Primul email după (ore)', 'tip' => 'numar', 'implicit' => 2 ), 'ore2' => array( 'eticheta' => 'Al doilea după (ore, 0 = fără)', 'tip' => 'numar', 'implicit' => 24 ),
		'reducere' => array( 'eticheta' => 'Reducere în al doilea email (%)', 'tip' => 'numar', 'implicit' => 0 ),
		'nota' => array( 'public' => 1, 'eticheta' => 'Nota de sub câmpul de email', 'tip' => 'zona', 'implicit' => 'Dacă nu termini comanda, îți putem trimite un email cu linkul către coș.' ),
	),
	'lista' => array( 'titlu' => 'Coșuri abandonate', 'tabel' => 'cosuri', 'coloane' => array( 'email' => 'Email', 'total' => 'Total', 'trimise' => 'Emailuri', 'recuperat' => 'Comanda recuperată', 'actualizat' => 'Ultima activitate' ) ),
	'activare' => function () {
		mro_tabel( 'cosuri', "id bigint unsigned NOT NULL AUTO_INCREMENT,\ntoken char(32) NOT NULL,\nemail varchar(190) NOT NULL,\nnume varchar(190) NOT NULL DEFAULT '',\nlimba varchar(5) NOT NULL DEFAULT 'ro',\ncos longtext NOT NULL,\ntotal decimal(12,2) NOT NULL DEFAULT 0,\ntrimise tinyint NOT NULL DEFAULT 0,\nrecuperat bigint unsigned NOT NULL DEFAULT 0,\ncreat datetime NOT NULL,\nactualizat datetime NOT NULL,\nPRIMARY KEY  (id),\nUNIQUE KEY token (token),\nKEY email (email),\nKEY stare (trimise,actualizat)" );
	},
	'porneste' => function () {
		mro_cron( 'mro_cosuri', 'mro_15min' );
		add_filter( 'woocommerce_billing_fields', function ( $f ) {
			if ( is_checkout() && isset( $f['billing_email'] ) && ! is_wc_endpoint_url() ) { $f['billing_email']['description'] = esc_html( mro_set( 'cos-abandonat', 'nota' ) ); }
			return $f;
		}, 40 );
		$sters = fn( $e ) => in_array( wp_hash( strtolower( $e ) ), (array) get_option( 'mro_cosuri_stop', array() ), true );
		mro_ajax( 'cos_email', function () use ( $sters ) {
			global $wpdb;
			$e = sanitize_email( mro_cere( 'email' ) );
			if ( ! is_email( $e ) || WC()->cart->is_empty() || $sters( $e ) || mro_prea_des( 'cos', 30, HOUR_IN_SECONDS ) ) { return array(); }
			$c = array();
			foreach ( WC()->cart->get_cart() as $x ) { $c[] = array( 'p' => $x['product_id'], 'v' => $x['variation_id'], 'a' => $x['variation'], 'q' => $x['quantity'] ) + array_filter( array( 'd' => array_filter( $x, fn( $k ) => str_starts_with( (string) $k, 'mro_' ), ARRAY_FILTER_USE_KEY ) ) ); /* d: textul gravat, cui se trimite cardul cadou */ }
			$t = WC()->session->get( 'mro_cos_token' ); $acum = current_time( 'mysql', true );
			$d = array( 'email' => $e, 'nume' => mro_cere( 'nume' ), 'limba' => mro_limba(), 'cos' => wp_json_encode( $c ), 'total' => WC()->cart->get_displayed_subtotal(), 'actualizat' => $acum );
			if ( $t && $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}mro_cosuri WHERE token=%s AND recuperat=0", $t ) ) ) {
				$wpdb->update( $wpdb->prefix . 'mro_cosuri', $d, array( 'token' => $t ) );
			} else {
				$t = mro_nou_token();
				$wpdb->insert( $wpdb->prefix . 'mro_cosuri', $d + array( 'token' => $t, 'creat' => $acum ) );
				WC()->session->set( 'mro_cos_token', $t );
			}
			return array();
		} );
		// Cosul iese din lista cand comanda merge mai departe. Cat timp clientul e la banca nu s-a terminat nimic: daca pleaca de acolo, il mai ajuta linkul catre cos.
		add_action( 'woocommerce_order_status_changed', function ( $id, $din, $in, $o ) {
			$merge = in_array( $in, array( 'processing', 'on-hold', 'completed' ), true ); if ( mro_e_schimb( $o ) || '' === $o->get_billing_email() || ! in_array( $din, array( 'pending', 'failed', 'cancelled', 'checkout-draft' ), true ) || ! $merge && ( 'failed' !== $in || 'cancelled' === $din ) ) { return; }
			global $wpdb; $t = $wpdb->prefix . 'mro_cosuri'; $e = $o->get_billing_email();
			// Sterge cosurile fara email trimis; pe cele recuperate prin email le leaga de comanda. La o plata refuzata pleaca alt email, deci cel despre cos nu mai urmeaza.
			$wpdb->query( $wpdb->prepare( "DELETE FROM $t WHERE email=%s AND trimise=0", $e ) ); // phpcs:ignore
			$wpdb->query( $merge ? $wpdb->prepare( "UPDATE $t SET recuperat=%d WHERE email=%s AND recuperat=0", $id, $e ) : $wpdb->prepare( "UPDATE $t SET trimise=2 WHERE email=%s AND recuperat=0", $e ) ); // phpcs:ignore
			WC()->session && WC()->session->set( 'mro_cos_token', null );
		}, 10, 4 );
		add_action( 'mro_cosuri', function () use ( $sters ) {
			global $wpdb; $t = $wpdb->prefix . 'mro_cosuri';
			$wpdb->query( $wpdb->prepare( "DELETE FROM $t WHERE actualizat < %s", gmdate( 'Y-m-d H:i:s', time() - 60 * DAY_IN_SECONDS ) ) );
			if ( mro_comenzi_oprite() ) { return; } // nu chema pe nimeni intr-un magazin care nu primeste comenzi
			foreach ( array( 1 => (float) mro_set( 'cos-abandonat', 'ore1' ), 2 => (float) mro_set( 'cos-abandonat', 'ore2' ) ) as $pas => $ore ) {
				if ( $ore <= 0 ) { continue; }
				$l = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $t WHERE recuperat=0 AND trimise=%d AND actualizat < %s ORDER BY id LIMIT 30", $pas - 1, gmdate( 'Y-m-d H:i:s', time() - (int) ( $ore * HOUR_IN_SECONDS ) ) ) );
				foreach ( $l as $r ) {
					// Marcheaza intai: daca trimiterea se intrerupe, clientul nu primeste acelasi mesaj de doua ori.
					if ( ! $wpdb->update( $t, array( 'trimise' => $pas ), array( 'id' => $r->id, 'trimise' => $pas - 1 ) ) || $sters( $r->email ) ) { continue; }
					$cupon = ''; $proc = (float) mro_set( 'cos-abandonat', 'reducere' );
					if ( 2 === $pas && $proc > 0 ) {
						$cupon = 'REVINO-' . strtoupper( substr( mro_nou_token(), 0, 8 ) );
						$k = new WC_Coupon(); $k->set_code( $cupon ); $k->set_discount_type( 'percent' ); $k->set_amount( $proc ); $k->set_usage_limit( 1 ); $k->set_individual_use( true ); $k->set_email_restrictions( array( $r->email ) ); $k->set_date_expires( time() + 3 * DAY_IN_SECONDS ); $k->save();
					}
					mro_in_limba( $r->limba, function () use ( $r, $pas, $cupon, $proc ) {
						$url = add_query_arg( array_filter( array( 'mro_cos' => $r->token, 'mro_cupon' => $cupon ) ), wc_get_checkout_url() ); $h = '<p>Bună' . ( $r->nume ? ', ' . esc_html( $r->nume ) : '' ) . '!</p><p>Ți-am păstrat coșul. Linkul de mai jos îl reface exact cum l-ai lăsat.</p><ul>';
						foreach ( json_decode( $r->cos, true ) ?: array() as $x ) { $p = wc_get_product( $x['v'] ?: $x['p'] ); if ( $p ) { $h .= '<li>' . esc_html( $p->get_name() ) . ' × ' . (int) $x['q'] . '</li>'; } }
						$h .= '</ul>' . ( $cupon ? '<p>Codul <strong>' . esc_html( $cupon ) . '</strong> îți scade ' . esc_html( wc_format_localized_decimal( $proc ) ) . '% din comandă. E valabil 3 zile.</p>' : '' ) . mro_buton_email( $url, 'Termină comanda' );
						$h .= '<p style="font-size:12px"><a href="' . esc_url( add_query_arg( array( 'mro_cos_stop' => $r->token ), home_url( '/' ) ) ) . '">Nu mai vreau astfel de emailuri</a></p>';
						mro_email( $r->email, 1 === $pas ? 'Ți-am păstrat coșul' : 'Coșul tău te mai așteaptă', 'Coșul tău', $h );
					} );
				}
			}
		} );
		add_action( 'template_redirect', function () {
			global $wpdb;
			$tk = mro_cere( 'mro_cos' ) ?: mro_cere( 'mro_cos_stop' );
			if ( ! preg_match( '/^[a-f0-9]{32}$/', $tk ) ) { return; }
			$r = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}mro_cosuri WHERE token=%s", $tk ) );
			if ( ! $r ) { return; }
			if ( mro_cere( 'mro_cos_stop' ) ) {
				$s = (array) get_option( 'mro_cosuri_stop', array() ); $s[] = wp_hash( strtolower( $r->email ) );
				update_option( 'mro_cosuri_stop', array_values( array_unique( $s ) ), false );
				$wpdb->delete( $wpdb->prefix . 'mro_cosuri', array( 'email' => $r->email ) );
				wp_die( 'Gata. Nu îți mai trimitem emailuri despre coș.', 'Dezabonare', array( 'response' => 200, 'link_url' => home_url( '/' ), 'link_text' => 'Înapoi la magazin' ) );
			}
			WC()->cart->empty_cart();
			foreach ( json_decode( $r->cos, true ) ?: array() as $x ) { WC()->cart->add_to_cart( (int) $x['p'], (int) $x['q'], (int) $x['v'], (array) $x['a'], (array) ( $x['d'] ?? array() ) ); }
			WC()->session->set( 'mro_cos_token', $r->token );
			$cp = mro_cere( 'mro_cupon' );
			if ( $cp ) { WC()->cart->apply_coupon( wc_format_coupon_code( $cp ) ); }
			wp_safe_redirect( wc_get_checkout_url() ); exit;
		}, 5 );
	},
);
