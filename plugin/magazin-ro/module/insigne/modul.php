<?php
defined( 'ABSPATH' ) || exit;
return array(
	'titlu' => 'Insigne pe produse', 'grup' => 'produs', 'descriere' => 'Reducerea în procente, „Nou”, „Ultimele bucăți”, „Cel mai vândut” și un text propriu pe produs. Se calculează din date reale.',
	'setari' => array( 'nou' => array( 'eticheta' => '„Nou” timp de (zile, 0 = fără)', 'tip' => 'numar', 'implicit' => 30 ), 'stoc' => array( 'eticheta' => '„Ultimele bucăți” de la (0 = fără)', 'tip' => 'numar', 'implicit' => 3 ), 'top' => array( 'eticheta' => '„Cel mai vândut” pentru primele (0 = fără)', 'tip' => 'numar', 'implicit' => 3 ) ),
	'porneste' => function () {
		// Procentul porneste de la acelasi pret ca pretul taiat; cu functia „Cel mai mic pret din 30 de zile”, acela e minimul cerut de lege.
		$cat = fn( $intreg, $acum ): int => (float) $intreg > 0 ? max( 0, (int) round( 100 - (float) $acum / (float) $intreg * 100 ) ) : 0;
		$lista = function ( WC_Product $p ) use ( $cat ): array {
			$l = array();
			if ( ! $p->is_in_stock() ) { return array( array( 'epuizat', 'Stoc epuizat' ) ); }
			if ( $p->is_on_sale() ) {
				if ( $p->is_type( 'variable' ) ) { $x = array(); $v = $p->get_variation_prices(); foreach ( $v['regular_price'] as $i => $r ) { $x[] = $cat( $r, $v['price'][ $i ] ); } } else { $x = array( $cat( $p->get_regular_price(), $p->get_price() ) ); }
				$l[] = array( 'reducere', max( $x ) ? ( min( $x ) === max( $x ) ? '' : 'Până la ' ) . '−' . max( $x ) . '%' : 'Reducere' );
			}
			if ( $p->get_meta( '_mro_insigna' ) ) { $l[] = array( 'propriu', $p->get_meta( '_mro_insigna' ) ); }
			$t = (int) mro_set( 'insigne', 'top' );
			if ( $t ) {
				$top = get_transient( 'mro_top' );
				if ( ! is_array( $top ) ) { global $wpdb; $top = array_map( 'intval', $wpdb->get_col( "SELECT product_id FROM {$wpdb->prefix}wc_product_meta_lookup l JOIN {$wpdb->posts} p ON p.ID=l.product_id AND p.post_type='product' AND p.post_status='publish' WHERE l.total_sales>2 ORDER BY l.total_sales DESC LIMIT 20" ) ); set_transient( 'mro_top', $top, 6 * HOUR_IN_SECONDS ); }
				if ( in_array( $p->get_id(), array_slice( $top, 0, $t ), true ) ) { $l[] = array( 'top', 'Cel mai vândut' ); }
			}
			$n = (int) mro_set( 'insigne', 'nou' ); $c = $p->get_date_created();
			if ( $n && $c && $c->getTimestamp() > time() - $n * DAY_IN_SECONDS ) { $l[] = array( 'nou', 'Nou' ); }
			$s = (int) mro_set( 'insigne', 'stoc' );
			if ( $s && $p->managing_stock() && $p->get_stock_quantity() > 0 && $p->get_stock_quantity() <= $s ) { $l[] = array( 'stoc', 1 === (int) $p->get_stock_quantity() ? 'Ultima bucată' : 'Ultimele ' . (int) $p->get_stock_quantity() ); }
			return array_slice( apply_filters( 'mro_insigne', $l, $p ), 0, 2 );
		};
		$html = fn( $p ) => ( $l = $lista( $p ) ) ? '<div class="mro-insigne">' . implode( '', array_map( fn( $x ) => '<span class="mro-insigna mro-insigna--' . esc_attr( $x[0] ) . '">' . esc_html( $x[1] ) . '</span>', $l ) ) . '</div>' : '';
		add_action( 'mro_card', fn( $p ) => print $html( $p ), 1 );
		add_action( 'mro_zona_produs-sus', fn( $p ) => $p ? print $html( $p ) : null );
		add_filter( 'woocommerce_available_variation', function ( $d, $p, $v ) use ( $cat ) { $d['mro_reducere'] = $v->is_on_sale() ? $cat( $v->get_regular_price(), $v->get_price() ) : 0; return $d; }, 10, 3 );
		add_filter( 'woocommerce_sale_flash', '__return_empty_string' );
		add_action( 'woocommerce_product_options_general_product_data', fn() => woocommerce_wp_text_input( array( 'id' => '_mro_insigna', 'label' => 'Insignă proprie', 'placeholder' => 'ex: Ediție limitată' ) ) );
		add_action( 'woocommerce_admin_process_product_object', fn( $p ) => isset( $_POST['_mro_insigna'] ) ? $p->update_meta_data( '_mro_insigna', mb_substr( mro_cere( '_mro_insigna' ), 0, 30 ) ) : null ); // phpcs:ignore
	},
);
