<?php
/** Evenimentele GA4 de e-commerce in dataLayer. De aici, GTM le trimite la GA4, Google Ads, Meta si TikTok, dupa acord. */
defined( 'ABSPATH' ) || exit;
return array(
	'titlu' => 'Evenimente GA4 pentru Tag Manager', 'grup' => 'marketing', 'descriere' => 'Vizualizare produs și listă, adăugare în coș, început de comandă și achiziție, cu valoarea reală. Achiziția se trimite o singură dată și are event_id, ca să nu fie numărată dublu dacă o trimiți și de pe un server; trimiterea de pe server nu e inclusă.',
	'porneste' => function () {
		$art = function ( WC_Product $p, int $q = 1, ?float $pret = null ): array {
			$b = $p->is_type( 'variation' ) ? wc_get_product( $p->get_parent_id() ) : $p; $c = $b ? wc_get_product_terms( $b->get_id(), 'product_cat', array( 'fields' => 'names' ) ) : array();
			return array_filter( array( 'item_id' => (string) $p->get_id(), 'item_group_id' => $p->is_type( 'variation' ) ? (string) $p->get_parent_id() : null, 'item_name' => $b ? $b->get_name() : $p->get_name(), 'item_variant' => $p->is_type( 'variation' ) ? wc_get_formatted_variation( $p, true, false ) : null, 'item_category' => $c[0] ?? null, 'price' => round( $pret ?? (float) wc_get_price_to_display( $p ), 2 ), 'quantity' => $q ), fn( $v ) => null !== $v && '' !== $v );
		};
		$pune = fn( string $e, array $d ) => print '<script>window.dataLayer=window.dataLayer||[];dataLayer.push({ecommerce:null});dataLayer.push(' . wp_json_encode( array( 'event' => $e ) + $d, JSON_HEX_TAG | JSON_UNESCAPED_UNICODE ) . ');</script>';
		add_filter( 'mro_date_js', function ( $d ) use ( $art ) { $p = is_product() ? wc_get_product( get_queried_object_id() ) : null; return $p ? $d + array( 'articol' => $art( $p ), 'moneda' => get_woocommerce_currency() ) : $d + array( 'moneda' => get_woocommerce_currency() ); } );
		add_action( 'wp_footer', function () use ( $art, $pune ) {
			$m = get_woocommerce_currency(); $id = fn() => wp_generate_uuid4();
			if ( is_product() && ( $p = wc_get_product( get_queried_object_id() ) ) ) { $a = $art( $p ); $pune( 'view_item', array( 'ecommerce' => array( 'currency' => $m, 'value' => $a['price'], 'items' => array( $a ) ) ) ); }
			elseif ( is_shop() || is_product_taxonomy() || ( is_search() && 'product' === get_query_var( 'post_type' ) ) ) {
				global $wp_query; $l = array(); foreach ( $wp_query->posts as $i => $x ) { if ( 'product' === $x->post_type && ( $p = wc_get_product( $x ) ) ) { $l[] = $art( $p ) + array( 'index' => $i + 1 ); } }
				if ( $l ) { $pune( 'view_item_list', array( 'ecommerce' => array( 'item_list_name' => wp_strip_all_tags( woocommerce_page_title( false ) ), 'items' => $l ) ) ); }
			} elseif ( is_checkout() && ! is_wc_endpoint_url() && WC()->cart && ! WC()->cart->is_empty() ) {
				$l = array(); foreach ( WC()->cart->get_cart() as $x ) { $l[] = $art( $x['data'], (int) $x['quantity'] ); } $pune( 'begin_checkout', array( 'event_id' => $id(), 'ecommerce' => array( 'currency' => $m, 'value' => round( (float) WC()->cart->get_total( 'edit' ), 2 ), 'items' => $l ) ) );
			} elseif ( is_wc_endpoint_url( 'order-received' ) ) {
				$o = wc_get_order( absint( get_query_var( 'order-received' ) ) );
				if ( ! $o || ! hash_equals( $o->get_order_key(), mro_cere( 'key' ) ) || $o->has_status( array( 'failed', 'cancelled' ) ) || $o->needs_payment() ) { return; } // neplatita inca: se numara cand vine confirmarea
				$l = array(); foreach ( $o->get_items() as $i ) { if ( $p = $i->get_product() ) { $l[] = $art( $p, (int) $i->get_quantity(), $i->get_quantity() ? (float) $o->get_item_total( $i, true ) : 0 ); } }
				$d = array( 'event' => 'purchase', 'event_id' => 'comanda-' . $o->get_id(), 'ecommerce' => array( 'transaction_id' => $o->get_order_number(), 'value' => round( (float) $o->get_total(), 2 ), 'tax' => round( (float) $o->get_total_tax(), 2 ), 'shipping' => round( (float) $o->get_shipping_total(), 2 ), 'currency' => $o->get_currency(), 'coupon' => implode( ',', $o->get_coupon_codes() ), 'items' => $l ) );
				$ec = array( 'sha256_email_address' => hash( 'sha256', strtolower( trim( $o->get_billing_email() ) ) ), 'sha256_phone_number' => hash( 'sha256', preg_replace( '/^0(?=[237]\d{8}$)/', '+40', preg_replace( '/[^+\d]/', '', $o->get_billing_phone() ) ) ) );
				// Achizitia se trimite o singura data, chiar daca pagina se reincarca. Datele de contact criptate pleaca doar cu acord de marketing.
				echo '<script>(function(){var k="mro_achizitie_' . (int) $o->get_id() . '";try{if(localStorage.getItem(k))return;localStorage.setItem(k,1)}catch(e){}window.dataLayer=window.dataLayer||[];var d=' . wp_json_encode( $d, JSON_HEX_TAG | JSON_UNESCAPED_UNICODE ) . ';if(window.mroAles&&mroAles.marketing)d.user_data=' . wp_json_encode( $ec ) . ';dataLayer.push({ecommerce:null});dataLayer.push(d)})();</script>';
			}
		}, 5 );
	},
);
