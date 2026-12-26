<?php
/**
 * Confirmarea comenzilor cu ramburs, din butonul primit pe email. Linkul doar deschide pagina: programele care verifica emailurile il deschid si ele, deci
 * confirma abia butonul de acolo. Cat timp comanda asteapta, poarta _mro_confirma.
 */
defined( 'ABSPATH' ) || exit;
if ( function_exists( 'mro_confirma_url' ) ) { return; }

function mro_confirma_url( WC_Order $o ): string { return add_query_arg( 'mro_confirma', $o->get_id() . '-' . mro_semneaza( 'confirma|' . $o->get_id() ), home_url( '/' ) ); }
/** Unde duce emailul: pagina cu starea comenzii, daca exista, unde clientul vede ce confirma. */
function mro_confirma_pagina( WC_Order $o ): string { return ( function_exists( 'mro_urmarire_url' ) && mro_activ( 'urmarire' ) ? mro_urmarire_url( $o ) : '' ) ?: mro_confirma_url( $o ); }

function mro_confirma_trebuie( WC_Order $o ): bool {
	$f = (string) mro_set( 'colete-refuzate', 'confirmare' ); return 'cod' === $o->get_payment_method() && ! mro_e_ridicare( $o ) && ( 'toate' === $f || ( 'refuz' === $f && mro_refuz_cate( mro_refuz_tel( $o->get_billing_phone() ) ) > 0 ) );
}
function mro_confirma_gata( WC_Order $o, string $nota, bool $om = false ): void {
	if ( ! $o->get_meta( '_mro_confirma' ) ) { return; } $o->delete_meta_data( '_mro_confirma' ); $o->update_meta_data( '_mro_confirmata', time() ); $o->save(); $o->add_order_note( $nota, 0, $om );
	if ( function_exists( 'mro_awb_programeaza' ) && mro_activ( 'stari-comanda' ) ) { mro_awb_programeaza( $o, 1 ); }
}

/** Formularul cu butonul sau, dupa ce a apasat, multumirea. */
function mro_confirma_html( WC_Order $o ): string {
	if ( $o->get_meta( '_mro_confirma' ) ) { return '<form class="mro-confirma" id="mro-confirma" method="post" action="' . esc_url( mro_confirma_url( $o ) ) . '"><p><strong>Mai e un pas.</strong> Confirmă comanda, ca să începem să o pregătim. O plătești la livrare: ' . esc_html( mro_lei( (float) $o->get_total(), $o->get_currency() ) ) . '.</p><p><button class="mro-buton" name="mro_da" value="1">Confirmă comanda</button></p></form>'; }
	return $o->get_meta( '_mro_confirmata' ) && $o->has_status( 'processing' ) ? '<p class="mro-confirma"><strong>Ai confirmat comanda.</strong> Mulțumim! O pregătim.</p>' : '';
}

/** Linkul de WhatsApp catre client, cu mesajul scris deja. */
function mro_confirma_whatsapp( WC_Order $o ): string {
	$n = (string) preg_replace( array( '/\D/', '/^00/', '/^0(?=[237]\d{8}$)/' ), array( '', '', '40' ), $o->get_billing_phone() ); if ( strlen( $n ) < 10 ) { return ''; }
	$t = mro_in_limba( mro_limba_comenzii( $o ), fn() => mro_tradu( 'Bună! Sunt de la ' . html_entity_decode( get_bloginfo( 'name' ), ENT_QUOTES, 'UTF-8' ) . '. Confirmi comanda ' . $o->get_order_number() . ', de ' . mro_lei( (float) $o->get_total(), $o->get_currency() ) . ', cu plata la livrare?' ) ); return "https://wa.me/$n?text=" . rawurlencode( $t );
}

