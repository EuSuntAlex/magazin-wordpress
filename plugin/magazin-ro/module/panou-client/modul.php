<?php
/** Administrarea vazuta de client: meniu scurt, sigla magazinului la autentificare, prima pagina cu ce are de facut. */
defined( 'ABSPATH' ) || exit;
return array(
	'titlu' => 'Administrare simplificată', 'grup' => 'tehnic', 'descriere' => 'Pentru rolurile „Administrator magazin” și „Angajat”: meniu scurt, fără reclame și notificări de la pluginuri, și lista „De făcut azi” pe prima pagină. Pagina de autentificare poartă sigla magazinului.',
	'setari' => array( 'suport' => array( 'eticheta' => 'Contact pentru suport', 'tip' => 'text', 'implicit' => '', 'ajutor' => 'Apare în subsolul administrării, de exemplu suport@firma-ta.ro' ) ),
	'porneste' => function () {
		$c = fn() => current_user_can( 'edit_shop_orders' ) && ! current_user_can( 'manage_options' );
		add_action( 'admin_menu', function () use ( $c ) {
			if ( ! $c() ) { return; }
			foreach ( array( 'edit-comments.php', 'tools.php', 'woocommerce-marketing' ) as $m ) { remove_menu_page( $m ); }
			// „wc-addons” e un rand fara text, lasat de WooCommerce dupa ce a mutat extensiile.
			foreach ( array( 'wc-admin&path=/extensions', 'wc-addons' ) as $m ) { remove_submenu_page( 'woocommerce', $m ); }
		}, 999 );
		// Cupoanele stau la WooCommerce, langa comenzi: meniul Marketing, unde le muta ei, e scos.
		add_filter( 'woocommerce_register_post_type_shop_coupon', fn( $a ) => array( 'show_in_menu' => current_user_can( 'edit_shop_coupons' ) ? 'woocommerce' : false ) + $a, 20 );
		add_action( 'admin_head', function () { if ( 'shop_coupon' === ( $GLOBALS['post_type'] ?? '' ) ) { $GLOBALS['parent_file'] = 'woocommerce'; } }, 100 ); // phpcs:ignore
		add_filter( 'woocommerce_allow_marketplace_suggestions', '__return_false' ); add_filter( 'woocommerce_show_admin_notice', fn( $s, $n ) => in_array( $n, array( 'no_secure_connection', 'update', 'template_files', 'base_tables_missing' ), true ) ? $s : false, 10, 2 ); add_filter( 'woocommerce_admin_features', fn( $f ) => array_values( array_diff( $f, array( 'marketing', 'remote-free-extensions', 'remote-inbox-notifications' ) ) ) );
		// Reclama la aplicatia WooCommerce din emailul de comanda noua.
		add_action( 'woocommerce_email', fn( $m ) => isset( $m->emails['WC_Email_New_Order'] ) ? remove_action( 'woocommerce_email_footer', array( $m->emails['WC_Email_New_Order'], 'mobile_messaging' ), 9 ) : null );
		// Campurile tehnice ale comenzii nu ii folosesc clientului.
		add_action( 'add_meta_boxes', fn() => $c() ? remove_meta_box( 'order_custom', wc_get_page_screen_id( 'shop-order' ), 'normal' ) : null, 99 );
		add_action( 'wp_dashboard_setup', function () {
			foreach ( array( 'dashboard_primary', 'dashboard_quick_press', 'dashboard_site_health', 'dashboard_activity' ) as $w ) { remove_meta_box( $w, 'dashboard', 'normal' ); remove_meta_box( $w, 'dashboard', 'side' ); } remove_action( 'welcome_panel', 'wp_welcome_panel' );
			if ( ! current_user_can( 'edit_shop_orders' ) ) { return; }
			wp_add_dashboard_widget( 'mro_azi', 'De făcut azi', function () {
				global $wpdb;
				// Numar, la singular, la plural, link. Alte functii isi pot adauga randul cu filtrul mro_de_facut.
				$l = array_filter( apply_filters( 'mro_de_facut', array(
					array( max( 0, wc_orders_count( 'processing' ) - mro_numara_comenzi( '_mro_de_ridicat' ) ), 'comandă de pregătit', 'comenzi de pregătit', 'admin.php?page=wc-orders&status=wc-processing' ),
					array( max( 0, wc_orders_count( 'on-hold' ) - mro_schimburi_in_asteptare() ), 'comandă care așteaptă plata', 'comenzi care așteaptă plata', 'admin.php?page=wc-orders&status=wc-on-hold' ),
					// Un produs cu variante nu se numara si el, pe langa variantele lui.
					array( (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}wc_product_meta_lookup l JOIN {$wpdb->posts} p ON p.ID=l.product_id AND p.post_status='publish' WHERE l.stock_status='outofstock' AND NOT EXISTS (SELECT 1 FROM {$wpdb->posts} v WHERE v.post_parent=p.ID AND v.post_type='product_variation' AND v.post_status='publish')" ), 'produs sau variantă fără stoc', 'produse sau variante fără stoc', 'admin.php?page=wc-admin&path=%2Fanalytics%2Fstock&type=outofstock' ),
					array( (int) get_comments( array( 'status' => 'hold', 'type' => 'review', 'count' => true ) ), 'recenzie de aprobat', 'recenzii de aprobat', 'edit.php?post_type=product&page=product-reviews&comment_status=moderated' ),
					mro_activ( 'intrebari' ) ? array( (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}mro_intrebari WHERE raspuns=''" ), 'întrebare fără răspuns', 'întrebări fără răspuns', 'admin.php?page=mro-intrebari' ) : array( 0 ),
				) ), fn( $x ) => $x[0] > 0 && mro_link_permis( $x[3] ) ); // un angajat vede doar randurile pe care le poate deschide
				if ( ! $l ) { echo '<p style="font-size:15px">Nimic de făcut acum.</p>'; do_action( 'mro_azi_jos' ); return; }
				echo '<ul style="font-size:15px;line-height:2">';
				foreach ( $l as $x ) { echo '<li><a href="' . esc_url( admin_url( $x[3] ) ) . '">' . preg_replace( '/^\d+/', '<strong>$0</strong>', esc_html( mro_cate( (int) $x[0], $x[1], $x[2] ) ) ) . '</a>' . ( empty( $x[4] ) ? '' : ' <span style="color:#50575e">' . esc_html( $x[4] ) . '</span>' ) . '</li>'; } // phpcs:ignore
				echo '</ul>'; do_action( 'mro_azi_jos' );
			}, null, null, 'normal', 'high' );
		} );
		add_filter( 'admin_footer_text', fn() => mro_set( 'panou-client', 'suport' ) ? 'Suport: ' . esc_html( mro_set( 'panou-client', 'suport' ) ) : '' ); add_filter( 'login_headerurl', fn() => home_url( '/' ) ); add_filter( 'login_headertext', fn() => get_bloginfo( 'name' ) );
		add_action( 'login_enqueue_scripts', function () { $l = wp_get_attachment_image_url( (int) get_theme_mod( 'custom_logo' ), 'medium' ); $g = wp_get_global_settings( array( 'color', 'palette', 'theme' ) ); $c = array_column( is_array( $g ) ? $g : array(), 'color', 'slug' ); echo '<style>body.login{background:#fff}.login h1 a{' . ( $l ? 'background-image:url(' . esc_url( $l ) . ')!important;background-size:contain!important;width:220px!important;height:80px!important' : 'background:none!important;text-indent:0!important;width:auto!important;height:auto!important;font-size:28px!important;font-weight:700!important;color:#17181c!important' ) . '}' . ( isset( $c['primar'] ) && preg_match( '/^#[0-9a-f]{3,8}$/i', $c['primar'] ) ? '.wp-core-ui .button-primary{background:' . $c['primar'] . '!important;border-color:' . $c['primar'] . '!important}' : '' ) . '</style>'; } ); // phpcs:ignore
	},
);
