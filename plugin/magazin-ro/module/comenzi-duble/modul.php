<?php
/**
 * Doua comenzi ale aceluiasi client, la putin timp una de alta: doua colete, doua AWB-uri. Magazinul le gaseste (cauta.php) si, dintr-un buton din comanda,
 * le uneste intr-una singura (uneste.php) sau, cand una e deja platita, le pune in acelasi colet (colet.php).
 */
defined( 'ABSPATH' ) || exit;
foreach ( array( 'cauta', 'uneste', 'colet', 'caseta' ) as $f ) { require_once __DIR__ . "/$f.php"; }
return array(
	'titlu' => 'Comenzi duble, unite într-un colet', 'grup' => 'comanda',
	'descriere' => 'Când același client comandă de două ori într-o zi, te anunță în „De făcut azi” și în comandă. Dintr-un buton, a doua intră în prima: un singur colet, o singură livrare, stocul și totalul corecte. Dacă una e plătită deja, rămân două comenzi, dar pleacă împreună. Clientul primește email.',
	'setari' => array( 'ore' => array( 'eticheta' => 'La câte ore una de alta (0 = nu caută)', 'tip' => 'numar', 'implicit' => 24, 'pas' => 1, 'ajutor' => 'Caută după telefon și email. Din „Acțiuni comandă” poți căuta oricând, fără limita asta.' ) ),
	'porneste' => function () {
		mro_colet_porneste(); add_action( 'mro_dubla_cauta', fn( $id ) => mro_dubla_cauta( (int) $id ) );
		add_action( 'woocommerce_order_status_changed', function ( $id, $din, $in, $o ) {
			$lucru = array( 'processing', 'on-hold' ); if ( in_array( $in, $lucru, true ) && ! in_array( $din, $lucru, true ) && (float) mro_set( 'comenzi-duble', 'ore' ) > 0 && ! as_has_scheduled_action( 'mro_dubla_cauta', array( (int) $id ), 'magazin-ro' ) ) { as_enqueue_async_action( 'mro_dubla_cauta', array( (int) $id ), 'magazin-ro' ); }
			$s = (string) $o->get_meta( '_mro_dubla' ); if ( '' !== $s && ! in_array( $in, $lucru, true ) ) { mro_dubla_curata( $s ); }
		}, 50, 4 );
		foreach ( array( 'woocommerce_before_trash_order', 'woocommerce_before_delete_order' ) as $k ) { add_action( $k, function ( $id ) { $o = wc_get_order( $id ); $s = $o instanceof WC_Order ? (string) $o->get_meta( '_mro_dubla' ) : ''; if ( '' !== $s ) { $o->delete_meta_data( '_mro_dubla' ); $o->save(); mro_dubla_curata( $s ); } } ); }
		// AWB-ul automat asteapta raspunsul tau, iar comanda care pleaca in coletul alteia nu are nevoie de el.
		add_filter( 'mro_awb_asteapta', fn( $x, $o ) => $x || $o->get_meta( '_mro_colet_cu' ) || mro_dubla_ale( mro_dubla_acum( $o ) ), 10, 2 );

		add_filter( 'woocommerce_hidden_order_itemmeta', fn( $l ) => array_merge( $l, array( '_mro_din' ) ) );
		// Emailul nostru in locul celor de anulare.
		add_filter( 'woocommerce_email_classes', function ( $e ) { require_once __DIR__ . '/email.php'; if ( class_exists( 'MRO_Email_Unite' ) ) { $e['MRO_Email_Unite'] = new MRO_Email_Unite(); } return $e; } );
		foreach ( array( 'cancelled_order', 'customer_cancelled_order' ) as $k ) { add_filter( "woocommerce_email_enabled_$k", fn( $da, $o = null ) => $o instanceof WC_Order && $o->get_meta( '_mro_unita_in' ) ? false : $da, 10, 2 ); }

		// Ce vede clientul la comanda care s-a unit cu alta: unde sunt acum produsele ei.
		$in = function ( WC_Order $o ): ?WC_Order { $u = (int) $o->get_meta( '_mro_unita_in' ); $x = $u ? wc_get_order( $u ) : null; return $x instanceof WC_Order ? $x : null; };
		$text = fn( WC_Order $x ) => 'Comanda asta e unită cu ' . $x->get_order_number() . ': pleacă într-un singur colet.';
		add_filter( 'mro_urmarire_mesaj', fn( $t, $o ) => ( $x = $in( $o ) ) ? $text( $x ) : $t, 10, 2 );
		add_filter( 'mro_urmarire_jos', fn( $h, $o ) => ( $x = $in( $o ) ) && function_exists( 'mro_urmarire_url' ) ? $h . '<p><a class="mro-buton" href="' . esc_url( mro_urmarire_url( $x ) ) . '">Vezi comanda ' . esc_html( $x->get_order_number() ) . '</a></p>' : $h, 20, 2 );
		add_action( 'woocommerce_view_order', function ( $id ) use ( $in, $text ) { $o = wc_get_order( $id ); $x = $o ? $in( $o ) : null; if ( $x ) { echo '<p class="woocommerce-info">' . esc_html( $text( $x ) ) . ( $x->get_customer_id() === $o->get_customer_id() ? ' <a href="' . esc_url( $x->get_view_order_url() ) . '">Vezi comanda ' . esc_html( $x->get_order_number() ) . '</a>' : '' ) . '</p>'; } }, 2 );
		add_action( 'woocommerce_my_account_my_orders_column_order-status', function ( $o ) use ( $in ) { $x = $in( $o ); echo esc_html( $x ? 'Unită cu ' . $x->get_order_number() : wc_get_order_status_name( $o->get_status() ) ); } );

		// Panoul: caseta din comanda, lista, „De făcut azi”.
		add_action( 'add_meta_boxes', function ( $e, $x ) {
			$o = $x instanceof WC_Order ? $x : ( $x instanceof WP_Post && 'shop_order' === $x->post_type ? wc_get_order( $x->ID ) : null ); if ( ! $o ) { return; } $o = mro_dubla_acum( $o );
			if ( $o->get_meta( '_mro_unita_in' ) || mro_colet_frati( $o ) || mro_dubla_ale( $o ) ) { add_meta_box( 'mro-dubla', 'Altă comandă a clientului', fn() => mro_dubla_caseta( $o ), $e, 'normal', 'high' ); }
		}, 35, 2 );
		add_action( 'woocommerce_process_shop_order_meta', 'mro_dubla_din_caseta', 70 );
		add_filter( 'woocommerce_order_actions', fn( $a, $o = null ) => $o instanceof WC_Order && mro_dubla_libera( $o ) ? $a + array( 'mro_dubla_cauta' => 'Caută altă comandă a clientului, de pus în același colet' ) : $a, 10, 2 );
		add_action( 'woocommerce_order_action_mro_dubla_cauta', function ( $o ) { if ( ! mro_dubla_cauta( $o->get_id(), true ) ) { $o->add_order_note( 'Clientul nu are altă comandă neplecată.', 0, true ); } } );
		add_filter( 'mro_lista_sub_stare', function ( $t, $o ) use ( $in ) {
			if ( $t ) { return $t; } if ( $x = $in( $o ) ) { return 'Unită cu #' . $x->get_order_number(); } $f = $o->get_meta( '_mro_colet_cu' ) || $o->get_meta( '_mro_colet_are' ) ? mro_colet_frati( $o ) : array(); if ( $f ) { return 'Același colet cu #' . implode( ', #', array_map( fn( $x ) => $x->get_order_number(), $f ) ); }
			$l = $o->get_meta( '_mro_dubla' ) ? mro_dubla_ale( $o ) : array(); return $l ? 'Același client ca la #' . implode( ', #', array_map( fn( $x ) => $x->get_order_number(), $l ) ) : '';
		}, 10, 2 );
		add_filter( 'mro_liste_comenzi', fn( $l ) => $l + array( 'duble' => array( 'ale aceluiași client, de pus într-un colet', '_mro_dubla' ) ) );
		add_filter( 'mro_de_facut', function ( $l ) {
			$g = array(); foreach ( wc_get_orders( array( 'type' => 'shop_order', 'limit' => 200, 'meta_key' => '_mro_dubla', 'meta_compare' => 'EXISTS' ) ) as $x ) { if ( mro_dubla_libera( $x ) ) { $s = (string) $x->get_meta( '_mro_dubla' ); $g[ $s ] = ( $g[ $s ] ?? 0 ) + 1; } } // phpcs:ignore
			$l[] = array( count( array_filter( $g, fn( $n ) => $n > 1 ) ), 'client cu două comenzi neplecate, de pus într-un colet', 'clienți cu câte două comenzi neplecate, de pus într-un colet', 'admin.php?page=wc-orders&mro_lista=duble' ); return $l;
		} );
	},
);
