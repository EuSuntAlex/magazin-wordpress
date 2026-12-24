<?php
defined( 'ABSPATH' ) || exit;
return array(
	'titlu' => 'Cerere de ofertă', 'grup' => 'vanzare', 'implicit' => false, 'descriere' => 'Pentru B2B sau produse la comandă: în loc de coș apare „Cere ofertă”. Se aplică la tot magazinul, la produsele fără preț sau doar la cele bifate.',
	'setari' => array( 'unde' => array( 'eticheta' => 'Pentru', 'tip' => 'alege', 'optiuni' => array( 'fara_pret' => 'Produsele fără preț și cele bifate', 'toate' => 'Toate produsele (ascunde și prețurile)' ), 'implicit' => 'fara_pret' ) ),
	'lista' => array( 'titlu' => 'Cereri de ofertă', 'tabel' => 'oferte', 'coloane' => array( 'produs' => 'Produs', 'cantitate' => 'Cantitate', 'nume' => 'Nume', 'email' => 'Email', 'telefon' => 'Telefon', 'mesaj' => 'Mesaj', 'creat' => 'Data' ) ),
	'activare' => fn() => mro_tabel( 'oferte', "id bigint unsigned NOT NULL AUTO_INCREMENT,\nprodus bigint unsigned NOT NULL,\ncantitate int unsigned NOT NULL DEFAULT 1,\nnume varchar(100) NOT NULL,\nemail varchar(190) NOT NULL,\ntelefon varchar(40) NOT NULL DEFAULT '',\nmesaj text NOT NULL,\ncreat datetime NOT NULL,\nPRIMARY KEY  (id)" ),
	'porneste' => function () {
		$da = function ( $p ): bool { if ( 'toate' === mro_set( 'cerere-oferta', 'unde' ) ) { return true; } $x = $p->is_type( 'variation' ) ? wc_get_product( $p->get_parent_id() ) : $p; return $x && ( 'yes' === $x->get_meta( '_mro_oferta' ) || ( '' === $x->get_price() && ! $x->is_type( array( 'variable', 'grouped' ) ) ) ); };
		add_filter( 'woocommerce_is_purchasable', fn( $v, $p ) => $da( $p ) ? false : $v, 20, 2 ); add_filter( 'woocommerce_variation_is_purchasable', fn( $v, $p ) => $da( $p ) ? false : $v, 20, 2 );
		add_filter( 'woocommerce_get_price_html', fn( $h, $p ) => $da( $p ) ? '<span class="mro-la-cerere">Preț la cerere</span>' : $h, 20, 2 );
		add_filter( 'woocommerce_product_add_to_cart_text', fn( $t, $p ) => $da( $p ) ? 'Cere ofertă' : $t, 30, 2 );
		add_action( 'mro_zona_produs-cos', fn( $p ) => $p && $da( $p ) ? print mro_sablon( 'cerere-oferta', 'formular', array( 'p' => $p ) ) : null, 1 );
		mro_ajax( 'oferta', function () {
			global $wpdb; $p = wc_get_product( absint( mro_cere( 'produs' ) ) ); $e = sanitize_email( mro_cere( 'email' ) );
			if ( mro_cere( 'site_web' ) ) { return array( 'mesaj' => 'Mulțumim!' ); }
			if ( ! $p || ! mro_cere( 'nume' ) || ! is_email( $e ) ) { return new WP_Error( 'camp', 'Completează numele și emailul.' ); }
			if ( mro_prea_des( 'oferta', 8, HOUR_IN_SECONDS ) ) { return new WP_Error( 'des', 'Prea multe cereri. Încearcă peste o oră.' ); }
			$d = array( 'produs' => $p->get_id(), 'cantitate' => max( 1, absint( mro_cere( 'cantitate' ) ) ), 'nume' => mb_substr( mro_cere( 'nume' ), 0, 100 ), 'email' => $e, 'telefon' => mb_substr( mro_cere( 'telefon' ), 0, 40 ), 'mesaj' => mb_substr( sanitize_textarea_field( wp_unslash( $_POST['mesaj'] ?? '' ) ), 0, 2000 ), 'creat' => current_time( 'mysql', true ) ); // phpcs:ignore
			$wpdb->insert( $wpdb->prefix . 'mro_oferte', $d );
			mro_email( get_option( 'admin_email' ), 'Cerere de ofertă: ' . $p->get_name(), 'Cerere de ofertă', '<p><strong>' . esc_html( $p->get_name() ) . '</strong> × ' . (int) $d['cantitate'] . '</p><p>' . esc_html( $d['nume'] ) . '<br>' . esc_html( $e ) . '<br>' . esc_html( $d['telefon'] ) . '</p><p>' . nl2br( esc_html( $d['mesaj'] ) ) . '</p>', array( 'Reply-To: ' . $e ) );
			return array( 'mesaj' => 'Am primit cererea. Îți trimitem oferta pe email.' );
		} );
		add_action( 'woocommerce_product_options_general_product_data', fn() => woocommerce_wp_checkbox( array( 'id' => '_mro_oferta', 'label' => 'Doar cu cerere de ofertă' ) ) );
		add_action( 'woocommerce_admin_process_product_object', fn( $p ) => isset( $_POST['product-type'] ) ? $p->update_meta_data( '_mro_oferta', isset( $_POST['_mro_oferta'] ) ? 'yes' : '' ) : null ); // phpcs:ignore
	},
);
