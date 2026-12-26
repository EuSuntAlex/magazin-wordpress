<?php
/**
 * Preturile vazute de cumparator, taxele cu TVA si reducerile pe linie de cos.
 */
defined( 'ABSPATH' ) || exit;

/**
 * Suntem in fata cumparatorului (pagini, cos, cererile din pagina)? Doar aici se schimba pretul de la care se anunta o reducere.
 * In panou, in API-ul folosit de alte programe, in sarcinile programate si in WP-CLI raman preturile scrise de magazin, ca nimic sa nu le salveze peste.
 */
function mro_vitrina(): bool {
	return ! empty( $GLOBALS['mro_ca_vitrina'] ) || ( ! is_admin() && ! wp_doing_cron() && ! ( defined( 'WP_CLI' ) && WP_CLI ) && ( ! defined( 'REST_REQUEST' ) || ! REST_REQUEST || WC()->is_store_api_request() ) );
}
/** Ruleaza ceva cu preturile din vitrina, oriunde am fi: istoricul preturilor, fluxul de produse. */
function mro_ca_vitrina( callable $f ) {
	$v = $GLOBALS['mro_ca_vitrina'] ?? false;
	$GLOBALS['mro_ca_vitrina'] = true;
	try {
		return $f();
	} finally {
		$GLOBALS['mro_ca_vitrina'] = $v;
	}
}

/**
 * Imparte o suma cu TVA inclus in net si TVA, la ban: [net, [cota => TVA]]. Net plus TVA da exact suma, deci clientul plateste ce scrie in setari;
 * cu zecimale lungi, cateva taxe adunate ar muta totalul cu un ban.
 */
function mro_imparte_tva( float $suma, array $cote ): array {
	$t = wc_tax_enabled() ? array_map( 'wc_round_tax_total', WC_Tax::calc_inclusive_tax( $suma, $cote ) ) : array();
	return array( round( $suma - array_sum( $t ), wc_get_price_decimals() ), $t );
}
/**
 * „149 lei”, „19,99 lei”: text simplu, fara zecimale cand suma e rotunda. In paginile magazinului apare in moneda aleasa de client; banii unei comenzi si ce
 * pleaca pe email au moneda lor, data aici.
 */
function mro_lei( float $x, string $moneda = '' ): string { return html_entity_decode( wp_strip_all_tags( wc_price( $x, array( 'decimals' => floor( $x ) === $x ? 0 : 2, 'currency' => $moneda ) ) ), ENT_QUOTES, 'UTF-8' ); }
/** Cel mai mic si cel mai mare pret al unui produs, asa cum le vede clientul: [min, max]. Gol cand nu are pret. */
function mro_pret_capete( WC_Product $p ): array {
	$x = array_map( 'floatval', $p->is_type( 'variable' ) ? array( $p->get_variation_price( 'min', true ), $p->get_variation_price( 'max', true ) ) : array_fill( 0, 2, wc_get_price_to_display( $p ) ) ); return $x[1] > 0 ? $x : array();
}

/**
 * Pretul de achizitie sta unde il tine WooCommerce (_cogs_total_value), si cand functia lui de costuri e oprita: pornita mai tarziu, le gaseste. E fara TVA
 * la o firma platitoare, cu TVA la una neplatitoare. Dupa mro_cost_scrie, produsul se salveaza ca de obicei.
 */
