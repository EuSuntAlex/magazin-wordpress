<?php
/**
 * Cantitatea din ambalaj si pretul pe kilogram, litru sau metru (HG 947/2000). O pornesc functiile „Alimente”, „Băuturi” si „Cosmetice” sau, singura, „Preț pe kg
 * sau litru”. Cantitatea se scrie intr-un singur camp, cu unitatea ei: „500 g”, „0,75 l”, „6 x 330 ml”. Asa merge la fel in panou si in fisierul Excel.
 */
defined( 'ABSPATH' ) || exit;

/** Unitatea => [unitatea pe care se da pretul, cate intra in ea, cum ii zice Google]. */
function mro_unitati(): array { return array( 'g' => array( 'kg', 1000, 'g' ), 'kg' => array( 'kg', 1, 'kg' ), 'ml' => array( 'l', 1000, 'ml' ), 'cl' => array( 'l', 100, 'cl' ), 'l' => array( 'l', 1, 'l' ), 'cm' => array( 'm', 100, 'cm' ), 'm' => array( 'm', 1, 'm' ), 'm²' => array( 'm²', 1, 'sqm' ), 'buc.' => array( 'buc.', 1, 'ct' ) ); }

/** „500 g”, „6 x 330 ml” sau „30 bucăți”: [cat, unitatea]. Gol cand nu se intelege. */
function mro_cantitate_citeste( string $t ): array {
	if ( ! preg_match( '/^\s*(?:(\d+)\s*[x×]\s*)?([\d.,\s]*\d)\s*(kg|kilograme?|g|gr|grame?|ml|mililitri|cl|l|litri|litru|cm|centimetri|m2|m²|mp|m|metri|metru|buc|buc[aă][tț][ai]|buc[aă][tț]i|capsule|comprimate|tablete|plicuri|servețele|servetele)\.?\s*$/iu', $t, $m ) ) { return array(); }
	$u = remove_accents( mb_strtolower( $m[3] ) ); $u = match ( true ) { in_array( $u, array( 'kg', 'g', 'ml', 'cl', 'l', 'cm', 'm' ), true ) => $u, str_starts_with( $u, 'kilo' ) => 'kg', str_starts_with( $u, 'gr' ) => 'g', str_starts_with( $u, 'mil' ) => 'ml', str_starts_with( $u, 'lit' ) => 'l', str_starts_with( $u, 'cent' ) => 'cm', str_starts_with( $u, 'met' ) => 'm', in_array( $m[3], array( 'm²', 'M²' ), true ) || in_array( $u, array( 'm2', 'mp' ), true ) => 'm²', default => 'buc.' };
	$n = mro_numar( $m[2], in_array( $u, array( 'kg', 'l', 'm', 'm²' ), true ) ? ( str_contains( $m[2], ',' ) ? ',' : '.' ) : '' ); /* „1.500 g” e un kilogram si jumatate, la fel „1.500 kg” */ return $n > 0 ? array( $n * max( 1, (int) $m[1] ), $u ) : array();
}
/** Cantitatea produsului: din campul dat sau, implicit, cea la care se socoteste pretul pe unitate (la conserve, masa scursa). */
function mro_cantitate( WC_Product $p, string $camp = '' ): array { return $camp ? mro_cantitate_citeste( mro_camp( $p, $camp ) ) : ( mro_cantitate_citeste( mro_camp( $p, '_mro_scurs' ) ) ?: mro_cantitate_citeste( mro_camp( $p, '_mro_cantitate' ) ) ); }

/**
 * Pretul pe unitate, din cantitate si pret: [lei, unitatea]. Gol cand ar fi acelasi cu pretul (1 kg) sau cand ambalajul are sub 50 g ori ml: acolo legea nu il
 * cere, iar un pret de mii de lei pe litru la o crema de 30 ml mai mult incurca.
 */
