<?php
/**
 * Produse personalizate: text gravat, alegere din lista, poza trimisa de client, cu pret in plus. Campurile sunt in campuri.php, pozele in poze.php,
 * cosul in cos.php, iar ce urmeaza dupa comanda in comanda.php.
 */
defined( 'ABSPATH' ) || exit;
foreach ( array( 'campuri', 'poze', 'cos', 'comanda' ) as $f ) { require_once __DIR__ . "/$f.php"; }
// In afara lui „porneste”: cu functia oprita, comenzile vechi trebuie sa se poata face, iar termenul de stergere promis clientului curge mai departe.
if ( ! has_filter( 'woocommerce_order_item_get_formatted_meta_data', 'mro_pers_in_comanda' ) ) {
	add_filter( 'woocommerce_order_item_get_formatted_meta_data', 'mro_pers_in_comanda', 10, 2 ); add_filter( 'woocommerce_hidden_order_itemmeta', fn( $l ) => array_merge( $l, array( '_mro_pers' ) ) );
	add_filter( 'mro_fara_retur_rand', fn( $t, $i ) => mro_pers_e_unic( mro_pers_pe_rand( $i ) ) ? mro_pers_fara_retur() : $t, 10, 2 ); add_action( 'mro_poze_zilnic', 'mro_pers_poze_sterge' ); add_action( 'wc_ajax_mro_poza', 'mro_pers_poza_arata' );
	add_filter( 'wp_privacy_personal_data_exporters', fn( $l ) => $l + array( 'mro-personalizare' => array( 'exporter_friendly_name' => 'Produse personalizate', 'callback' => 'mro_pers_gdpr_exporta' ) ) );
	add_filter( 'wp_privacy_personal_data_erasers', fn( $l ) => $l + array( 'mro-personalizare' => array( 'eraser_friendly_name' => 'Pozele pentru produse personalizate', 'callback' => 'mro_pers_gdpr_sterge' ) ) );
}
return array(
	'titlu' => 'Produse personalizate', 'grup' => 'produs',
	'descriere' => 'Clientul scrie textul gravat, alege din lista ta sau trimite o poză, cu sau fără preț în plus. Câmpurile se pun pe fiecare produs, în fila „Personalizare”. Cu text sau poză, produsul nu se mai poate returna, iar clientul vede asta pe pagina lui, în coș, la comandă și în email.',
	'setari' => array(
		'nota' => array( 'public' => 1, 'eticheta' => 'Avertismentul de lângă câmpuri', 'tip' => 'zona', 'implicit' => 'Cu textul sau poza ta, produsul e făcut doar pentru tine și nu se mai poate returna dacă te răzgândești. Garanția legală rămâne valabilă.' ),
		'luni' => array( 'eticheta' => 'Cât se păstrează pozele după comandă (luni, 0 = mereu)', 'tip' => 'numar', 'implicit' => 6, 'pas' => 1, 'ajutor' => 'Apoi se șterg singure. Termenul e scris lângă câmp și în politica de confidențialitate. Pozele din coșuri neterminate se șterg după 14 zile.' ),
		'mb'   => array( 'eticheta' => 'Cât de mare poate fi o poză (MB)', 'tip' => 'numar', 'implicit' => 15, 'pas' => 1, 'ajutor' => 'Contează și limita găzduirii: aici se pot trimite cel mult ' . str_replace( '.', ',', (string) ( floor( wp_max_upload_size() / MB_IN_BYTES * 10 ) / 10 ) ) . ' MB.' ),
	),
	'porneste' => function () {
		mro_cron( 'mro_poze_zilnic', 'daily' ); mro_pers_porneste_cosul();
		add_filter( 'woocommerce_product_data_tabs', fn( $l ) => $l + array( 'mro_pers' => array( 'label' => 'Personalizare', 'target' => 'mro_pers', 'class' => array( 'hide_if_grouped', 'hide_if_external' ), 'priority' => 66 ) ) ); add_action( 'woocommerce_product_data_panels', 'mro_pers_fila' );
		add_action( 'woocommerce_admin_process_product_object', function ( $p ) { if ( isset( $_POST['mro_pers_da'] ) ) { $p->update_meta_data( '_mro_pers', mro_pers_in_text( is_array( $_POST['mro_pers_c'] ?? null ) ? wp_unslash( $_POST['mro_pers_c'] ) : array() ) ); } } ); // phpcs:ignore
		add_filter( 'mro_csv', fn( $l ) => $l + array( '_mro_pers' => array( 'Personalizare', 'zona' ) ) );
		$html = fn( $p ) => mro_pers_campuri( $p ) ? mro_sablon( 'personalizare', 'formular', array( 'p' => $p, 'campuri' => mro_pers_campuri( $p ) ) ) : '';
		add_action( 'woocommerce_before_add_to_cart_button', function () use ( $html ) { $p = mro_produs(); if ( $p && ! $p->is_type( array( 'grouped', 'external' ) ) ) { echo $html( $p ); } }, 5 ); // phpcs:ignore
		add_filter( 'mro_texte_produs', function ( $l, $p ) { foreach ( mro_pers_campuri( $p ) as $c ) { foreach ( array_merge( array( $c['nume'], $c['ajutor'] ), array_map( 'strval', array_keys( $c['optiuni'] ) ) ) as $x ) { if ( '' !== $x ) { $l[] = '<p>' . esc_html( $x ) . '</p>'; } } } return $l; }, 10, 2 );
		// Cand textul sau poza sunt obligatorii, produsul nu se poate cumpara altfel, deci nici pagina lui nu promite retur.
		add_filter( 'mro_fara_retur_pe_pagina', fn( $t, $p ) => $t || ! array_filter( mro_pers_campuri( $p ), fn( $c ) => $c['cere'] && mro_pers_unic( $c['tip'] ) ) ? $t : mro_pers_fara_retur(), 10, 2 );
		add_shortcode( 'personalizare', function () { $l = mro_pers_luni(); return '<p>' . esc_html( 'Pentru produse personalizate: textul și pozele pe care ni le trimiți. Le folosim doar ca să facem produsul tău. Textul rămâne pe comandă, ' . ( $l ? 'iar pozele se șterg la ' . mro_cate( $l, 'lună', 'luni' ) . ' după comandă' : 'la fel și pozele' ) . '. Pozele din coșurile neterminate se șterg după 14 zile.' ) . '</p>'; } );
		add_filter( 'mro_verificare', function ( $l ) {
			$are = get_posts( array( 'post_type' => 'product', 'post_status' => 'publish', 'fields' => 'ids', 'numberposts' => 1, 'meta_key' => '_mro_pers', 'meta_compare' => '!=', 'meta_value' => '' ) ); if ( ! $are ) { return $l; } // phpcs:ignore
			$p = get_post( (int) ( get_option( 'mro_pagini', array() )['confidentialitate'] ?? 0 ) ); if ( $p ) { $l[] = mro_rand( 'Produse personalizate, în politica de confidențialitate', array( ! preg_match( '/\[personalizare\]|personalizat/u', $p->post_content ) ? 'Politica nu spune ce faci cu textele și pozele trimise de clienți. Pune în ea [personalizare]: textul se scrie singur, cu termenul din setări.' : '' ), 'Sunt pomenite.', 'lansare', get_edit_post_link( $p, 'raw' ) ?? '' ); } return $l;
		} );
	},
);
