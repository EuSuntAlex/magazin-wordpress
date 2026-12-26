<?php
/**
 * Alegerea FANbox-ului la comanda. Lista e a magazinului: vine o data pe zi de la FAN si se cauta in ea dupa localitate, strada sau nume, fara harta si fara niciun script
 * din afara. Ce alege clientul sta in sesiunea lui, deci ramane si cand schimba plata sau reincarca pagina.
 */
defined( 'ABSPATH' ) || exit;
if ( function_exists( 'mro_fanbox_ales' ) ) { return; }

/** FANbox-ul ales, daca mai e in lista. */
function mro_fanbox_ales( MRO_Fan $f ): array { $id = WC()->session ? (string) WC()->session->get( 'mro_fanbox', '' ) : ''; return '' === $id ? array() : $f->punct_dupa_id( $id ); }

/** Sub livrare, cat timp e aleasa: FANbox-ul ales si butonul care deschide lista. */
function mro_fanbox_rand( MRO_Fan $f ): void {
	if ( 'punct' !== $f->fel( mro_livrare_aleasa() ) ) { return; } $p = mro_fanbox_ales( $f );
	echo '<tr class="mro-fanbox"><th>' . ( $p ? 'Ridici coletul de la' : 'Alege FANbox-ul' ) . '</th><td>' . ( $p ? '<span class="notranslate"><strong>' . esc_html( $p['nume'] ) . '</strong><br>' . esc_html( implode( ', ', array_filter( array( $p['adresa'], $p['localitate'] ) ) ) ) . '</span><br>' : '' ) // phpcs:ignore
		. '<button type="button" class="' . ( $p ? 'mro-link' : 'mro-buton mro-buton--contur' ) . '" data-mro-fanbox>' . ( $p ? 'Alege altul' : 'Vezi lista' ) . '</button></td></tr>';
}

function mro_fanbox_porneste( MRO_Fan $f ): void {
	add_action( 'woocommerce_review_order_after_shipping', fn() => mro_fanbox_rand( $f ), 4 );
	/** Lista unui judet, cu cele din localitatea clientului la inceput. */
	mro_ajax( 'fanbox_lista', function () use ( $f ) {
		$j = mro_cere( 'judet' ); if ( ! isset( WC()->countries->get_states( 'RO' )[ $j ] ) ) { return array(); } $r = array(); foreach ( $f->puncte_judet( $j ) as $id => $x ) { $r[] = array( (string) $id, $x[0], $x[2], $x[3], $x[4] ); } usort( $r, fn( $a, $b ) => strcasecmp( $a[2] . $a[1], $b[2] . $b[1] ) ); return $r;
	}, false );
	mro_ajax( 'fanbox_alege', function () use ( $f ) {
		$p = $f->punct_dupa_id( mro_cere( 'id' ) ); if ( ! $p ) { return new WP_Error( 'fanbox', 'FANbox-ul acesta nu mai e în listă. Alege altul.' ); }
		if ( WC()->session && ! WC()->session->has_session() ) { WC()->session->set_customer_session_cookie( true ); } WC()->session->set( 'mro_fanbox', $p['id'] ); return array( 'nume' => $p['nume'] );
	} );
	add_action( 'woocommerce_after_checkout_validation', function ( $d, $e ) use ( $f ) {
		if ( 'punct' !== $f->fel( mro_livrare_aleasa() ) ) { return; } if ( ! mro_fanbox_ales( $f ) ) { $e->add( 'mro_fanbox', 'Alege un FANbox din listă.' ); }
		$t = preg_replace( '/^(?:\+?40|0040)(?=\d{9}$)/', '0', preg_replace( '/[^\d+]/', '', (string) ( $d['billing_phone'] ?? '' ) ) ); if ( '' !== $t && ! preg_match( '/^07\d{8}$/', $t ) ) { $e->add( 'billing_phone', 'Pentru FANbox scrie un număr de mobil: pe el primești codul cu care deschizi sertarul.', array( 'id' => 'billing_phone' ) ); }
	}, 10, 2 );
	add_action( 'woocommerce_checkout_create_order', function ( $o ) use ( $f ) { $p = 'punct' === $f->fel( mro_livrare_aleasa() ) ? mro_fanbox_ales( $f ) : array(); if ( $p ) { $o->update_meta_data( '_mro_fanbox', $p ); } else { $o->delete_meta_data( '_mro_fanbox' ); } } );
}