function mro_cost_scrie( WC_Product $p, ?float $v ): void {
	if ( \Automattic\WooCommerce\Utilities\FeaturesUtil::feature_is_enabled( 'cost_of_goods_sold' ) ) { $p->set_cogs_value( $v ); return; }
	if ( $v ) { update_post_meta( $p->get_id(), '_cogs_total_value', wc_format_decimal( $v ) ); } else { delete_post_meta( $p->get_id(), '_cogs_total_value' ); }
}
/** Cat costa o bucata, 0 daca nu e scris. Varianta fara pretul ei il are pe al produsului. Citit direct, merge si pentru cine nu are voie sa il vada. */
function mro_cost( WC_Product $p ): float {
	$c = get_post_meta( $p->get_id(), '_cogs_total_value', true ); if ( ! $p->is_type( 'variation' ) ) { return (float) $c; }
	return '' === $c || 'yes' === get_post_meta( $p->get_id(), '_cogs_value_is_additive', true ) ? (float) $c + (float) get_post_meta( $p->get_parent_id(), '_cogs_total_value', true ) : (float) $c;
}
// Urmele de cost de pe randurile comenzii nu se arata, nici dupa ce opresti functia care le-a scris.
add_filter( 'woocommerce_hidden_order_itemmeta', fn( $l ) => array_merge( $l, array( '_mro_cost', '_cogs_value' ) ) );
/** Imparte o suma in bani dupa ponderi, fara sa piarda niciun ban: [cheie => pondere] devine [cheie => bani]. */
function mro_imparte( int $suma, array $ponderi ): array {
	$t = array_sum( $ponderi ); $r = array(); $a = 0; $dat = 0; if ( ! $t ) { return $r; }
	foreach ( $ponderi as $k => $v ) { $a += $v; $x = (int) round( $suma * $a / $t ); $r[ $k ] = $x - $dat; $dat = $x; }
	return $r;
}
/**
 * Adauga o taxa la comanda (ramburs, ambalaj). Suma e cea platita de client; TVA-ul din ea merge pe cota produselor din cos,
 * ca la transport: cota standard daca e macar un produs la cota standard, altfel cea redusa.
 */
function mro_taxa( WC_Cart $c, string $nume, float $suma ): void {
	$clase = wc_tax_enabled() ? $c->get_cart_item_tax_classes() : array();
	$clasa = in_array( '', $clase, true ) ? '' : (string) reset( $clase );
	list( $net, $tva ) = mro_imparte_tva( $suma, $clase ? WC_Tax::get_rates( $clasa, $c->get_customer() ) : array() );
	$c->fees_api()->add_fee( array( 'name' => $nume, 'amount' => $net, 'taxable' => (bool) $clase, 'tax_class' => $clasa, 'mro_tva' => $tva ) );
}
add_filter( 'woocommerce_cart_totals_get_fees_from_cart_taxes', fn( $t, $f ) => $t && isset( $f->object->mro_tva ) ? wc_add_number_precision_deep( $f->object->mro_tva ) : $t, 10, 2 );

/**
 * Pretul unei linii din cos, altul decat al produsului: „plus” e un adaos (textul gravat) care nu se reduce odata cu produsul, „fix” e un pret convenit, pe
 * care nu il mai schimba nicio reducere. Se tine pe obiectul din linia aceea, deci restul magazinului vede tot pretul produsului.
 */
function mro_pret_linie( WC_Product $p, ?array $x = null ): array { static $l = null; $l ??= new WeakMap(); if ( null !== $x ) { $l[ $p ] = $x + ( $l[ $p ] ?? array() ); } return $l[ $p ] ?? array(); }
foreach ( array( 'woocommerce_product_get_price', 'woocommerce_product_variation_get_price' ) as $h ) { add_filter( $h, function ( $v, $p ) { $x = mro_pret_linie( $p ); return $x ? (string) ( ( $x['fix'] ?? (float) $v ) + ( $x['plus'] ?? 0 ) ) : $v; }, 99, 2 ); }

/**
 * Reduceri pe linie de cos. Modulele raspund cu un procent la filtrul mro_reducere_linie; se aplica cel mai mare, nu se aduna.
 * Pretul de pornire se retine separat, ca recalcularea cosului sa nu aplice reducerea de doua ori.
 */
add_action( 'woocommerce_before_calculate_totals', function ( $cos ) {
	static $baza = null, $redus = null;
	$baza  = $baza ?? new WeakMap();
	$redus = $redus ?? new WeakMap();
	if ( ! has_filter( 'mro_reducere_linie' ) ) {
		return;
	}
	foreach ( $cos->get_cart() as $k => $x ) {
		$p = $x['data'];
		if ( ! isset( $baza[ $p ] ) ) {
			$baza[ $p ] = (float) $p->get_price( 'edit' ) ?: (float) $p->get_price();
		}
		$proc = min( 95, max( 0, (float) apply_filters( 'mro_reducere_linie', 0, $x, $cos ) ) );
		if ( $proc > 0 ) {
			$p->set_price( round( $baza[ $p ] * ( 1 - $proc / 100 ), wc_get_price_decimals() ) );
			$redus[ $p ] = true;
		} elseif ( isset( $redus[ $p ] ) ) {
			$p->set_price( $baza[ $p ] );
			unset( $redus[ $p ] );
		}
	}
}, 20 );