function mro_pe_unitate( array $c, float $pret ): array {
	if ( ! $c || $pret <= 0 ) { return array(); } list( $la, $cate ) = mro_unitati()[ $c[1] ]; $n = $c[0] / $cate;
	return abs( $n - 1 ) < 0.0001 || ( in_array( $c[1], array( 'g', 'ml' ), true ) && $c[0] < 50 ) ? array() : array( $pret / $n, $la );
}
function mro_pret_unitate( WC_Product $p ): array { return '' === $p->get_price() ? array() : mro_pe_unitate( mro_cantitate( $p ), (float) wc_get_price_to_display( $p ) ); }
/** „29,80 lei / kg”; la un produs cu variante, de la cel mai mic la cel mai mare. */
function mro_pret_unitate_html( WC_Product $p ): string {
	$x = array(); $pune = function ( array $y ) use ( &$x ) { if ( $y ) { $x[ $y[1] ][] = round( $y[0], 2 ); } };
	if ( $p->is_type( 'variable' ) ) {
		$pr = $p->get_variation_prices( true )['price']; _prime_post_caches( array_keys( $pr ), false ); $m = fn( $id, $k ) => mro_cantitate_citeste( (string) ( get_post_meta( $id, $k, true ) ?: $p->get_meta( $k ) ) );
		foreach ( $pr as $id => $pret ) { $pune( mro_pe_unitate( $m( $id, '_mro_scurs' ) ?: $m( $id, '_mro_cantitate' ), (float) $pret ) ); }
	} elseif ( ! $p->is_type( 'grouped' ) ) { $pune( mro_pret_unitate( $p ) ); }
	if ( 1 !== count( $x ) ) { return ''; } $u = (string) array_key_first( $x ); $x = $x[ $u ]; $bani = fn( float $v ) => wc_price( $v, array( 'decimals' => 2 ) );
	return '<small class="mro-unitate">' . $bani( min( $x ) ) . ( max( $x ) > min( $x ) ? ' – ' . $bani( max( $x ) ) : '' ) . ' / ' . esc_html( $u ) . '</small>';
}

function mro_pret_unitate_porneste(): void {
	static $da = false; if ( $da ) { return; } $da = true;
	add_filter( 'woocommerce_get_price_html', fn( $h, $p ) => mro_vitrina() && str_contains( (string) $h, 'amount' ) ? $h . mro_pret_unitate_html( $p ) : $h, 25, 2 );
	// Variante la acelasi pret, dar cu alta cantitate: pretul pe kilogram difera, deci se arata si la alegerea lor.
	add_filter( 'woocommerce_show_variation_price', fn( $da, $p, $v ) => $da || mro_pret_unitate( $v ), 10, 3 );
	$camp = array( 'label' => 'Cantitatea din ambalaj', 'placeholder' => '500 g', 'desc_tip' => true, 'description' => 'Cu unitatea ei: 500 g, 1,5 kg, 750 ml, 6 x 330 ml, 2 m, 30 buc. Din ea iese prețul pe kilogram, litru sau metru, care apare lângă preț.' );
	add_action( 'woocommerce_product_options_pricing', function () use ( $camp ) {
		global $product_object; $rau = $product_object && '' !== mro_camp( $product_object, '_mro_cantitate' ) && ! mro_cantitate( $product_object, '_mro_cantitate' );
		woocommerce_wp_text_input( array( 'id' => '_mro_cantitate' ) + $camp ); if ( $rau ) { echo '<p class="form-field"><span style="color:#b32d2e">Nu înțeleg cantitatea. Scrie un număr și unitatea: 500 g, 0,75 l.</span></p>'; }
	} );
	add_action( 'woocommerce_variation_options_pricing', fn( $i, $d, $v ) => woocommerce_wp_text_input( array( 'id' => "v_mro_cantitate_$i", 'name' => "v_mro_cantitate[$i]", 'value' => get_post_meta( $v->ID, '_mro_cantitate', true ), 'placeholder' => (string) get_post_meta( $v->post_parent, '_mro_cantitate', true ) ?: '500 g', 'wrapper_class' => 'form-row form-row-first' ) + $camp ), 10, 3 );
	add_action( 'woocommerce_admin_process_product_object', fn( $p ) => isset( $_POST['_mro_cantitate'] ) ? $p->update_meta_data( '_mro_cantitate', mro_cere( '_mro_cantitate' ) ) : null ); // phpcs:ignore
	add_action( 'woocommerce_admin_process_variation_object', fn( $v, $i ) => isset( $_POST['v_mro_cantitate'][ $i ] ) && is_string( $_POST['v_mro_cantitate'][ $i ] ) ? $v->update_meta_data( '_mro_cantitate', wc_clean( wp_unslash( $_POST['v_mro_cantitate'][ $i ] ) ) ) : null, 10, 2 ); // phpcs:ignore
	add_filter( 'mro_csv', fn( $l ) => $l + array( '_mro_cantitate' => array( 'Cantitate netă' ) ) );
	add_filter( 'mro_feed_campuri', function ( $g, $b, $p ) { $c = mro_cantitate( $p ); $u = $c ? mro_unitati()[ $c[1] ] : null; return $u ? $g + array( 'unit_pricing_measure' => rtrim( rtrim( number_format( $c[0], 2, '.', '' ), '0' ), '.' ) . $u[2], 'unit_pricing_base_measure' => '1' . mro_unitati()[ $u[0] ][2] ) : $g; }, 10, 3 );
}
