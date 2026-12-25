<?php
/** Checkout mai scurt: fara campuri inutile, telefon verificat, judet inaintea localitatii. */
defined( 'ABSPATH' ) || exit;
return array(
	'titlu' => 'Checkout scurt pentru România', 'grup' => 'comanda',
	'descriere' => 'Scoate câmpurile care nu se folosesc, pune județul înaintea localității și verifică numărul de telefon.',
	'setari' => array( 'cod_postal' => array( 'eticheta' => 'Codul poștal este obligatoriu', 'tip' => 'da_nu', 'implicit' => 0 ) ),
	'porneste' => function () {
		add_filter( 'woocommerce_default_address_fields', function ( $f ) {
			unset( $f['address_2'] );
			$f['first_name'] = array( 'label' => 'Prenume', 'class' => array( 'form-row-last' ), 'priority' => 11 ) + $f['first_name'];
			$f['last_name']  = array( 'label' => 'Nume', 'class' => array( 'form-row-first' ), 'priority' => 10 ) + $f['last_name'];
			$f['state']      = array( 'priority' => 50, 'class' => array( 'form-row-first', 'address-field' ) ) + $f['state'];
			$f['city']       = array( 'priority' => 55, 'class' => array( 'form-row-last', 'address-field' ) ) + $f['city'];
			$f['address_1']  = array( 'label' => 'Strada, numărul, blocul, apartamentul', 'placeholder' => '', 'priority' => 60 ) + $f['address_1'];
			$f['postcode']   = array( 'priority' => 65, 'required' => (bool) mro_set( 'checkout-simplu', 'cod_postal' ) ) + $f['postcode'];
			return $f;
		}, 20 );
		add_filter( 'woocommerce_get_country_locale', function ( $l ) {
			$l['RO'] = array( 'state' => array( 'required' => true, 'label' => 'Județ', 'priority' => 50 ), 'city' => array( 'label' => 'Localitate', 'priority' => 55 ), 'postcode' => array( 'required' => (bool) mro_set( 'checkout-simplu', 'cod_postal' ), 'priority' => 65 ) );
			return $l;
		}, 20 );
		add_filter( 'woocommerce_billing_fields', function ( $f ) {
			$f['billing_email'] = array( 'priority' => 20, 'class' => array( 'form-row-first' ) ) + $f['billing_email'];
			$f['billing_phone'] = array( 'priority' => 21, 'class' => array( 'form-row-last' ), 'required' => true, 'description' => 'Pentru curier' ) + $f['billing_phone'];
			return $f;
		}, 30 );
		add_action( 'woocommerce_after_checkout_validation', function ( $d, $e ) {
			if ( 'RO' === ( $d['billing_country'] ?? 'RO' ) && ! empty( $d['billing_phone'] ) && ! preg_match( '/^(\+?40|0040|0)[237]\d{8}$/', preg_replace( '/[\s.\-()\/]/', '', $d['billing_phone'] ) ) ) {
				$e->add( 'billing_phone', 'Numărul de telefon nu este corect. Exemplu: 0722 123 456.', array( 'id' => 'billing_phone' ) );
			}
			// Fara prefix, curierul nu poate suna un client din alta tara. Un numar romanesc e bun si asa.
			if ( 'RO' !== ( $d['billing_country'] ?? 'RO' ) && ! empty( $d['billing_phone'] ) && ! preg_match( '/^((\+|00)[1-9]\d{7,14}|0[237]\d{8})$/', preg_replace( '/[\s.\-()\/]/', '', $d['billing_phone'] ) ) && ! $e->get_error_messages( 'billing_phone_validation' ) ) {
				$e->add( 'billing_phone', 'Numărul de telefon nu este corect. Scrie-l cu prefixul țării, de exemplu +49 151 23456789.', array( 'id' => 'billing_phone' ) );
			}
		}, 10, 2 );
	},
);
