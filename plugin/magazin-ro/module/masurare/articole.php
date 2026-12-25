<?php
/** Ce pleaca spre Google Analytics despre produse, cos si comenzi. Aceleasi campuri in browser si de pe server, ca vanzarea si banii dati inapoi sa se potriveasca. */
defined( 'ABSPATH' ) || exit;
if ( function_exists( 'mro_ga_articol' ) ) { return; }

function mro_ga_articol( WC_Product $p, int $q = 1, ?float $pret = null ): array {
	$b = $p->is_type( 'variation' ) ? wc_get_product( $p->get_parent_id() ) : $p; $c = $b ? wc_get_product_terms( $b->get_id(), 'product_cat', array( 'fields' => 'names' ) ) : array();
	return array_filter( array( 'item_id' => (string) $p->get_id(), 'item_group_id' => $p->is_type( 'variation' ) ? (string) $p->get_parent_id() : null, 'item_name' => $b ? $b->get_name() : $p->get_name(), 'item_variant' => $p->is_type( 'variation' ) ? wc_get_formatted_variation( $p, true, false ) : null, 'item_category' => $c[0] ?? null, 'price' => round( $pret ?? (float) wc_get_price_to_display( $p ), 2 ), 'quantity' => $q ), fn( $v ) => null !== $v && '' !== $v );
}
/** Produsele unei comenzi. $buc: doar randurile acestea, cu cate bucati; null inseamna toate. */
function mro_ga_articole( WC_Order $o, ?array $buc = null ): array {
	$l = array(); foreach ( $o->get_items() as $k => $i ) { $q = null === $buc ? (int) $i->get_quantity() : (int) ( $buc[ $k ] ?? 0 ); if ( ( $q || null === $buc ) && ( $p = $i->get_product() ) ) { $l[] = mro_ga_articol( $p, $q, $i->get_quantity() ? (float) $o->get_item_total( $i, true ) : 0 ); } } return $l;
}
/** Cosul din pagina de comanda, plus numele livrarilor si ale platilor din care poate alege clientul: [id => nume]. */
function mro_ga_casa(): array {
	$c = WC()->cart; $l = $liv = array(); foreach ( $c->get_cart() as $x ) { $l[] = mro_ga_articol( $x['data'], (int) $x['quantity'] ); } $curat = fn( $t ) => trim( html_entity_decode( wp_strip_all_tags( (string) $t ), ENT_QUOTES, 'UTF-8' ) );
	foreach ( WC()->shipping()->get_packages() as $p ) { foreach ( $p['rates'] ?? array() as $r ) { $liv[ $r->get_id() ] = $curat( $r->get_label() ); } }
	return array( 'ecommerce' => array_filter( array( 'currency' => get_woocommerce_currency(), 'value' => round( (float) $c->get_total( 'edit' ), 2 ), 'coupon' => implode( ',', $c->get_applied_coupons() ) ), fn( $v ) => '' !== $v ) + array( 'items' => $l ), 'livrari' => (object) $liv, 'plati' => (object) array_map( fn( $g ) => $curat( $g->get_title() ), WC()->payment_gateways()->get_available_payment_gateways() ) );
}
/** Se reia la fiecare schimbare din comanda, ca valoarea sa fie cea de acum. */
function mro_ga_casa_html(): string { return '<script type="application/json" id="mro-casa">' . wp_json_encode( mro_ga_casa(), JSON_HEX_TAG | JSON_UNESCAPED_UNICODE ) . '</script>'; }
