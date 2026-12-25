<?php
/**
 * Rolul „Angajat”, pentru cine pregateste comenzile. In baza de date rolul poate doar sa intre in contul lui; restul drepturilor vin de aici, cat timp functia e
 * pornita. Asa, functia oprita sau folderul sters inseamna ca angajatii nu mai vad nimic, nu ca raman cu drepturile.
 */
defined( 'ABSPATH' ) || exit;
if ( ! function_exists( 'mro_e_angajat' ) ) {
	function mro_e_angajat( ?WP_User $u = null ): bool { $u ??= wp_get_current_user(); return in_array( 'mro_angajat', (array) $u->roles, true ); }
	/** Doar lucrul la comenzi si, daca ai bifat, la produse. Fara stergere, rapoarte (view_woocommerce_reports) si setari (manage_woocommerce). */
	function mro_angajat_drepturi(): array {
		$d = array( 'view_admin_dashboard' ); foreach ( array_merge( array( 'shop_order' ), mro_set( 'angajati', 'produse' ) ? array( 'product' ) : array() ) as $x ) { array_push( $d, "edit_$x", "read_$x", "edit_{$x}s", "edit_others_{$x}s", "publish_{$x}s", "read_private_{$x}s", "edit_private_{$x}s", "edit_published_{$x}s", "assign_{$x}_terms" ); }
		return mro_set( 'angajati', 'produse' ) ? array_merge( $d, array( 'upload_files' ) ) : $d;
	}
	/** Cine e autentificat acum e un angajat fara dreptul sa dea bani inapoi? Pe ceilalti si sarcinile automate nu ii opreste nimic. */
	function mro_angajat_fara_bani(): bool { return mro_e_angajat() && ! current_user_can( 'manage_woocommerce' ) && ! mro_set( 'angajati', 'bani' ); }
}
return array(
	'titlu' => 'Angajați', 'grup' => 'tehnic', 'descriere' => 'Rolul „Angajat”, pentru cine pregătește comenzile: vede comenzile, lista „De făcut azi” și ghidul, dar nu rapoartele, setările sau celelalte conturi. Contul îl faci din Utilizatori > Adaugă utilizator. Cât timp funcția e oprită, angajații nu mai intră în administrare.',
	'setari' => array(
		'produse' => array( 'eticheta' => 'Angajații lucrează și la produse', 'tip' => 'da_nu', 'implicit' => 0, 'ajutor' => 'Prețuri, stoc, descrieri și poze. De șters, șterge doar cine administrează magazinul.' ),
		'bani'    => array( 'eticheta' => 'Angajații pot da bani înapoi', 'tip' => 'da_nu', 'implicit' => 0, 'ajutor' => 'Fără bifă, duc returul până la pasul banilor, iar banii îi dai tu.' ),
	),
	'activare' => fn() => get_role( 'mro_angajat' ) || add_role( 'mro_angajat', 'Angajat', array( 'read' => true ) ),
	'porneste' => function () {
		add_filter( 'user_has_cap', function ( $are, $cer, $a, $u ) {
			if ( mro_e_angajat( $u ) ) { return $are + array_fill_keys( mro_angajat_drepturi(), true ); }
			// Clientul isi face singur conturile de angajat. WooCommerce ii limiteaza rolurile la cele din filtrul de mai jos.
			return ! empty( $are['manage_woocommerce'] ) && empty( $are['manage_options'] ) ? $are + array( 'create_users' => true, 'promote_users' => true ) : $are;
		}, 10, 4 );
		add_filter( 'woocommerce_shop_manager_editable_roles', fn( $r ) => array_merge( (array) $r, array( 'mro_angajat' ) ) );

		// Dupa parola, WordPress duce la profil pe cine nu scrie articole.
		add_filter( 'login_redirect', fn( $u, $cerut, $om ) => $om instanceof WP_User && mro_e_angajat( $om ) && in_array( $u, array( '', 'wp-admin/', admin_url() ), true ) ? admin_url( 'index.php' ) : $u, 20, 3 );
		add_filter( 'woocommerce_disable_admin_bar', fn( $x ) => $x && ! mro_e_angajat() );
		// Pagina de inceput a WooCommerce, din care se ajunge la rapoarte, se deschide altfel oricui are cont. Scoasa din meniu, WordPress nu o mai deschide.
		add_action( 'admin_menu', fn() => mro_e_angajat() ? remove_submenu_page( 'woocommerce', 'wc-admin' ) : null, 999 );
		// Prima pagina: doar listele magazinului, fara vanzari si casute puse de alte pluginuri.
		add_action( 'wp_dashboard_setup', function () {
			if ( ! mro_e_angajat() ) { return; } global $wp_meta_boxes;
			foreach ( $wp_meta_boxes['dashboard'] ?? array() as $unde => $l ) { foreach ( $l as $x ) { foreach ( array_keys( $x ) as $id ) { if ( ! str_starts_with( $id, 'mro_' ) ) { remove_meta_box( $id, 'dashboard', $unde ); } } } }
		}, 999 );

		// Comenzile nu se arunca si nu se sterg.
		add_filter( 'woocommerce_pre_delete_order', fn( $x ) => mro_e_angajat() && ! current_user_can( 'delete_shop_orders' ) ? false : $x );
		add_filter( 'bulk_actions-woocommerce_page_wc-orders', fn( $l ) => mro_e_angajat() && ! current_user_can( 'delete_shop_orders' ) ? array_diff_key( $l, array( 'trash' => 1, 'untrash' => 1, 'delete' => 1 ) ) : $l, 99 );

		// Banii inapoi trec toti prin wc_create_refund(): butonul „Rambursează”, caseta „Retur”, API-ul. Aici se opresc.
		$nu = 'Nu ai dreptul să dai bani înapoi. Îi dă cine administrează magazinul.'; $oprita = 0;
		add_action( 'woocommerce_create_refund', function ( $r ) use ( $nu, &$oprita ) { if ( mro_angajat_fara_bani() ) { $oprita = $r->get_id(); throw new Exception( $nu ); } }, 1 ); // phpcs:ignore
		add_action( 'wp_ajax_woocommerce_delete_refund', function () { if ( mro_angajat_fara_bani() ) { wp_die( -1, '', array( 'response' => 403 ) ); } }, 1 );
		// WooCommerce o scrie in baza de date inainte sa ajunga aici si o sterge singur daca a fost oprita: pe aceea il lasam.
		add_filter( 'woocommerce_pre_delete_order_refund', function ( $x, $r ) use ( &$oprita ) { return $r->get_id() && $r->get_id() !== $oprita && mro_angajat_fara_bani() ? false : $x; }, 10, 2 );
		add_filter( 'woocommerce_admin_order_should_render_refunds', fn( $x ) => $x && ! mro_angajat_fara_bani() );
		// Starea „Rambursată” ar inchide comanda ca si cum banii ar fi plecat. Lipseste din lista; trimisa altfel, se opreste inainte sa se scrie.
		add_action( 'add_meta_boxes', fn( $e, $o ) => $o instanceof WC_Order && mro_angajat_fara_bani() && ! $o->has_status( 'refunded' ) ? add_filter( 'wc_order_statuses', fn( $s ) => array_diff_key( $s, array( 'wc-refunded' => 1 ) ) ) : null, 10, 2 );
		add_action( 'admin_head', function () { if ( mro_angajat_fara_bani() ) { echo '<style>.delete_refund{display:none!important}</style>'; } } );
		add_action( 'woocommerce_order_edit_status', function ( $id, $s ) use ( $nu ) { if ( 'refunded' === $s && mro_angajat_fara_bani() ) { wp_die( esc_html( $nu ), 'Nu ai acces', array( 'response' => 403, 'back_link' => true ) ); } }, 1, 2 );
		add_filter( 'woocommerce_rest_pre_insert_shop_order_object', fn( $o, $c ) => 'refunded' === $c['status'] && mro_angajat_fara_bani() ? new WP_Error( 'mro_bani', $nu, array( 'status' => 403 ) ) : $o, 10, 2 );
	},
);
