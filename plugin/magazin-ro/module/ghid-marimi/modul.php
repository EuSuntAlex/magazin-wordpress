<?php
defined( 'ABSPATH' ) || exit;
return array(
	'titlu' => 'Ghid de mărimi', 'grup' => 'produs', 'descriere' => 'O pagină aleasă pe categorie se deschide în fereastră, lângă alegerea mărimii.',
	'setari' => array( 'pagina' => array( 'eticheta' => 'Ghid general (pentru toate produsele)', 'tip' => 'pagina', 'implicit' => 0 ), 'text' => array( 'public' => 1, 'eticheta' => 'Textul linkului', 'tip' => 'text', 'implicit' => 'Ghid de mărimi' ) ),
	'porneste' => function () {
		add_action( 'mro_zona_produs-pret', function ( $p ) {
			$id = 0; foreach ( $p ? $p->get_category_ids() : array() as $c ) { $id = $id ?: (int) get_term_meta( $c, '_mro_ghid', true ); }
			$id = $id ?: (int) mro_set( 'ghid-marimi', 'pagina' );
			if ( $id && 'publish' === get_post_status( $id ) ) { echo '<button type="button" class="mro-link" data-mro-ghid="' . (int) $id . '">' . mro_icon( 'rigla' ) . esc_html( mro_set( 'ghid-marimi', 'text' ) ) . '</button>'; } // phpcs:ignore
		}, 40 );
		mro_ajax( 'ghid', function () {
			$p = get_post( absint( mro_cere( 'id' ) ) );
			return $p && 'page' === $p->post_type && 'publish' === $p->post_status && ! $p->post_password ? array( 'html' => '<h2>' . esc_html( get_the_title( $p ) ) . '</h2>' . apply_filters( 'the_content', $p->post_content ) ) : new WP_Error( 'ghid', 'Ghidul nu este disponibil.' );
		}, false );
		add_action( 'product_cat_edit_form_fields', function ( $t ) {
			echo '<tr class="form-field"><th>Ghid de mărimi</th><td>' . wp_dropdown_pages( array( 'name' => 'mro_ghid', 'echo' => 0, 'show_option_none' => 'Ghidul general', 'option_none_value' => 0, 'selected' => (int) get_term_meta( $t->term_id, '_mro_ghid', true ) ) ) . '</td></tr>'; // phpcs:ignore
		} );
		add_action( 'edited_product_cat', fn( $id ) => isset( $_POST['mro_ghid'] ) && current_user_can( 'manage_product_terms' ) ? update_term_meta( $id, '_mro_ghid', absint( $_POST['mro_ghid'] ) ) : null ); // phpcs:ignore
	},
);
