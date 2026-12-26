<?php
/** Personalizarea in cos: ce a completat clientul se verifica pe server, isi pune pretul in plus pe linie si trece pe randul comenzii. */
defined( 'ABSPATH' ) || exit;
if ( function_exists( 'mro_pers_primit' ) ) { return; }

/** Ce a completat clientul: [[id, tip, nume, val, fisier], …] sau WP_Error, cu ce ii spunem. Numele campului poarta produsul, ca un set adaugat odata sa nu isi incurce textele. */
function mro_pers_primit( WC_Product $p ) {
	$pid = $p->get_parent_id() ?: $p->get_id(); $t = $_POST['mro_pers'][ $pid ] ?? array(); $t = is_array( $t ) ? wp_unslash( $t ) : array(); $f = $_FILES['mro_pers'] ?? array(); $v = array(); $poze = array(); // phpcs:ignore
	foreach ( mro_pers_campuri( $p ) as $id => $c ) {
		$n = $c['nume'];
		if ( 'poza' === $c['tip'] ) {
			$e = $f['error'][ $pid ][ $id ] ?? UPLOAD_ERR_NO_FILE; if ( UPLOAD_ERR_NO_FILE === $e ) { if ( $c['cere'] ) { return new WP_Error( 'lipsa', "Alege poza de la „{$n}”." ); } continue; }
			$poze[] = count( $v ); $v[] = array( 'id' => $id, 'tip' => 'poza', 'nume' => $n, 'val' => 'trimisă', 'fisier' => array( 'tmp_name' => $f['tmp_name'][ $pid ][ $id ], 'error' => (int) $e, 'size' => (int) $f['size'][ $pid ][ $id ] ) ); continue;
		}
		// Textul ramane exact cum l-a scris: „<3” si „100%” se graveaza asa. Se curata la afisare.
		$x = is_scalar( $t[ $id ] ?? '' ) ? wp_check_invalid_utf8( (string) ( $t[ $id ] ?? '' ) ) : ''; $x = str_replace( array( "\r\n", "\r" ), "\n", $x ); $x = trim( (string) preg_replace( ( 'mesaj' === $c['tip'] ? '/(?!\n)' : '/' ) . '[\p{Cc}\x{202A}-\x{202E}\x{2066}-\x{2069}]+/u', ' ', $x ) );
		if ( '' === $x ) { if ( $c['cere'] ) { return new WP_Error( 'lipsa', "Completează „{$n}”." ); } continue; }
		if ( 'alege' === $c['tip'] && ! isset( $c['optiuni'][ $x ] ) ) { return new WP_Error( 'optiune', "Alege din nou „{$n}”: varianta aceea nu mai e în listă." ); }
		if ( 'alege' !== $c['tip'] && mb_strlen( $x ) > $c['max'] ) { return new WP_Error( 'lung', "„{$n}” poate avea cel mult " . mro_cate( $c['max'], 'semn', 'semne' ) . '.' ); }
		$v[] = array( 'id' => $id, 'tip' => $c['tip'], 'nume' => $n, 'val' => $x );
	}
	// Pozele la urma: daca un text nu e bun, nu ramane pe server o poza fara rost.
	foreach ( $poze as $i ) { $x = mro_pers_poza_ia( $v[ $i ]['fisier'], mro_pers_campuri( $p )[ $v[ $i ]['id'] ] ); if ( is_wp_error( $x ) ) { return $x; } $v[ $i ]['fisier'] = $x; } return $v;
}
/** Cat costa in plus o valoare, la pretul de acum al campului. */
function mro_pers_plus( WC_Product $p, array $v ): float { $c = mro_pers_campuri( $p )[ $v['id'] ] ?? null; return ! $c ? 0.0 : (float) ( 'alege' === $c['tip'] ? $c['optiuni'][ $v['val'] ] ?? 0 : $c['pret'] ); }
/** Clientul a dat un text sau o poza? Atunci produsul e doar al lui si nu se mai returneaza. */
function mro_pers_e_unic( $v ): bool { foreach ( is_array( $v ) ? $v : array() as $x ) { if ( mro_pers_unic( $x['tip'] ?? 'alege' ) ) { return true; } } return false; }
function mro_pers_fara_retur(): string { return function_exists( 'mro_fara_retur_feluri' ) && mro_activ( 'retragere' ) ? mro_fara_retur_feluri()['comanda'][1] : 'Nu se poate returna: îl facem la comandă, pentru tine'; }

/** Are o poza care nu mai e pe server? */
function mro_pers_fara_poza( array $v ): bool { foreach ( $v as $x ) { if ( 'poza' === $x['tip'] && ! mro_pers_poza_este( (string) ( $x['fisier'] ?? '' ) ) ) { return true; } } return false; }

/** Pretul in plus se pune pe linia din cos, nu pe produs. */
function mro_pers_linie( $x ) { if ( is_array( $x ) && ! empty( $x['mro_pers'] ) && ( $x['data'] ?? null ) instanceof WC_Product ) { mro_pret_linie( $x['data'], array( 'plus' => array_sum( array_map( fn( $v ) => mro_pers_plus( $x['data'], $v ), $x['mro_pers'] ) ) ) ); } return $x; }

