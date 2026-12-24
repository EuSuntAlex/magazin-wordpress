<?php
/** Administrarea vazuta de client: meniu scurt, sigla magazinului la autentificare, prima pagina cu ce are de facut. */
defined( 'ABSPATH' ) || exit;
return array(
	'titlu' => 'Administrare simplificată', 'grup' => 'tehnic', 'descriere' => 'Pentru rolul „Administrator magazin”: meniu scurt, fără reclame și notificări de la pluginuri. Pagina de autentificare poartă sigla magazinului.',
	'setari' => array( 'suport' => array( 'eticheta' => 'Contact pentru suport', 'tip' => 'text', 'implicit' => '', 'ajutor' => 'Apare în subsolul administrării, de exemplu suport@firma-ta.ro' ) ),
	'porneste' => function () {
		$c = fn() => current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' );
		add_action( 'admin_menu', function () use ( $c ) { if ( $c() ) { foreach ( array( 'edit-comments.php', 'tools.php', 'woocommerce-marketing', 'wc-admin&path=/extensions' ) as $m ) { remove_menu_page( $m ); } } }, 999 );
		add_filter( 'woocommerce_allow_marketplace_suggestions', '__return_false' ); add_filter( 'woocommerce_show_admin_notice', fn( $s, $n ) => in_array( $n, array( 'no_secure_connection', 'update', 'template_files', 'base_tables_missing' ), true ) ? $s : false, 10, 2 ); add_filter( 'woocommerce_admin_features', fn( $f ) => array_values( array_diff( $f, array( 'marketing', 'remote-free-extensions', 'remote-inbox-notifications' ) ) ) );
		add_action( 'wp_dashboard_setup', function () {
			foreach ( array( 'dashboard_primary', 'dashboard_quick_press', 'dashboard_site_health', 'dashboard_activity' ) as $w ) { remove_meta_box( $w, 'dashboard', 'normal' ); remove_meta_box( $w, 'dashboard', 'side' ); } remove_action( 'welcome_panel', 'wp_welcome_panel' );
			wp_add_dashboard_widget( 'mro_azi', 'De făcut azi', function () {
				global $wpdb; $r = array( array( wc_orders_count( 'processing' ), 'comenzi de pregătit', admin_url( 'admin.php?page=wc-orders&status=wc-processing' ) ), array( wc_orders_count( 'on-hold' ), 'comenzi în așteptare', admin_url( 'admin.php?page=wc-orders&status=wc-on-hold' ) ), array( (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}wc_product_meta_lookup l JOIN {$wpdb->posts} p ON p.ID=l.product_id AND p.post_status='publish' WHERE l.stock_status='outofstock'" ), 'produse fără stoc', admin_url( 'edit.php?post_type=product&stock_status=outofstock' ) ), array( (int) get_comments( array( 'status' => 'hold', 'type' => 'review', 'count' => true ) ), 'recenzii de aprobat', admin_url( 'edit.php?post_type=product&page=product-reviews&comment_status=moderated' ) ) );
				if ( mro_activ( 'intrebari' ) ) { $r[] = array( (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}mro_intrebari WHERE raspuns=''" ), 'întrebări fără răspuns', admin_url( 'admin.php?page=mro-intrebari' ) ); }
				echo '<ul style="font-size:15px;line-height:2">'; foreach ( $r as $x ) { echo '<li><a href="' . esc_url( $x[2] ) . '"><strong>' . (int) $x[0] . '</strong> ' . esc_html( $x[1] ) . '</a></li>'; } echo '</ul>';
			}, null, null, 'normal', 'high' );
		} );
		add_filter( 'admin_footer_text', fn() => mro_set( 'panou-client', 'suport' ) ? 'Suport: ' . esc_html( mro_set( 'panou-client', 'suport' ) ) : '' ); add_filter( 'login_headerurl', fn() => home_url( '/' ) ); add_filter( 'login_headertext', fn() => get_bloginfo( 'name' ) );
		add_action( 'login_enqueue_scripts', function () { $l = wp_get_attachment_image_url( (int) get_theme_mod( 'custom_logo' ), 'medium' ); $g = wp_get_global_settings( array( 'color', 'palette', 'theme' ) ); $c = array_column( is_array( $g ) ? $g : array(), 'color', 'slug' ); echo '<style>body.login{background:#fff}.login h1 a{' . ( $l ? 'background-image:url(' . esc_url( $l ) . ')!important;background-size:contain!important;width:220px!important;height:80px!important' : 'background:none!important;text-indent:0!important;width:auto!important;height:auto!important;font-size:28px!important;font-weight:700!important;color:#17181c!important' ) . '}' . ( isset( $c['primar'] ) && preg_match( '/^#[0-9a-f]{3,8}$/i', $c['primar'] ) ? '.wp-core-ui .button-primary{background:' . $c['primar'] . '!important;border-color:' . $c['primar'] . '!important}' : '' ) . '</style>'; } ); // phpcs:ignore
	},
);
