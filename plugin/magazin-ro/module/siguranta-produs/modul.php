<?php
/**
 * Regulamentul (UE) 2023/988, art. 19: in oferta online apar producatorul, persoana responsabila din UE cand producatorul e din afara ei,
 * datele de identificare si avertismentele. Datele comune se scriu o data, in setari; ce e pe produs le inlocuieste.
 */
defined( 'ABSPATH' ) || exit;
if ( ! function_exists( 'mro_siguranta' ) ) {
	/** Campurile de pe produs: cheie => [eticheta, tip, ajutor]. Cu aceleasi nume apar si coloanele din CSV. */
	function mro_siguranta_campuri(): array {
		return array(
			'_mro_producator'          => array( 'Producător', 'text', 'Numele sau marca înregistrată. Gol = producătorul din setările magazinului.' ),
			'_mro_producator_adresa'   => array( 'Adresa producătorului', 'text', 'Adresa poștală completă.' ),
			'_mro_producator_contact'  => array( 'Contactul producătorului', 'text', 'Email sau pagină de contact.' ),
			'_mro_responsabil'         => array( 'Responsabil în UE', 'text', 'Doar când producătorul e din afara Uniunii: importatorul sau reprezentantul lui.' ),
			'_mro_responsabil_adresa'  => array( 'Adresa responsabilului în UE', 'text', '' ),
			'_mro_responsabil_contact' => array( 'Contactul responsabilului în UE', 'text', 'Email sau pagină de contact.' ),
			'_mro_identificare'        => array( 'Model, tip sau lot', 'text', 'Cum se recunoaște produsul. Codul SKU și codul de bare apar singure.' ),
			'_mro_avertismente'        => array( 'Avertismente', 'zona', 'Avertismentele și instrucțiunile de siguranță de pe ambalaj, în română.' ),
		);
	}
	/** Datele de aratat pentru un produs. Adresa si contactul comune se folosesc doar cu producatorul comun, ca sa nu se amestece doua firme. */
	function mro_siguranta( WC_Product $p ): array {
		$p = $p->is_type( 'variation' ) ? ( wc_get_product( $p->get_parent_id() ) ?: $p ) : $p; $d = array();
		foreach ( array( 'producator', 'responsabil' ) as $c ) {
			$al = '' !== trim( (string) $p->get_meta( '_mro_producator' ) ) || '' !== trim( (string) $p->get_meta( "_mro_$c" ) );
			foreach ( array( '', '_adresa', '_contact' ) as $x ) { $d[ $c . $x ] = trim( (string) ( $al ? $p->get_meta( "_mro_$c$x" ) : mro_set( 'siguranta-produs', $c . $x ) ) ); }
		}
		$d['identificare'] = trim( (string) $p->get_meta( '_mro_identificare' ) ); $d['sku'] = $p->get_sku(); $d['gtin'] = $p->get_global_unique_id();
		$d['avertismente'] = trim( (string) $p->get_meta( '_mro_avertismente' ) ) ?: trim( (string) mro_set( 'siguranta-produs', 'avertismente' ) );
		return $d;
	}
	/** Ce lipseste: producatorul, adresa sau contactul lui. Gol = complet. */
	function mro_siguranta_lipsa( WC_Product $p ): array { $d = mro_siguranta( $p ); return array_keys( array_filter( array( 'producător' => '' === $d['producator'], 'adresa producătorului' => '' === $d['producator_adresa'], 'contactul producătorului' => '' === $d['producator_contact'] ) ) ); }
	function mro_siguranta_contact( string $c ): string {
		if ( is_email( $c ) ) { return '<a href="mailto:' . esc_attr( antispambot( $c ) ) . '">' . esc_html( antispambot( $c ) ) . '</a>'; }
		return preg_match( '#^(https?://|www\.)\S+$#i', $c ) ? '<a href="' . esc_url( str_starts_with( strtolower( $c ), 'http' ) ? $c : "https://$c" ) . '" rel="nofollow noopener">' . esc_html( preg_replace( '#^https?://#i', '', $c ) ) . '</a>' : esc_html( $c );
	}
	/** Randurile de aratat: eticheta => HTML. Fara producator nu se arata nimic: datele nu se inventeaza. */
	function mro_siguranta_randuri( WC_Product $p ): array {
		$d = mro_siguranta( $p ); if ( '' === $d['producator'] ) { return array(); }
		$firma = fn( $c ) => implode( '<br>', array_filter( array( esc_html( $d[ $c ] ), esc_html( $d[ $c . '_adresa' ] ), mro_siguranta_contact( $d[ $c . '_contact' ] ) ) ) );
		return array_filter( array(
			'Producător'                       => $firma( 'producator' ),
			'Persoana responsabilă în UE'      => $d['responsabil'] ? $firma( 'responsabil' ) : '',
			'Date de identificare'             => implode( '<br>', array_filter( array( esc_html( $d['identificare'] ), $d['sku'] ? 'Cod produs: ' . esc_html( $d['sku'] ) : '', $d['gtin'] ? 'Cod de bare: ' . esc_html( $d['gtin'] ) : '' ) ) ),
			'Avertismente și siguranță'        => nl2br( esc_html( $d['avertismente'] ) ),
		) );
	}
}
$t = fn( $e, $a = '' ) => array( 'eticheta' => $e, 'tip' => 'text', 'implicit' => '', 'ajutor' => $a );
return array(
	'titlu' => 'Producător și siguranță', 'grup' => 'legal',
	'descriere' => 'Cerute de Regulamentul (UE) 2023/988 la orice produs vândut online: producătorul cu adresă și contact, responsabilul din UE, codurile și avertismentele. Ce e la fel la toate produsele scrii aici; restul, pe produs sau din fișierul CSV.',
	'setari' => array(
		'producator'         => $t( 'Producătorul obișnuit', 'Se folosește la produsele care nu au altul. Gol, dacă fiecare produs are producătorul lui.' ), 'producator_adresa' => $t( 'Adresa lui poștală' ), 'producator_contact' => $t( 'Email sau pagină de contact' ),
		'responsabil'        => $t( 'Responsabil în UE', 'Doar dacă producătorul e din afara Uniunii.' ), 'responsabil_adresa' => $t( 'Adresa responsabilului' ), 'responsabil_contact' => $t( 'Email sau pagină de contact' ),
		'avertismente'       => array( 'public' => 1, 'eticheta' => 'Avertisment comun', 'tip' => 'zona', 'implicit' => '', 'ajutor' => 'Apare la produsele fără avertisment propriu.' ),
	),
	'porneste' => function () {
		add_action( 'mro_zona_produs-jos', function ( $p ) {
			$r = $p && ! $p->is_virtual() ? mro_siguranta_randuri( $p ) : array(); if ( ! $r ) { return; }
			echo '<section class="mro-siguranta" id="siguranta"><h2>Producător și siguranță</h2><dl>'; foreach ( $r as $e => $v ) { echo '<div><dt>' . esc_html( $e ) . "</dt><dd>$v</dd></div>"; } echo '</dl></section>'; // phpcs:ignore
		}, 20 );
		add_filter( 'woocommerce_product_data_tabs', fn( $l ) => $l + array( 'mro_siguranta' => array( 'label' => 'Producător și siguranță', 'target' => 'mro_siguranta', 'class' => array( 'hide_if_virtual' ), 'priority' => 65 ) ) );
		add_action( 'woocommerce_product_data_panels', function () {
			global $product_object; $c = mro_set( 'siguranta-produs', 'producator' ); $lipsa = $product_object ? mro_siguranta_lipsa( $product_object ) : array();
			echo '<div id="mro_siguranta" class="panel woocommerce_options_panel hidden"><div class="options_group"><p class="form-field" style="padding-left:12px!important">' . ( $c ? 'Dacă lași producătorul gol, apare <strong>' . esc_html( $c ) . '</strong>, din setările magazinului.' : 'Nu ai un producător obișnuit în setări, deci completează-l aici.' ) . ( $lipsa ? ' <span style="color:#b32d2e">Lipsește: ' . esc_html( implode( ', ', $lipsa ) ) . '.</span>' : '' ) . '</p>';
			foreach ( mro_siguranta_campuri() as $k => $x ) { $a = array( 'id' => $k, 'label' => $x[0] ) + ( $x[2] ? array( 'desc_tip' => true, 'description' => $x[2] ) : array() ); 'zona' === $x[1] ? woocommerce_wp_textarea_input( $a + array( 'rows' => 4, 'style' => 'height:auto' ) ) : woocommerce_wp_text_input( $a ); }
			echo '</div></div>';
		} );
		add_action( 'woocommerce_admin_process_product_object', function ( $p ) { foreach ( mro_siguranta_campuri() as $k => $x ) { if ( isset( $_POST[ $k ] ) ) { $p->update_meta_data( $k, 'zona' === $x[1] ? sanitize_textarea_field( wp_unslash( $_POST[ $k ] ) ) : mro_cere( $k ) ); } } } ); // phpcs:ignore
		add_filter( 'mro_csv', fn( $l ) => $l + mro_siguranta_campuri() );
	},
);
