<?php
defined( 'ABSPATH' ) || exit;
return array(
	'titlu' => 'Cumpărate împreună', 'grup' => 'vanzare', 'descriere' => 'Pe pagina produsului, un set de produse care se adaugă în coș dintr-un clic, cu reducere opțională. Se alege pe produs, în fila Produse legate.',
	'porneste' => function () {
		$ids = fn( $p ) => array_values( array_filter( array_map( 'absint', (array) $p->get_meta( '_mro_impreuna' ) ) ) );
		$bun = fn( $i ) => ( $q = wc_get_product( $i ) ) && 'publish' === $q->get_status() && $q->is_purchasable() && $q->is_in_stock() && ! $q->is_type( array( 'variable', 'grouped', 'external' ) ) && apply_filters( 'mro_adauga_direct', true, $q ) ? $q : null; // „adauga direct”: nu si un produs care cere un text sau o adresa de la client
		add_action( 'mro_zona_produs-jos', function ( $p ) use ( $ids, $bun ) {
			$l = $p && $p->is_in_stock() && $p->is_purchasable() ? array_filter( array_map( $bun, $ids( $p ) ) ) : array();
			if ( $l ) { echo mro_sablon( 'cumparate-impreuna', 'set', array( 'p' => $p, 'l' => $l, 'proc' => (float) $p->get_meta( '_mro_impreuna_proc' ) ) ); } // phpcs:ignore
		}, 10 );
		mro_ajax( 'impreuna', function () use ( $ids, $bun ) {
			$p = wc_get_product( absint( mro_cere( 'produs' ) ) ); if ( ! $p ) { return new WP_Error( 'p', 'Produsul nu mai este disponibil.' ); }
			$v = absint( mro_cere( 'varianta' ) ); $at = array();
			if ( $p->is_type( 'variable' ) ) { $w = wc_get_product( $v ); if ( ! $w || $w->get_parent_id() !== $p->get_id() ) { return new WP_Error( 'v', 'Alege mai întâi varianta produsului.' ); } $at = $w->get_variation_attributes(); }
			$cer = array_intersect( $ids( $p ), array_map( 'absint', explode( ',', mro_cere( 'ids' ) ) ) );
			if ( ! WC()->cart->add_to_cart( $p->get_id(), 1, $v, $at ) ) { return new WP_Error( 's', wp_strip_all_tags( wc_get_notices( 'error' )[0]['notice'] ?? 'Nu am putut adăuga produsul.' ) ); }
			foreach ( $cer as $i ) { if ( $q = $bun( $i ) ) { WC()->cart->add_to_cart( $q->is_type( 'variation' ) ? $q->get_parent_id() : $i, 1, $q->is_type( 'variation' ) ? $i : 0, $q->is_type( 'variation' ) ? $q->get_variation_attributes() : array(), array( 'mro_set' => $p->get_id() ) ); } }
			wc_clear_notices(); return array( 'nr' => WC()->cart->get_cart_contents_count() );
		} );
		// Reducerea ramane cat timp produsul principal e in cos, pentru cel mult atatea bucati cate produse principale sunt.
		add_filter( 'mro_reducere_linie', function ( $r, $x, $c ) {
			if ( empty( $x['mro_set'] ) ) { return $r; }
			$n = 0; foreach ( $c->get_cart() as $y ) { if ( (int) $y['product_id'] === (int) $x['mro_set'] && empty( $y['mro_set'] ) ) { $n += $y['quantity']; } }
			$p = $n >= $x['quantity'] ? wc_get_product( $x['mro_set'] ) : null;
			return $p ? max( $r, (float) $p->get_meta( '_mro_impreuna_proc' ) ) : $r;
		}, 10, 3 );
		add_action( 'woocommerce_product_options_related', function () {
			global $product_object; $s = array_filter( (array) $product_object->get_meta( '_mro_impreuna' ) );
			echo '<div class="options_group"><p class="form-field"><label for="mro_impreuna">Cumpărate împreună</label><select class="wc-product-search" multiple style="width:50%" id="mro_impreuna" name="mro_impreuna[]" data-placeholder="Caută produse simple sau variante" data-action="woocommerce_json_search_products_and_variations">';
			foreach ( $s as $i ) { if ( $q = wc_get_product( $i ) ) { echo '<option value="' . (int) $i . '" selected>' . esc_html( wp_strip_all_tags( $q->get_formatted_name() ) ) . '</option>'; } }
			echo '</select></p>'; woocommerce_wp_text_input( array( 'id' => '_mro_impreuna_proc', 'label' => 'Reducere la set (%)', 'type' => 'number', 'custom_attributes' => array( 'min' => 0, 'max' => 90 ) ) ); echo '</div>';
		} );
		add_action( 'woocommerce_admin_process_product_object', function ( $p ) {
			if ( isset( $_POST['_mro_impreuna_proc'] ) ) { $p->update_meta_data( '_mro_impreuna', array_map( 'absint', (array) ( $_POST['mro_impreuna'] ?? array() ) ) ); $p->update_meta_data( '_mro_impreuna_proc', min( 90, absint( $_POST['_mro_impreuna_proc'] ) ) ); } // phpcs:ignore
		} );
	},
);
