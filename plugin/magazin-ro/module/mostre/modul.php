<?php
/** Variantele se aleg din butoane sau mostre de culoare, nu din liste. Culoarea se pune pe valoarea atributului (Produse > Atribute). */
defined( 'ABSPATH' ) || exit;
require_once __DIR__ . '/catalog.php';
return array(
	'titlu' => 'Mostre de culoare și butoane pentru variante', 'grup' => 'produs', 'descriere' => 'Înlocuiește listele de variante cu butoane și mostre de culoare. Arată culorile și în grila de produse, și în filtru. Cine filtrează după o culoare vede poza variantei cu acea culoare. Varianta epuizată e tăiată cu o linie, dar se poate alege pentru alerta de stoc.',
	'porneste' => function () {
		mro_mostre_catalog();
		// Pana la 100 de variante, pagina stie de la inceput care sunt epuizate (WooCommerce se opreste la 30 si apoi intreaba la fiecare alegere).
		add_filter( 'woocommerce_ajax_variation_threshold', fn( $n ) => max( (int) $n, 100 ) );
		$cul = fn( $t ) => preg_match( '/^#[0-9a-f]{6}$/i', (string) get_term_meta( $t, '_mro_culoare', true ) ) ? get_term_meta( $t, '_mro_culoare', true ) : '';
		add_filter( 'woocommerce_dropdown_variation_attribute_options_html', function ( $h, $a ) use ( $cul ) {
			$p = $a['product']; $n = $a['attribute']; if ( ! $p || ! $a['options'] ) { return $h; }
			$b = '';
			$l = taxonomy_exists( $n ) ? array_map( fn( $t ) => array( $t->slug, $t->name, $cul( $t->term_id ) ), array_filter( wc_get_product_terms( $p->get_id(), $n, array( 'fields' => 'all' ) ), fn( $t ) => in_array( $t->slug, $a['options'], true ) ) ) : array_map( fn( $o ) => array( $o, $o, '' ), $a['options'] );
			foreach ( $l as $x ) { $b .= '<button type="button" role="radio" aria-checked="false" data-val="' . esc_attr( $x[0] ) . '" class="mro-mostra' . ( $x[2] ? ' mro-mostra--culoare' : '' ) . '"' . ( $x[2] ? ' style="--c:' . esc_attr( $x[2] ) . '" title="' . esc_attr( $x[1] ) . '"' : '' ) . '><span>' . esc_html( $x[1] ) . '</span></button>'; }
			return '<div class="mro-mostre" role="radiogroup" aria-label="' . esc_attr( wc_attribute_label( $n ) ) . '">' . $b . '</div><div class="mro-mostre__lista">' . $h . '</div>';
		}, 20, 2 );
		add_action( 'mro_card_pret', function ( $p ) use ( $cul ) {
			if ( ! $p->is_type( 'variable' ) ) { return; }
			foreach ( $p->get_variation_attributes() as $n => $o ) {
				if ( ! taxonomy_exists( $n ) ) { continue; }
				$c = array(); foreach ( wc_get_product_terms( $p->get_id(), $n, array( 'fields' => 'all' ) ) as $t ) { if ( $cul( $t->term_id ) && in_array( $t->slug, $o, true ) ) { $c[] = '<i style="--c:' . esc_attr( $cul( $t->term_id ) ) . '" title="' . esc_attr( $t->name ) . '"></i>'; } }
				if ( $c ) { echo '<span class="mro-puncte" aria-label="' . esc_attr( mro_cate( count( $c ), 'culoare', 'culori' ) ) . '">' . implode( '', array_slice( $c, 0, 6 ) ) . '</span>'; return; } // phpcs:ignore
			}
		} );
		add_action( 'admin_init', function () {
			foreach ( wc_get_attribute_taxonomy_names() as $tx ) {
				add_action( "{$tx}_add_form_fields", fn() => print '<div class="form-field"><label for="mro_culoare">Culoare (opțional)</label><input type="text" name="mro_culoare" id="mro_culoare" placeholder="#1a35a8" pattern="#[0-9a-fA-F]{6}"></div>' );
				add_action( "{$tx}_edit_form_fields", fn( $t ) => print '<tr class="form-field"><th><label for="mro_culoare">Culoare</label></th><td><input type="text" name="mro_culoare" id="mro_culoare" value="' . esc_attr( get_term_meta( $t->term_id, '_mro_culoare', true ) ) . '" placeholder="#1a35a8" pattern="#[0-9a-fA-F]{6}"><p class="description">Cod de culoare. Gol = buton cu text.</p></td></tr>' );
				$s = function ( $id ) { if ( isset( $_POST['mro_culoare'] ) && current_user_can( 'manage_product_terms' ) ) { update_term_meta( $id, '_mro_culoare', sanitize_hex_color( wp_unslash( $_POST['mro_culoare'] ) ) ); } }; // phpcs:ignore
				add_action( "created_$tx", $s ); add_action( "edited_$tx", $s );
			}
		} );
	},
);
