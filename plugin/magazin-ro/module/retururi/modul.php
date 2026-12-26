<?php
/**
 * Returul, de la cerere la bani. Se aseaza peste retragerea nativa din WooCommerce (modulul „retragere”), pe care nu o schimba: oprit, ramane formularul ei.
 * Datele si socoteala sunt in date.php, pasii in pasi.php, cererea clientului in cerere.php, caseta din comanda in caseta.php.
 */
defined( 'ABSPATH' ) || exit;
foreach ( array( 'date', 'pasi', 'emailuri', 'cerere', 'caseta' ) as $f ) { require_once __DIR__ . "/$f.php"; }
return array(
	'titlu' => 'Retururi, de la cerere la bani', 'grup' => 'comanda',
	'descriere' => 'Clientul deschide cererea din comandă, cu produsele de bifat, și lasă IBAN-ul dacă a plătit la livrare. Cererea apare în „De făcut azi”, cu termenul de 14 zile. În comandă, caseta „Retur” te duce pas cu pas: accepți, primești produsele înapoi în stoc, dai banii. Clientul primește un email la fiecare pas, iar stornoul pleacă singur. Are nevoie de „Buton de retragere din contract”.',
	'setari' => array(
		'pregatire' => array( 'public' => 1, 'eticheta' => 'Ce îi scrii clientului despre colet', 'tip' => 'text', 'implicit' => 'Împachetează produsele ca să nu se strice pe drum.', 'ajutor' => 'Apare în emailul de acceptare, lângă adresa de retur. Adresa se scrie la „Datele firmei”.' ),
		'livrare'   => array( 'eticheta' => 'La un retur parțial, propune și banii de livrare', 'tip' => 'da_nu', 'implicit' => 0, 'ajutor' => 'La un retur întreg, livrarea se dă mereu înapoi. La unul parțial, întreabă-ți juristul; în comandă poți bifa oricum altfel.' ),
	),
	// Cererile venite cat timp functia era oprita: primesc termenul de la data notei scrise de WooCommerce.
	'activare' => function () {
		if ( ! mro_activ( 'retragere' ) ) { return; }
		// Cu meta_key, nu cu meta_query: la prima instalare comenzile sunt inca in tabelele vechi, unde al doilea nu merge.
		foreach ( wc_get_orders( array( 'type' => 'shop_order', 'limit' => -1, 'meta_key' => '_order_withdrawal_requested', 'meta_value' => 'yes' ) ) as $o ) { // phpcs:ignore
			if ( $o->get_meta( '_mro_retururi' ) ) { continue; } $q = mro_retur_ramase( $o ); if ( ! $q || ! mro_retur_se_poate( $o ) ) { continue; } $t = time(); foreach ( wc_get_order_notes( array( 'order_id' => $o->get_id() ) ) as $n ) { if ( str_contains( $n->content, 'etragere' ) || str_contains( $n->content, 'ithdrawal' ) ) { $t = $n->date_created->getTimestamp(); break; } }
			mro_retur_nou( $o, array( 'cerut' => $t, 'q' => $q, 'detalii' => 'Cerere mai veche. Verifică în emailul de atunci ce produse a trecut clientul.' ) );
		}
	},
	'porneste' => function () {
		if ( ! mro_activ( 'retragere' ) ) { return; }
		if ( function_exists( 'mro_schimb_urmeaza' ) ) { mro_schimb_urmeaza(); } if ( function_exists( 'mro_awb_retur_urmeaza' ) ) { mro_awb_retur_urmeaza(); } // schimburile si AWB-urile incepute se termina si daca functia lor e oprita
		// Cererea clientului.
		// La template_redirect, nu pe carligul paginii: pentru cine nu e intrat in cont, WooCommerce afiseaza formularul direct, fara el.
		add_action( 'template_redirect', function () {
			if ( ! is_wc_endpoint_url( 'order-withdrawal' ) ) { return; } nocache_headers(); if ( mro_cere( 'retur' ) ) { header( 'Referrer-Policy: same-origin' ); header( 'X-Robots-Tag: noindex' ); } mro_retur_iban_primit(); mro_retur_pregateste();
		} );
		add_filter( 'wc_get_template', fn( $f, $n ) => 'myaccount/form-order-withdrawal.php' === $n ? __DIR__ . '/pagina.php' : $f, 10, 2 );
		add_action( 'woocommerce_before_template_part', function ( $n, $c, $f, $a ) {
			if ( 'myaccount/form-order-withdrawal.php' !== $n || 'confirmation' !== ( $a['screen'] ?? '' ) ) { return; } $o = mro_retur_ceruta(); $o = $o ? wc_get_order( $o->get_id() ) : null;
			if ( $o && ! mro_retur_deschis( $o ) ) { $d = mro_retur_completat( $o ); mro_retur_nou( $o, array( 'q' => $d['n'], 'schimb' => $d['schimb'], 'iban' => mro_iban_valid( $d['iban'] ) ? $d['iban'] : '', 'titular' => $d['titular'], 'detalii' => $d['detalii'] ) ); }
		}, 10, 4 );
		// O cerere doar cu schimburi nu e o retragere din contract, deci nici pagina nu mai spune asta.
		add_filter( 'woocommerce_endpoint_order-withdrawal_title', function ( $t ) {
			$o = mro_retur_ceruta(); if ( ! $o ) { return $t; } $r = mro_retur_deschis( $o ) ?: ( ( $d = mro_retur_completat( $o ) ) && $d['n'] ? array( 'q' => $d['n'], 'acc' => array(), 'pri' => array(), 'schimb' => $d['schimb'] ) : array() ); return $r && mro_retur_doar_schimb( $r ) ? 'Schimb de produs' : $t;
		}, 20 );
		// Linkurile din cont, din emailuri si de pe pagina comenzii duc la comanda lor, nu la un formular gol.
		add_filter( 'mro_retragere_comanda', fn( $u, $o ) => mro_retur_url( $o ), 10, 2 );
		add_filter( 'woocommerce_my_account_my_orders_actions', function ( $a, $o ) {
			if ( $r = mro_retur_deschis( $o ) ) { $x = mro_retur_doar_schimb( $r ); $a['mro-retragere'] = array( 'url' => mro_retur_url( $o ), 'name' => $x ? 'Vezi schimbul' : 'Vezi returul', 'aria-label' => ( $x ? 'Vezi schimbul, comanda ' : 'Vezi returul, comanda ' ) . $o->get_order_number() ); } elseif ( ! mro_retur_ramase( $o ) ) { unset( $a['mro-retragere'] ); } return $a;
		}, 20, 2 );
		add_action( 'woocommerce_view_order', function ( $id ) { $o = wc_get_order( $id ); echo $o ? mro_retur_stare_html( $o ) : ''; }, 4 ); // phpcs:ignore
		add_filter( 'mro_urmarire_jos', fn( $h, $o ) => $h . mro_retur_stare_html( $o ), 10, 2 );
		// Banii dati inapoi: tot emailul WooCommerce pleaca, dar spune ce s-a returnat si unde sunt banii.
		add_filter( 'wc_get_template', fn( $f, $n ) => 'emails/customer-refunded-order.php' === $n && mro_retur_acum() ? __DIR__ . '/rambursat.php' : $f, 10, 2 );
		foreach ( array( 'subject' => fn( $o ) => "Ți-am dat banii înapoi, comanda {$o->get_order_number()}", 'heading' => fn() => 'Ți-am dat banii înapoi' ) as $k => $t ) { add_filter( "woocommerce_email_{$k}_customer_refunded_order", fn( $v, $o ) => $o instanceof WC_Order && mro_retur_acum() ? $t( $o ) : $v, 10, 2 ); }
		add_action( 'woocommerce_email_before_order_table', function ( $o, $admin, $text, $e = null ) {
			if ( $admin || ! str_contains( $e->id ?? '', 'refunded_order' ) ) { return; } if ( $text ) { echo esc_html( mro_retur_dat_text( $o, true ) ); }
			// „Plătești la livrare” nu are ce cauta intr-un email despre bani inapoi.
			$g = wc_get_payment_gateway_by_order( $o ); if ( $g && remove_action( 'woocommerce_email_before_order_table', array( $g, 'email_instructions' ), 10 ) ) { add_action( 'woocommerce_email_after_order_table', $f = function () use ( $g, &$f ) { remove_action( 'woocommerce_email_after_order_table', $f, 1 ); add_action( 'woocommerce_email_before_order_table', array( $g, 'email_instructions' ), 10, 3 ); }, 1 ); }
		}, 5, 4 );

		// In comanda.
		add_action( 'add_meta_boxes', function ( $e, $x ) {
			$o = $x instanceof WC_Order ? $x : ( $x instanceof WP_Post && 'shop_order' === $x->post_type ? wc_get_order( $x->ID ) : null ); if ( ! $o || ( ! mro_retururi( $o ) && ! mro_retur_se_poate( $o ) ) ) { return; }
			add_meta_box( 'mro-retur', 'Retur', fn() => mro_retur_caseta( $o ), $e, 'normal', mro_retur_deschis( $o ) ? 'high' : 'default' );
		}, 40, 2 );
		add_action( 'woocommerce_process_shop_order_meta', 'mro_retur_din_caseta', 70 );
		add_action( 'admin_notices', function () {
			$o = 'woocommerce_page_wc-orders' === ( get_current_screen()->id ?? '' ) && 'edit' === mro_cere( 'action' ) ? wc_get_order( absint( mro_cere( 'id' ) ) ) : null; $r = $o instanceof WC_Order ? mro_retur_deschis( $o ) : null; if ( ! $r ) { return; } $doar = mro_retur_doar_schimb( $r );
			echo '<div class="notice notice-warning"><p><strong>' . esc_html( array( 'cerut' => $doar ? 'Clientul vrea să schimbe un produs cu altul.' : 'Clientul vrea să returneze produse.', 'acceptat' => $doar ? 'Aștepți produsele vechi.' : 'Aștepți produsele returnate.', 'primit' => mro_retur_ai_voie() ? 'Ai de dat banii înapoi.' : 'Mai sunt de dat banii înapoi.' )[ $r['pas'] ] ) . '</strong> ' . ( $o->get_date_paid() && ! $doar ? 'Termenul e ' . esc_html( mro_retur_zi( mro_retur_pana( $r ) ) ) . '. ' : '' ) . '<a href="#mro-retur">' . ( $doar ? 'Vezi schimbul' : 'Vezi returul' ) . '</a></p></div>';
		} );
		add_action( 'woocommerce_order_refunded', 'mro_retur_dupa_rambursare', 20, 2 ); add_action( 'woocommerce_order_status_changed', 'mro_retur_dupa_stare', 40, 4 );

		// „De făcut azi” si lista de comenzi.
		add_filter( 'mro_liste_comenzi', fn( $l ) => $l + array( 'retururi' => array( 'cu un retur deschis', '_mro_retur' ), 'retur-cerut' => array( 'cu un retur de verificat', '_mro_retur', 'cerut' ), 'retur-acceptat' => array( 'cu un retur pe drum', '_mro_retur', 'acceptat' ), 'retur-primit' => array( 'cu un retur ajuns, de dat banii', '_mro_retur', 'primit' ) ) );
		add_filter( 'mro_de_facut', function ( $l ) {
			foreach ( array( 'cerut' => array( 'retur de verificat', 'retururi de verificat' ), 'primit' => mro_retur_ai_voie() ? array( 'retur ajuns, cu banii de dat înapoi', 'retururi ajunse, cu banii de dat înapoi' ) : null, 'acceptat' => array( 'retur pe drum spre tine', 'retururi pe drum spre tine' ) ) as $k => $t ) { if ( ! $t ) { continue; } $n = mro_numara_comenzi( '_mro_retur', $k ); $l[] = array( $n, $t[0], $t[1], "admin.php?page=wc-orders&mro_lista=retur-$k", $n ? mro_retur_termen( $k ) : '' ); }
			return $l;
		} );
		add_filter( 'views_woocommerce_page_wc-orders', function ( $v ) { $n = mro_numara_comenzi( '_mro_retur' ); return $n ? $v + array( 'mro_retururi' => '<a href="' . esc_url( admin_url( 'admin.php?page=wc-orders&mro_lista=retururi' ) ) . '"' . ( 'retururi' === mro_cere( 'mro_lista' ) ? ' class="current" aria-current="page"' : '' ) . '>Retururi <span class="count">(' . (int) $n . ')</span></a>' ) : $v; } );

		// Datele personale: IBAN-ul, titularul si ce a scris clientul pleaca odata cu ele.
		add_filter( 'woocommerce_privacy_export_order_personal_data', function ( $d, $o ) { foreach ( mro_retururi( $o ) as $r ) { $d[] = array( 'name' => 'Retur din ' . wp_date( 'd.m.Y', $r['cerut'] ), 'value' => implode( "\n", array_filter( array( implode( '; ', $r['lista'] ?? mro_retur_lista( $o, $r['q'], $r['schimb'] ?? array() ) ), $r['iban'] ? "IBAN: {$r['iban']}" : '', $r['titular'], $r['detalii'] ) ) ) ); } return $d; }, 10, 2 );
		add_filter( 'woocommerce_privacy_remove_order_personal_data_meta', fn( $l ) => $l + array( '_mro_retururi' => 'text' ) );
		add_filter( 'woocommerce_privacy_remove_order_personal_data_meta_value', fn( $v, $k, $vechi ) => '_mro_retururi' === $k ? ( is_array( $vechi ) ? array_map( fn( $r ) => array( 'iban' => '', 'titular' => '', 'detalii' => '' ) + $r, $vechi ) : '' ) : $v, 10, 3 );
	},
);
