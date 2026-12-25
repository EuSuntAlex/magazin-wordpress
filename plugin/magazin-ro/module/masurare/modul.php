<?php
/** Evenimentele GA4 de e-commerce in dataLayer. De aici, GTM le trimite la GA4 si Google Ads, dupa acord. Meta si TikTok au functia lor, „meta-tiktok”. */
defined( 'ABSPATH' ) || exit;
require_once __DIR__ . '/articole.php'; require_once __DIR__ . '/inapoi.php';
return array(
	'titlu' => 'Evenimente GA4 pentru Tag Manager', 'grup' => 'marketing', 'descriere' => 'Vizualizare produs și listă, adăugare în coș, început de comandă, livrarea și plata alese, achiziție cu valoarea reală. Achiziția se trimite o singură dată. Cu un cod GA4 și cheia lui, vânzările anulate, refuzate sau rambursate se scad singure din rapoarte.',
	'setari' => array(
		'ga4'    => array( 'eticheta' => 'Codul GA4, pentru vânzările întoarse', 'tip' => 'text', 'implicit' => '', 'ajutor' => 'De forma G-XXXXXXXXXX, același ca în Tag Manager. Fără el, o comandă refuzată rămâne vânzare în Google Analytics.' ),
		'secret' => array( 'eticheta' => 'Cheia lui secretă', 'tip' => 'parola', 'implicit' => '', 'ajutor' => 'În Google Analytics: Administrator > Fluxuri de date > magazinul tău. Acolo faci o cheie secretă API pentru Measurement Protocol (Protocolul de măsurare).' ),
	),
	'porneste' => function () {
		$pune = fn( string $e, array $d ) => print '<script>window.dataLayer=window.dataLayer||[];dataLayer.push({ecommerce:null});dataLayer.push(' . wp_json_encode( array( 'event' => $e ) + $d, JSON_HEX_TAG | JSON_UNESCAPED_UNICODE ) . ');</script>';
		add_filter( 'mro_date_js', function ( $d ) { $p = is_product() ? wc_get_product( get_queried_object_id() ) : null; return $d + ( $p ? array( 'articol' => mro_ga_articol( $p ) ) : array() ) + array( 'moneda' => get_woocommerce_currency() ); } );
		add_filter( 'woocommerce_update_order_review_fragments', fn( $f ) => WC()->cart->is_empty() ? $f : $f + array( '#mro-casa' => mro_ga_casa_html() ) );
		add_action( 'wp_footer', function () use ( $pune ) {
			$m = get_woocommerce_currency();
			if ( is_product() && ( $p = wc_get_product( get_queried_object_id() ) ) ) { $a = mro_ga_articol( $p ); $pune( 'view_item', array( 'ecommerce' => array( 'currency' => $m, 'value' => $a['price'], 'items' => array( $a ) ) ) ); }
			elseif ( is_shop() || is_product_taxonomy() || ( is_search() && 'product' === get_query_var( 'post_type' ) ) ) {
				global $wp_query; $l = array(); foreach ( $wp_query->posts as $i => $x ) { if ( 'product' === $x->post_type && ( $p = wc_get_product( $x ) ) ) { $l[] = mro_ga_articol( $p ) + array( 'index' => $i + 1 ); } }
				if ( $l ) { $pune( 'view_item_list', array( 'ecommerce' => array( 'item_list_name' => wp_strip_all_tags( woocommerce_page_title( false ) ), 'items' => $l ) ) ); }
			} elseif ( is_checkout() && ! is_wc_endpoint_url() && WC()->cart && ! WC()->cart->is_empty() ) {
				$pune( 'begin_checkout', array( 'event_id' => wp_generate_uuid4(), 'ecommerce' => mro_ga_casa()['ecommerce'] ) ); echo mro_ga_casa_html(); // phpcs:ignore
			} elseif ( is_wc_endpoint_url( 'order-received' ) ) {
				$o = wc_get_order( absint( get_query_var( 'order-received' ) ) );
				if ( ! $o || ! hash_equals( $o->get_order_key(), mro_cere( 'key' ) ) || ! mro_vanzare_confirmata( $o ) ) { return; } // neplatita inca: se numara cand vine confirmarea
				if ( mro_ga_cont() && ! $o->get_meta( '_mro_ga' ) && mro_acord( 'statistica' ) && mro_ga_vizitator() ) { $o->update_meta_data( '_mro_ga', mro_ga_vizitator() ); $o->save(); }
				$d = array( 'event' => 'purchase', 'event_id' => 'comanda-' . $o->get_id(), 'ecommerce' => array( 'transaction_id' => $o->get_order_number(), 'value' => round( (float) $o->get_total(), 2 ), 'tax' => round( (float) $o->get_total_tax(), 2 ), 'shipping' => round( (float) $o->get_shipping_total(), 2 ), 'currency' => $o->get_currency(), 'coupon' => implode( ',', $o->get_coupon_codes() ), 'items' => mro_ga_articole( $o ) ) );
				$ec = array( 'sha256_email_address' => hash( 'sha256', strtolower( trim( $o->get_billing_email() ) ) ), 'sha256_phone_number' => hash( 'sha256', preg_replace( '/^0(?=[237]\d{8}$)/', '+40', preg_replace( '/[^+\d]/', '', $o->get_billing_phone() ) ) ) );
				// Achizitia se trimite o singura data, chiar daca pagina se reincarca; fara acord nu a plecat inca, deci nu se bifeaza. Datele de contact criptate pleaca doar cu acord de marketing.
				echo '<script>(function(){var k="mro_achizitie_' . (int) $o->get_id() . '",a=window.mroAles||{},gata=function(){try{localStorage.setItem(k,1)}catch(e){}};try{if(localStorage.getItem(k))return}catch(e){}if(!window.mroAcord||a.statistica||a.marketing)gata();else document.addEventListener("mro:acord",gata);window.dataLayer=window.dataLayer||[];var d=' . wp_json_encode( $d, JSON_HEX_TAG | JSON_UNESCAPED_UNICODE ) . ';if(a.marketing)d.user_data=' . wp_json_encode( $ec ) . ';dataLayer.push({ecommerce:null});dataLayer.push(d)})();</script>';
			}
		}, 5 );
		// Google raspunde cu bine si la un cod gresit, deci aici e singurul loc unde se vede.
		add_filter( 'mro_verificare', function ( $r ) {
			list( $c, $s ) = mro_ga_scris(); $are = '' !== (string) mro_set( 'masurare', 'secret' ); if ( ! $c && ! $are ) { return $r; }
			$r[] = mro_rand( 'Vânzările întoarse, în Google Analytics', array( mro_ga_cod_bun( $c ) ? '' : ( $c ? "Codul GA4 „{$c}” nu e bun: trebuie să înceapă cu G-." : 'Lipsește codul GA4, de forma G-XXXXXXXXXX.' ), $s ? '' : ( $are ? 'Cheia salvată nu se mai poate citi. Scrie-o din nou.' : 'Lipsește cheia lui secretă.' ) ), 'Se scad singure din rapoarte.', 'lansare', 'admin.php?page=magazin-ro#modul-masurare' ); return $r;
		} );
		// Vanzarile intoarse.
		add_action( 'mro_ga_inapoi', 'mro_ga_inapoi', 10, 2 ); add_action( 'woocommerce_order_refunded', 'mro_ga_programeaza' );
		foreach ( array( 'cancelled', 'refuzata', 'returnata' ) as $s ) { add_action( "woocommerce_order_status_$s", 'mro_ga_programeaza' ); }
		add_filter( 'woocommerce_privacy_remove_order_personal_data_meta', fn( $l ) => $l + array( '_mro_ga' => 'text' ) ); add_filter( 'woocommerce_privacy_remove_order_personal_data_meta_value', fn( $v, $k ) => '_mro_ga' === $k ? '' : $v, 10, 2 );
	},
);
