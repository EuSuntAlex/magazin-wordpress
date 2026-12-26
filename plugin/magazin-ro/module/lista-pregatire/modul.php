<?php
/** Din lista de comenzi: selectezi comenzile > „Listă de pregătire” (o pagina de tiparit pe comanda) sau „Listă de cules” (o singura lista, cu totalul pe produse). */
defined( 'ABSPATH' ) || exit;
if ( ! function_exists( 'mro_de_cules' ) ) {
	/** Ce scrie pe un rand in afara de nume: textul gravat, atributele care nu incap in el. Fara HTML. */
	function mro_pregatire_text( WC_Order_Item $i ): string { $l = array(); foreach ( $i->get_formatted_meta_data( '_', false ) as $m ) { $l[] = trim( html_entity_decode( wp_strip_all_tags( $m->display_key ), ENT_QUOTES, 'UTF-8' ) . ': ' . trim( preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( str_replace( '<br', ' <br', $m->display_value ) ), ENT_QUOTES, 'UTF-8' ) ) ) ); } return implode( ', ', $l ); }
	/** Randul de pe foaia de pregatire; poza trimisa de client se tipareste si ea. */
	function mro_pregatire_rand( WC_Order_Item_Product $i ): string {
		$p = $i->get_product(); $m = ''; foreach ( $i->get_formatted_meta_data( '_', false ) as $x ) { $m .= '<br>' . esc_html( wp_strip_all_tags( $x->display_key ) ) . ': <strong>' . wp_kses( $x->display_value, array( 'br' => array(), 'img' => array( 'src' => true, 'alt' => true, 'width' => true, 'height' => true ) ) ) . '</strong>'; }
		return '<tr><td><i></i></td><td><strong>' . (int) $i->get_quantity() . '</strong></td><td>' . esc_html( $i->get_name() ) . $m . '</td><td>' . esc_html( $p ? $p->get_sku() : '' ) . '</td></tr>';
	}
	/** Totalul pe produse din mai multe comenzi: [nume, sku, bucati, [comanda => bucati]], in ordinea codului. Ce s-a dat inapoi nu se mai culege. */
	function mro_de_cules( array $comenzi ): array {
		$r = array();
		foreach ( $comenzi as $o ) {
			foreach ( $o->get_items() as $id => $i ) {
				$p = $i->get_product(); $q = (int) $i->get_quantity() + (int) $o->get_qty_refunded_for_item( $id ); if ( $q <= 0 || $p && $p->is_virtual() ) { continue; }
				$pers = function_exists( 'mro_pers_pe_rand' ) && mro_pers_pe_rand( $i ) ? mro_pregatire_text( $i ) : ''; // cele personalizate se fac una cate una, deci nu se aduna cu celelalte
				$k = ( $p ? 'p' . $p->get_id() : 'n' . $i->get_name() ) . ( $pers ? '|' . md5( $pers ) : '' ); $r[ $k ] ??= array( $i->get_name() . ( $pers ? ' (' . $pers . ')' : '' ), $p ? $p->get_sku() : '', 0, array() );
				$r[ $k ][2] += $q; $n = $o->get_order_number(); $r[ $k ][3][ $n ] = ( $r[ $k ][3][ $n ] ?? 0 ) + $q;
			}
		}
		foreach ( $r as $k => $x ) { uksort( $r[ $k ][3], fn( $a, $b ) => strnatcasecmp( (string) $a, (string) $b ) ); } uasort( $r, fn( $a, $b ) => strnatcasecmp( $a[1] ?: $a[0], $b[1] ?: $b[0] ) ); return $r;
	}
}
return array(
	'titlu' => 'Liste pentru depozit', 'grup' => 'tehnic', 'descriere' => 'Din comenzile selectate: „Listă de cules”, cu totalul pe produse, și „Listă de pregătire”, câte o pagină pe comandă, cu adresa, mesajul de cadou și observațiile.',
	'porneste' => function () {
		foreach ( array( 'woocommerce_page_wc-orders', 'edit-shop_order' ) as $e ) {
			add_filter( "bulk_actions-$e", fn( $a ) => $a + array( 'mro_cules' => 'Listă de cules (total pe produse)', 'mro_pregatire' => 'Listă de pregătire (pe comenzi)' ) );
			add_filter( "handle_bulk_actions-$e", fn( $u, $a, $ids ) => in_array( $a, array( 'mro_pregatire', 'mro_cules' ), true ) ? add_query_arg( array( 'action' => 'mro_pregatire', 'fel' => $a, 'ids' => implode( ',', array_map( 'absint', $ids ) ), '_wpnonce' => wp_create_nonce( 'mro_pregatire' ) ), admin_url( 'admin-post.php' ) ) : $u, 10, 3 );
		}
		add_action( 'admin_post_mro_pregatire', function () {
			check_admin_referer( 'mro_pregatire' ); if ( ! current_user_can( 'edit_shop_orders' ) ) { wp_die( 'Nu ai acces.' ); }
			echo '<!doctype html><html lang="ro"><meta charset="utf-8"><title>' . ( 'mro_cules' === mro_cere( 'fel' ) ? 'Listă de cules' : 'Listă de pregătire' ) . '</title><style>body{font:14px/1.45 system-ui,sans-serif;margin:24px}section{page-break-after:always;max-width:760px}table{width:100%;border-collapse:collapse;margin:12px 0}td,th{border-bottom:1px solid #bbb;padding:8px 6px;text-align:left}td:first-child{width:22px}i{display:block;width:16px;height:16px;border:1.5px solid #000}@media print{button{display:none}}</style><button onclick="print()">Tipărește</button>';
			$comenzi = array_filter( array_map( 'wc_get_order', array_slice( array_filter( array_map( 'absint', explode( ',', mro_cere( 'ids' ) ) ) ), 0, 200 ) ), fn( $o ) => $o instanceof WC_Order );
			if ( 'mro_cules' === mro_cere( 'fel' ) ) {
				$l = mro_de_cules( $comenzi );
				echo '<section><h1>De cules</h1><p>' . esc_html( mro_cate( count( $comenzi ), 'comandă', 'comenzi' ) . ', ' . mro_cate( array_sum( array_column( $l, 2 ) ), 'bucată', 'bucăți' ) . ', ' . wp_date( 'j F Y, H:i' ) ) . '</p><table><tr><th></th><th>Buc.</th><th>Produs</th><th>SKU</th><th>Comenzi</th></tr>';
				foreach ( $l as $x ) { $c = array(); foreach ( $x[3] as $n => $q ) { $c[] = $n . ( $q > 1 ? " ($q)" : '' ); } echo '<tr><td><i></i></td><td><strong>' . (int) $x[2] . '</strong></td><td>' . esc_html( $x[0] ) . '</td><td>' . esc_html( $x[1] ) . '</td><td>' . esc_html( implode( ', ', $c ) ) . '</td></tr>'; }
				echo '</table></section>'; exit;
			}
			foreach ( $comenzi as $o ) {
				echo '<section><h1>Comanda ' . esc_html( $o->get_order_number() ) . '</h1><p>' . wp_kses_post( $o->get_formatted_shipping_address() ?: $o->get_formatted_billing_address() ) . '<br>' . esc_html( $o->get_billing_phone() ) . '</p><p>' . esc_html( $o->get_shipping_method() ) . ', ' . esc_html( $o->get_payment_method_title() ) . ', ' . wp_kses_post( $o->get_formatted_order_total() ) . '</p><table><tr><th></th><th>Buc.</th><th>Produs</th><th>SKU</th></tr>';
				foreach ( $o->get_items() as $i ) { echo mro_pregatire_rand( $i ); } echo '</table>'; // phpcs:ignore
				if ( $o->get_meta( '_mro_cadou' ) ) { echo '<p><strong>Ambalaj cadou.</strong> ' . nl2br( esc_html( $o->get_meta( '_mro_cadou_mesaj' ) ) ) . '</p>'; } if ( $o->get_customer_note() ) { echo '<p><strong>Observații:</strong> ' . esc_html( $o->get_customer_note() ) . '</p>'; } foreach ( apply_filters( 'mro_pregatire_note', array(), $o ) as $x ) { echo '<p><strong>' . esc_html( $x ) . '</strong></p>'; } echo '</section>';
			}
			exit;
		} );
	},
);
