<?php
/** Datele comerciantului, intr-un singur loc. In pagini: [firma camp="cui"]; in subsol: [firma_bloc]. */
defined( 'ABSPATH' ) || exit;
$t = fn( $e, $tip = 'text' ) => array( 'eticheta' => $e, 'tip' => $tip, 'implicit' => '' );
return array(
	'titlu' => 'Datele firmei', 'grup' => 'legal',
	'descriere' => 'Denumire, CUI, sediu și contact, scrise o singură dată. Apar în subsol, în paginile legale și în emailuri.',
	'setari' => array(
		'denumire' => $t( 'Denumire firmă' ), 'cui' => $t( 'CUI' ), 'reg_com' => $t( 'Nr. Registrul Comerțului' ), 'capital' => $t( 'Capital social' ),
		'sediu' => $t( 'Sediu social' ), 'retur' => array( 'ajutor' => 'Unde îți trimit clienții produsele înapoi. Goală, se folosește sediul.' ) + $t( 'Adresa de retur' ), 'telefon' => $t( 'Telefon' ), 'email' => $t( 'Email', 'email' ), 'program' => array( 'public' => 1 ) + $t( 'Program' ),
		'banca' => $t( 'Bancă' ), 'iban' => $t( 'IBAN' ), 'facebook' => $t( 'Facebook (adresa paginii)', 'url' ), 'instagram' => $t( 'Instagram', 'url' ), 'tiktok' => $t( 'TikTok', 'url' ),
	),
	'porneste' => function () {
		add_shortcode( 'firma', function ( $a ) {
			$c = sanitize_key( $a['camp'] ?? 'denumire' );
			$v = mro_firma( $c );
			if ( '' === $v ) {
				return current_user_can( 'manage_woocommerce' ) && ! doing_action( 'woocommerce_email_customer_details' ) ? '<mark>[completează: ' . esc_html( $c ) . ']</mark>' : '';
			}
			if ( 'email' === $c ) {
				return '<a href="mailto:' . esc_attr( antispambot( $v ) ) . '">' . esc_html( antispambot( $v ) ) . '</a>';
			}
			return 'telefon' === $c ? '<a href="tel:' . esc_attr( preg_replace( '/[^+\d]/', '', $v ) ) . '">' . esc_html( $v ) . '</a>' : esc_html( $v );
		} );
		add_shortcode( 'firma_bloc', function () {
			$r = array( '<strong>' . esc_html( mro_firma( 'denumire' ) ) . '</strong>' );
			foreach ( array( 'cui' => 'CUI ', 'reg_com' => 'Reg. Com. ', 'capital' => 'Capital social ', 'sediu' => '' ) as $k => $e ) {
				if ( mro_firma( $k ) ) {
					$r[] = $e . esc_html( mro_firma( $k ) );
				}
			}
			foreach ( array( 'telefon', 'email' ) as $k ) {
				if ( mro_firma( $k ) ) {
					$r[] = do_shortcode( "[firma camp=\"$k\"]" );
				}
			}
			if ( mro_firma( 'program' ) ) {
				$r[] = esc_html( mro_firma( 'program' ) );
			}
			$s = array();
			foreach ( array( 'facebook' => 'Facebook', 'instagram' => 'Instagram', 'tiktok' => 'TikTok' ) as $k => $e ) {
				if ( mro_firma( $k ) ) {
					$s[] = '<a href="' . esc_url( mro_firma( $k ) ) . '" rel="me noopener">' . $e . '</a>';
				}
			}
			return '<address class="mro-firma">' . implode( '<br>', $r ) . ( $s ? '<span class="mro-firma__social">' . implode( ' ', $s ) . '</span>' : '' ) . '</address>';
		} );
		add_filter( 'woocommerce_email_footer_text', function ( $x ) {
			return $x . '<br>' . esc_html( implode( ' · ', array_filter( array( mro_firma( 'denumire' ), mro_firma( 'cui' ) ? 'CUI ' . mro_firma( 'cui' ) : '', mro_firma( 'reg_com' ), mro_firma( 'telefon' ) ) ) ) );
		} );
	},
);
