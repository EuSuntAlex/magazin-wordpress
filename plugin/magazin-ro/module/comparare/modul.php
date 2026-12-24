<?php
defined( 'ABSPATH' ) || exit;
return array(
	'titlu' => 'Comparare produse', 'grup' => 'produs', 'descriere' => 'Până la 4 produse alăturate: preț, stoc, dimensiuni și toate atributele.',
	'porneste' => function () {
		add_action( 'mro_zona_produs-cos', function ( $p ) {
			echo $p ? '<div class="mro-actiuni"><button type="button" class="mro-link" data-mro-compara="' . (int) $p->get_id() . '" aria-pressed="false">' . mro_icon( 'balanta' ) . '<span>Compară</span></button></div>' : ''; // phpcs:ignore
		}, 11 );
		add_action( 'wp_footer', fn() => print '<div class="mro-compara-bara" hidden><button type="button" class="mro-buton" data-mro-compara-vezi>Compară <span></span></button><button type="button" class="mro-link" data-mro-compara-gol>Golește</button></div>' );
		mro_ajax( 'compara', function () {
			$l = array_filter( array_map( 'wc_get_product', array_slice( array_map( 'absint', explode( ',', mro_cere( 'ids' ) ) ), 0, 4 ) ), fn( $p ) => $p && 'publish' === $p->get_status() );
			if ( ! $l ) { return new WP_Error( 'gol', 'Alege cel puțin un produs.' ); }
			$r = array( 'Preț' => array(), 'Disponibilitate' => array(), 'Dimensiuni' => array(), 'Greutate' => array() ); $at = array();
			foreach ( $l as $i => $p ) {
				$r['Preț'][ $i ] = $p->get_price_html(); $r['Disponibilitate'][ $i ] = $p->is_in_stock() ? 'În stoc' : 'Stoc epuizat';
				$r['Dimensiuni'][ $i ] = $p->has_dimensions() ? wc_format_dimensions( $p->get_dimensions( false ) ) : ''; $r['Greutate'][ $i ] = $p->has_weight() ? wc_format_weight( $p->get_weight() ) : '';
				foreach ( $p->get_attributes() as $a ) { if ( $a instanceof WC_Product_Attribute && $a->get_visible() ) { $at[ wc_attribute_label( $a->get_name() ) ][ $i ] = esc_html( $a->is_taxonomy() ? implode( ', ', wc_get_product_terms( $p->get_id(), $a->get_name(), array( 'fields' => 'names' ) ) ) : implode( ', ', $a->get_options() ) ); } }
			}
			$h = '<h2>Compară produse</h2><div class="mro-tabel-derulare"><table class="mro-tabel mro-compara"><thead><tr><td></td>';
			foreach ( $l as $p ) { $h .= '<th scope="col"><a href="' . esc_url( $p->get_permalink() ) . '">' . $p->get_image( 'woocommerce_thumbnail' ) . esc_html( $p->get_name() ) . '</a></th>'; }
			$h .= '</tr></thead><tbody>';
			foreach ( $r + $at as $e => $v ) { if ( ! array_filter( $v ) ) { continue; } $h .= '<tr><th scope="row">' . esc_html( $e ) . '</th>'; foreach ( array_keys( $l ) as $i ) { $h .= '<td>' . ( ( $v[ $i ] ?? '' ) ?: '–' ) . '</td>'; } $h .= '</tr>'; }
			return array( 'html' => $h . '</tbody></table></div>' );
		}, false );
	},
);
