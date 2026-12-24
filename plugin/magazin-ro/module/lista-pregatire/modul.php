<?php
/** Din lista de comenzi: selectezi comenzile > „Listă de pregătire”. O pagina de tiparit, cate una pe comanda. */
defined( 'ABSPATH' ) || exit;
return array(
	'titlu' => 'Listă de pregătire pentru depozit', 'grup' => 'tehnic', 'descriere' => 'Tipărește comenzile selectate: produse, cantități, SKU, adresă, mesaj de cadou și observații.',
	'porneste' => function () {
		foreach ( array( 'woocommerce_page_wc-orders', 'edit-shop_order' ) as $e ) {
			add_filter( "bulk_actions-$e", fn( $a ) => $a + array( 'mro_pregatire' => 'Listă de pregătire' ) );
			add_filter( "handle_bulk_actions-$e", fn( $u, $a, $ids ) => 'mro_pregatire' === $a ? wp_nonce_url( admin_url( 'admin-post.php?action=mro_pregatire&ids=' . implode( ',', array_map( 'absint', $ids ) ) ), 'mro_pregatire' ) : $u, 10, 3 );
		}
		add_action( 'admin_post_mro_pregatire', function () {
			check_admin_referer( 'mro_pregatire' ); if ( ! current_user_can( 'edit_shop_orders' ) ) { wp_die( 'Nu ai acces.' ); }
			echo '<!doctype html><html lang="ro"><meta charset="utf-8"><title>Listă de pregătire</title><style>body{font:14px/1.45 system-ui,sans-serif;margin:24px}section{page-break-after:always;max-width:760px}table{width:100%;border-collapse:collapse;margin:12px 0}td,th{border-bottom:1px solid #bbb;padding:8px 6px;text-align:left}td:first-child{width:22px}i{display:block;width:16px;height:16px;border:1.5px solid #000}@media print{button{display:none}}</style><button onclick="print()">Tipărește</button>';
			foreach ( array_slice( array_map( 'absint', explode( ',', mro_cere( 'ids' ) ) ), 0, 100 ) as $id ) {
				$o = wc_get_order( $id ); if ( ! $o instanceof WC_Order ) { continue; }
				echo '<section><h1>Comanda ' . esc_html( $o->get_order_number() ) . '</h1><p>' . wp_kses_post( $o->get_formatted_shipping_address() ?: $o->get_formatted_billing_address() ) . '<br>' . esc_html( $o->get_billing_phone() ) . '</p><p>' . esc_html( $o->get_shipping_method() ) . ', ' . esc_html( $o->get_payment_method_title() ) . ', ' . wp_kses_post( $o->get_formatted_order_total() ) . '</p><table><tr><th></th><th>Buc.</th><th>Produs</th><th>SKU</th></tr>';
				foreach ( $o->get_items() as $i ) { $p = $i->get_product(); echo '<tr><td><i></i></td><td><strong>' . (int) $i->get_quantity() . '</strong></td><td>' . esc_html( $i->get_name() ) . '</td><td>' . esc_html( $p ? $p->get_sku() : '' ) . '</td></tr>'; } echo '</table>';
				if ( $o->get_meta( '_mro_cadou' ) ) { echo '<p><strong>Ambalaj cadou.</strong> ' . nl2br( esc_html( $o->get_meta( '_mro_cadou_mesaj' ) ) ) . '</p>'; } if ( $o->get_customer_note() ) { echo '<p><strong>Observații:</strong> ' . esc_html( $o->get_customer_note() ) . '</p>'; } echo '</section>';
			}
			exit;
		} );
	},
);
