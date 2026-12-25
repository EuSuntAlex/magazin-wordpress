<?php
/**
 * Persoana fizica / firma la finalizarea comenzii, cu verificarea CUI-ului si completare din ANAF.
 * Datele se salveaza si in campurile citite de pluginul oficial SmartBill (smartbill_billing_*).
 */
defined( 'ABSPATH' ) || exit;
require_once __DIR__ . '/comanda.php';
return array(
	'titlu' => 'Facturare pe firmă', 'grup' => 'comanda',
	'descriere' => 'Persoană fizică sau firmă la comandă. Verifică CUI-ul și completează datele firmei din ANAF. Le corectezi și tu, direct în comandă. Compatibil cu SmartBill.',
	'setari' => array( 'anaf' => array( 'eticheta' => 'Completează datele firmei din ANAF', 'tip' => 'da_nu', 'implicit' => 1 ), 'reg_com' => array( 'eticheta' => 'Cere nr. Registrul Comerțului', 'tip' => 'da_nu', 'implicit' => 1 ) ),
	'porneste' => function () {
		add_filter( 'woocommerce_billing_fields', function ( $f ) {
			$f['billing_tip'] = array( 'type' => 'radio', 'label' => 'Facturare pe', 'options' => array( 'pf' => 'Persoană fizică', 'pj' => 'Firmă' ), 'default' => 'pf', 'required' => true, 'class' => array( 'form-row-wide', 'mro-tip' ), 'priority' => 1 );
			$f['billing_cui'] = array( 'label' => 'CUI', 'required' => false, 'class' => array( 'form-row-first', 'mro-pj' ), 'priority' => 2, 'custom_attributes' => array( 'inputmode' => 'text', 'data-anaf' => (int) mro_set( 'firma-checkout', 'anaf' ) ), 'autocomplete' => 'off' );
			$f['billing_company'] = array( 'label' => 'Denumirea firmei', 'required' => false, 'class' => array( 'form-row-last', 'mro-pj' ), 'priority' => 3, 'autocomplete' => 'organization' );
			if ( mro_set( 'firma-checkout', 'reg_com' ) ) {
				$f['billing_reg_com'] = array( 'label' => 'Nr. Registrul Comerțului', 'required' => false, 'class' => array( 'form-row-wide', 'mro-pj' ), 'priority' => 4 );
			}
			return $f;
		}, 20 );
		// In adresele din cont, „Persoană fizică” vine alesa, ca la comanda: altfel salvarea se oprea la un camp pe care clientul nu-l observa.
		add_filter( 'woocommerce_address_to_edit', function ( $a ) { if ( isset( $a['billing_tip'] ) && empty( $a['billing_tip']['value'] ) ) { $a['billing_tip']['value'] = 'pf'; } return $a; } );
		// Cu asterisc in pagina; verificarea se face mai jos, doar pentru firme.
		add_filter( 'woocommerce_form_field_args', fn( $a, $k ) => in_array( $k, array( 'billing_cui', 'billing_company' ), true ) ? array( 'required' => true ) + $a : $a, 10, 2 );
		// Campurile de firma raman completate, dar ascunse, cand clientul trece pe „Persoana fizica”. Golite aici, nu mai ajung la livrare si in cont.
		foreach ( array( 'billing_company', 'billing_cui', 'billing_reg_com' ) as $k ) {
			foreach ( array( 'checkout', 'myaccount' ) as $unde ) { add_filter( "woocommerce_process_{$unde}_field_$k", fn( $v ) => 'pj' === mro_cere( 'billing_tip' ) ? $v : '' ); }
		}
		$verifica = function ( array $d, callable $eroare ) {
			if ( 'pj' !== ( $d['billing_tip'] ?? '' ) ) {
				return;
			}
			$tara = (string) ( $d['billing_country'] ?? '' ) ?: 'RO';
			if ( ! mro_firma_cui( (string) ( $d['billing_cui'] ?? '' ), $tara ) ) {
				$eroare( 'billing_cui', 'RO' === $tara ? 'CUI-ul nu este corect. Verifică cifrele.' : 'Scrie codul de TVA al firmei.' );
			}
			if ( '' === trim( (string) ( $d['billing_company'] ?? '' ) ) ) {
				$eroare( 'billing_company', 'Scrie denumirea firmei.' );
			}
		};
		add_action( 'woocommerce_after_checkout_validation', fn( $d, $e ) => $verifica( $d, fn( $c, $m ) => $e->add( $c, $m, array( 'id' => $c ) ) ), 10, 2 );
		add_action( 'woocommerce_after_save_address_validation', function ( $id, $tip, $campuri, $client ) use ( $verifica ) {
			if ( 'billing' !== $tip ) {
				return;
			}
			$verifica( wp_unslash( $_POST ), fn( $c, $m ) => wc_add_notice( $m, 'error' ) ); // phpcs:ignore
			// O comanda mai veche a pus aceeasi firma si la livrare: pleaca odata cu ea.
			if ( '' === $client->get_billing_company() && $client->get_shipping_company() === $client->get_data()['billing']['company'] ) {
				$client->set_shipping_company( '' );
			}
		}, 10, 4 );
		add_action( 'woocommerce_checkout_create_order', function ( $o, $d ) {
			$pj = 'pj' === ( $d['billing_tip'] ?? 'pf' );
			$cui = $pj ? mro_firma_cui( (string) $d['billing_cui'] ) : ''; mro_firma_smartbill( $o, $pj, $cui, $pj ? (string) ( $d['billing_reg_com'] ?? '' ) : '' );
			if ( $pj ) {
				$o->update_meta_data( '_billing_cui', $cui );
			} else {
				$o->delete_meta_data( '_billing_cui' );
				$o->delete_meta_data( '_billing_reg_com' );
			}
		}, 20, 2 );
		$rand = function ( $o ) {
			return 'pj' === $o->get_meta( '_billing_tip' ) ? array_filter( array( 'CUI' => $o->get_meta( '_billing_cui' ), 'Reg. Com.' => $o->get_meta( '_billing_reg_com' ) ) ) : array();
		};
		// In panou, aceleasi date se vad si se corecteaza langa adresa.
		add_filter( 'woocommerce_admin_billing_fields', 'mro_firma_campuri', 10, 2 ); add_action( 'woocommerce_process_shop_order_meta', 'mro_firma_salveaza', 20 ); add_action( 'admin_print_footer_scripts', 'mro_firma_script' );
		add_filter( 'woocommerce_order_get_formatted_billing_address', function ( $a, $brut, $o ) use ( $rand ) {
			foreach ( is_admin() && ! wp_doing_ajax() ? array() : $rand( $o ) as $k => $v ) {
				$a .= '<br>' . esc_html( "$k: $v" );
			}
			return $a;
		}, 10, 3 );
		mro_ajax( 'cui', function () {
			$cui = mro_cui_valid( mro_cere( 'cui' ) );
			if ( ! $cui || ! mro_set( 'firma-checkout', 'anaf' ) ) {
				return new WP_Error( 'cui', 'CUI-ul nu este corect.' );
			}
			$r = get_transient( "mro_anaf2_$cui" );
			if ( ! is_array( $r ) ) {
				if ( mro_prea_des( 'anaf', 10, 10 * MINUTE_IN_SECONDS ) ) {
					return new WP_Error( 'des', 'Completează datele firmei de mână.' );
				}
				$h = wp_remote_post( 'https://webservicesp.anaf.ro/api/PlatitorTvaRest/v9/tva', array( 'timeout' => 6, 'headers' => array( 'Content-Type' => 'application/json' ), 'body' => wp_json_encode( array( array( 'cui' => (int) $cui, 'data' => wp_date( 'Y-m-d' ) ) ) ) ) );
				$j = is_wp_error( $h ) ? null : json_decode( wp_remote_retrieve_body( $h ), true );
				$g = $j['found'][0]['date_generale'] ?? null;
				if ( ! $g ) {
					return new WP_Error( 'anaf', 'Nu am găsit firma la ANAF. Completează datele de mână.' );
				}
				$s = $j['found'][0]['adresa_sediu_social'] ?? array();
				$r = array(
					'denumire' => $g['denumire'] ?? '', 'reg_com' => $g['nrRegCom'] ?? '', 'tva' => ! empty( $j['found'][0]['inregistrare_scop_Tva']['scpTVA'] ),
					'judet' => $s['scod_JudetAuto'] ?? '', 'oras' => trim( preg_replace( '/^(Mun\.|Orș\.|Orş\.|Com\.|Sat)\s*/u', '', (string) ( $s['sdenumire_Localitate'] ?? '' ) ) ),
					'strada' => trim( $s['sdenumire_Strada'] ?? '' ), 'numar' => trim( $s['snumar_Strada'] ?? '' ), 'cod' => $s['scod_Postal'] ?? '',
				);
				set_transient( "mro_anaf2_$cui", $r, DAY_IN_SECONDS );
			}
			// Localitatea, scrisa ca in lista curierului, si codul ei postal cand ANAF nu il are.
			if ( function_exists( 'mro_loc_cauta' ) && mro_activ( 'localitati' ) ) { $x = mro_loc_cauta( (string) $r['judet'], (string) $r['oras'], '', (string) $r['cod'] ); if ( isset( $x['nume'] ) ) { $r['oras'] = $x['nume']; $r['cod'] = $r['cod'] ?: $x['cod']; } }
			return $r;
		} );
	},
);