function mro_confirma_porneste(): void {
	// Inainte de plata si de emailuri. O comanda scrisa de tine din panou nu trece pe aici: ai vorbit deja cu clientul.
	add_action( 'woocommerce_checkout_order_processed', function ( $id, $d, $o ) { if ( $o instanceof WC_Order && mro_confirma_trebuie( $o ) ) { $o->update_meta_data( '_mro_confirma', time() ); $o->save(); } }, 5, 3 );
	add_action( 'template_redirect', function () {
		if ( ! isset( $_GET['mro_confirma'] ) ) { return; } nocache_headers(); header( 'Referrer-Policy: same-origin' ); $o = null; // phpcs:ignore
		if ( preg_match( '/^(\d+)-([a-f0-9]{24})$/', mro_cere( 'mro_confirma' ), $m ) && hash_equals( mro_semneaza( "confirma|$m[1]" ), $m[2] ) ) { $o = wc_get_order( (int) $m[1] ); } $p = array( 'link_url' => home_url( '/' ), 'link_text' => 'Înapoi la magazin' );
		if ( ! $o instanceof WC_Order ) { wp_die( 'Linkul nu mai e bun. Sună-ne și confirmăm comanda la telefon.', 'Confirmă comanda', array( 'response' => 404 ) + $p ); }
		if ( 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) { mro_confirma_gata( $o, 'Clientul a confirmat comanda din email.' ); wp_safe_redirect( mro_confirma_pagina( $o ) ); exit; }
		wp_die( str_replace( 'class="mro-buton"', 'class="button button-large" style="min-height:44px;padding:0 20px"', mro_confirma_html( $o ) ) ?: 'Comanda nu mai are nevoie de confirmare.', 'Confirmă comanda', array( 'response' => 200 ) + $p ); // phpcs:ignore
	}, 5 );
	add_filter( 'mro_urmarire_jos', fn( $h, $o ) => mro_confirma_html( $o ) . $h, 5, 2 ); add_action( 'woocommerce_view_order', function ( $id ) { $o = wc_get_order( $id ); echo $o ? mro_confirma_html( $o ) : ''; }, 2 ); // phpcs:ignore
	add_action( 'woocommerce_email_before_order_table', function ( $o, $admin, $text ) {
		if ( $admin || ! $o->get_meta( '_mro_confirma' ) || ! $o->has_status( 'processing' ) ) { return; } $u = mro_confirma_pagina( $o ); $t = 'Mai e un pas: confirmă comanda, ca să începem să o pregătim. Dacă nu ai comandat tu, nu apăsa nimic.';
		echo $text ? "$t\n" . esc_url( $u ) . "\n\n" : '<p><strong>' . esc_html( $t ) . '</strong></p>' . mro_buton_email( $u, 'Confirmă comanda' ); // phpcs:ignore
	}, 3, 3 );
	add_action( 'woocommerce_thankyou', function ( $id ) { $o = wc_get_order( $id ); if ( $o && $o->get_meta( '_mro_confirma' ) ) { echo '<p class="mro-confirma"><strong>Mai e un pas.</strong> Ți-am scris pe ' . esc_html( $o->get_billing_email() ) . ': apasă butonul din email, ca să începem să pregătim comanda.</p>'; } }, 3 );

	add_filter( 'mro_awb_asteapta', fn( $x, $o ) => $x || (bool) $o->get_meta( '_mro_confirma' ), 10, 2 );
	add_filter( 'mro_pregatire_note', fn( $l, $o ) => $o->get_meta( '_mro_confirma' ) ? array_merge( $l, array( 'Clientul nu a confirmat încă această comandă.' ) ) : $l, 10, 2 );
	add_action( 'woocommerce_order_status_changed', function ( $id, $din, $in, $o ) { if ( 'processing' !== $in && $o->get_meta( '_mro_confirma' ) ) { $o->delete_meta_data( '_mro_confirma' ); $o->save(); } }, 16, 4 );
	add_filter( 'mro_liste_comenzi', fn( $l ) => $l + array( 'neconfirmate' => array( 'cu ramburs, neconfirmate de client', '_mro_confirma' ) ) );
	add_filter( 'mro_de_facut', function ( $l ) { $l[] = array( mro_numara_comenzi( '_mro_confirma' ), 'comandă cu ramburs neconfirmată de client', 'comenzi cu ramburs neconfirmate de client', 'admin.php?page=wc-orders&mro_lista=neconfirmate' ); return $l; } );
	add_filter( 'woocommerce_order_actions', fn( $a, $o = null ) => $o instanceof WC_Order && $o->get_meta( '_mro_confirma' ) ? $a + array( 'mro_confirmata' => 'Am vorbit cu clientul, comanda e confirmată' ) : $a, 10, 2 ); add_action( 'woocommerce_order_action_mro_confirmata', fn( $o ) => mro_confirma_gata( $o, 'Comanda e confirmată la telefon.', true ) );
}