/** Valoarea, gata de aratat. Textul clientului nu se traduce. */
function mro_pers_arata( array $v, bool $panou = false ): string { return 'poza' === $v['tip'] ? mro_pers_poza_html( (string) ( $v['fisier'] ?? '' ), $panou ) : ( 'alege' === $v['tip'] ? esc_html( $v['val'] ) : '<span class="notranslate">' . nl2br( esc_html( $v['val'] ) ) . '</span>' ); }

function mro_pers_porneste_cosul(): void {
	// Aici trece orice adaugare in cos: formularul, butonul din lista, un link direct, un set. Eroarea ajunge la client ca mesaj.
	add_filter( 'woocommerce_add_cart_item_data', function ( $d, $id ) {
		$p = wc_get_product( $id ); if ( ! $p || ! mro_pers_campuri( $p ) || ! empty( $d['mro_oferta'] ) ) { return $d; } // la o oferta, textul se stabileste cu magazinul
		if ( empty( $d['mro_pers'] ) ) { $v = mro_pers_primit( $p ); if ( is_wp_error( $v ) ) { throw new Exception( esc_html( $v->get_error_message() ) ); } if ( $v ) { $d['mro_pers'] = $v; } } return $d;
	}, 10, 2 );
	foreach ( array( 'woocommerce_add_cart_item', 'woocommerce_get_cart_item_from_session', 'woocommerce_add_order_again_cart_item' ) as $h ) { add_filter( $h, 'mro_pers_linie' ); }
	add_filter( 'woocommerce_get_item_data', function ( $l, $x ) {
		if ( empty( $x['mro_pers'] ) ) { return $l; } foreach ( $x['mro_pers'] as $v ) { $c = mro_pers_plus( $x['data'], $v ); $l[] = array( 'key' => $v['nume'], 'value' => $v['val'], 'display' => mro_pers_arata( $v ) . ( $c ? ' <span class="mro-pers-plus">(+' . esc_html( mro_lei( $c ) ) . ')</span>' : '' ) ); }
		if ( mro_pers_e_unic( $x['mro_pers'] ) ) { $l[] = array( 'key' => 'Retur', 'value' => mro_pers_fara_retur() ); } return $l;
	}, 10, 2 );
	// O poza stearsa intre timp: comanda nu pleaca fara ea.
	add_action( 'woocommerce_check_cart_items', function () {
		foreach ( WC()->cart->get_cart() as $x ) { if ( mro_pers_fara_poza( $x['mro_pers'] ?? array() ) ) { wc_add_notice( 'Poza pentru „' . esc_html( $x['data']->get_name() ) . '” s-a șters între timp. Scoate produsul din coș și alege poza din nou pe pagina lui.', 'error' ); } }
	} );
	add_action( 'woocommerce_checkout_create_order_line_item', function ( $i, $k, $x ) {
		if ( empty( $x['mro_pers'] ) ) { return; } $i->update_meta_data( '_mro_pers', $x['mro_pers'] );
		foreach ( $x['mro_pers'] as $v ) { $i->add_meta_data( $v['nume'], strtr( $v['val'], array( '<' => '‹', '>' => '›' ) ) ); $f = mro_pers_poza_cale( (string) ( $v['fisier'] ?? '' ) ); if ( $f && is_file( $f ) ) { touch( $f ); } } // phpcs:ignore
	}, 10, 3 );
	// „Comanda din nou”: textul si poza, daca mai exista, vin din comanda veche.
	add_filter( 'woocommerce_order_again_cart_item_data', function ( $d, $i ) { $v = $i->get_meta( '_mro_pers' ); return ! is_array( $v ) || ! $v ? $d : $d + ( mro_pers_fara_poza( $v ) ? array( 'mro_pers_lipsa' => 1 ) : array( 'mro_pers' => $v ) ); }, 10, 2 );
	add_filter( 'woocommerce_add_to_cart_validation', function ( $ok, $id, $q = 1, $v = 0, $a = array(), $d = null ) {
		$p = is_array( $d ) && $ok && empty( $d['mro_pers'] ) ? wc_get_product( $id ) : null; if ( ! $p || ( empty( $d['mro_pers_lipsa'] ) && ! mro_pers_cere( $p ) ) ) { return $ok; } wc_add_notice( '„' . esc_html( $p->get_name() ) . '” se personalizează. Alege din nou pe pagina lui ce vrei pe el.', 'error' ); return false;
	}, 10, 6 );
	// In liste, un produs cu ceva obligatoriu nu se adauga direct: butonul duce la pagina lui.
	add_filter( 'mro_adauga_direct', fn( $da, $p ) => $da && ! mro_pers_cere( $p ), 10, 2 ); $duce = fn( $p ) => $p->is_type( 'simple' ) && $p->is_purchasable() && $p->is_in_stock() && mro_pers_cere( $p );
	add_filter( 'woocommerce_product_add_to_cart_url', fn( $u, $p ) => $duce( $p ) ? $p->get_permalink() : $u, 10, 2 ); add_filter( 'woocommerce_product_supports', fn( $d, $f, $p ) => 'ajax_add_to_cart' === $f && $duce( $p ) ? false : $d, 10, 3 ); add_filter( 'woocommerce_product_add_to_cart_text', fn( $t, $p ) => $duce( $p ) ? 'Personalizează' : $t, 30, 2 );
}
