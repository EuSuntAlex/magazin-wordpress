<?php
/** Cerere de oferta: clientul cere pretul pentru unul sau mai multe produse, magazinul raspunde cu o oferta, iar oferta acceptata devine comanda. */
defined( 'ABSPATH' ) || exit;
foreach ( array( 'cereri', 'cos', 'pagina' ) as $f ) { require_once __DIR__ . "/$f.php"; }
return array(
	'titlu' => 'Cerere de ofertă', 'grup' => 'vanzare', 'implicit' => false,
	'descriere' => 'Pentru firme sau produse la comandă: în loc de coș apare „Cere ofertă”. Clientul strânge mai multe produse într-o singură cerere, tu pui prețurile în Magazin > Cereri de ofertă, iar din linkul primit pe email comandă la prețurile tale. Se aplică la tot magazinul, la produsele fără preț sau doar la cele bifate.',
	'setari' => array(
		'unde' => array( 'eticheta' => 'Pentru', 'tip' => 'alege', 'optiuni' => array( 'fara_pret' => 'Produsele fără preț și cele bifate', 'toate' => 'Toate produsele (ascunde și prețurile)', 'firme' => 'Toate produsele, dar clienții cu „Prețuri pentru firme” văd prețurile lor și cumpără' ), 'implicit' => 'fara_pret' ),
		'cos'  => array( 'eticheta' => 'Buton „Cere ofertă pentru coș” în pagina coșului', 'tip' => 'da_nu', 'implicit' => 0, 'ajutor' => 'Pentru cine vrea multe bucăți dintr-un produs care se vinde și direct.' ),
		'zile' => array( 'eticheta' => 'Câte zile e valabilă o ofertă', 'tip' => 'numar', 'implicit' => 14, 'ajutor' => 'O poți schimba la fiecare ofertă.' ),
	),
	'lista' => array( 'titlu' => 'Cereri de ofertă', 'tabel' => 'oferte', 'pagina' => 'mro_oferte_pagina', 'coloane' => array( 'rezumat' => 'Produse', 'nume' => 'Nume', 'firma' => 'Firmă', 'cui' => 'CUI', 'email' => 'Email', 'telefon' => 'Telefon', 'mesaj' => 'Mesaj', 'nota' => 'Răspunsul magazinului', 'creat' => 'Data' ) ),
	'activare' => function () {
		global $wpdb; $t = $wpdb->prefix . 'mro_oferte'; mro_pagina( 'cerere-oferta', 'Cerere de ofertă', '<!-- wp:shortcode -->[cerere_oferta]<!-- /wp:shortcode -->' );
		mro_tabel( 'oferte', "id bigint unsigned NOT NULL AUTO_INCREMENT,\nprodus bigint unsigned NOT NULL,\ncantitate int unsigned NOT NULL DEFAULT 1,\nnume varchar(100) NOT NULL,\nemail varchar(190) NOT NULL,\ntelefon varchar(40) NOT NULL DEFAULT '',\nfirma varchar(120) NOT NULL DEFAULT '',\ncui varchar(20) NOT NULL DEFAULT '',\nmesaj text NOT NULL,\nlinii longtext NOT NULL,\nrezumat text NOT NULL,\nnota text NOT NULL,\nstare varchar(12) NOT NULL DEFAULT '',\npana date DEFAULT NULL,\ntransport decimal(10,2) DEFAULT NULL,\nfara_tva tinyint NOT NULL DEFAULT 0,\ntrimis datetime DEFAULT NULL,\ncomanda bigint unsigned NOT NULL DEFAULT 0,\nclient bigint unsigned NOT NULL DEFAULT 0,\nlimba varchar(5) NOT NULL DEFAULT '',\ncreat datetime NOT NULL,\nPRIMARY KEY  (id),\nKEY stare (stare)" );
		// Cererile dinainte ca magazinul sa raspunda din panou aveau un singur produs.
		foreach ( $wpdb->get_results( "SELECT id, produs, cantitate FROM $t WHERE linii = ''" ) as $r ) { mro_oferta_scrie( (int) $r->id, array( 'linii' => array( array( 'p' => (int) $r->produs, 'q' => max( 1, (int) $r->cantitate ), 'nume' => get_the_title( (int) $r->produs ), 'pret' => null ) ) ) ); } // phpcs:ignore
	},
	'porneste' => function () {
		$da = fn( $p ) => $p instanceof WC_Product && mro_oferta_ceruta( $p ); mro_oferta_porneste_cosul(); if ( is_admin() ) { mro_oferte_porneste_pagina(); }
		// Cat timp un produs e la cerere, cumparatorul nu ii afla pretul de nicaieri: nici din datele pentru Google, nici din lista de variante. In panou ramane.
		$fara = fn( $v, $p ) => '' !== (string) $v && empty( $GLOBALS['mro_oferta_pret'] ) && mro_vitrina() && $da( $p ) ? '' : $v;
		foreach ( array( 'price', 'regular_price', 'sale_price' ) as $x ) { foreach ( array( "woocommerce_product_get_$x", "woocommerce_product_variation_get_$x", "woocommerce_variation_prices_$x" ) as $h ) { add_filter( $h, $fara, 45, 2 ); } }
		add_filter( 'woocommerce_get_variation_prices_hash', function ( $h, $p ) use ( $da ) { if ( empty( $GLOBALS['mro_oferta_pret'] ) && mro_vitrina() && $da( $p ) ) { $h[] = 'mro-la-cerere'; } return $h; }, 10, 2 );
		add_filter( 'woocommerce_variation_is_visible', fn( $v, $id, $pid, $x ) => $v || ( 'publish' === $x->get_status() && mro_vitrina() && $da( $x ) ), 10, 4 );
		foreach ( array( 'woocommerce_is_purchasable', 'woocommerce_variation_is_purchasable' ) as $h ) { add_filter( $h, fn( $v, $p ) => ! empty( $GLOBALS['mro_oferta_acum'] ) ? 'publish' === $p->get_status() : ( $da( $p ) ? false : $v ), 20, 2 ); }
		add_filter( 'woocommerce_get_price_html', fn( $h, $p ) => $da( $p ) ? '<span class="mro-la-cerere">Preț la cerere</span>' : $h, 30, 2 );
		add_filter( 'woocommerce_product_add_to_cart_text', fn( $t, $p ) => $da( $p ) ? 'Cere ofertă' : $t, 30, 2 ); add_filter( 'woocommerce_product_add_to_cart_url', fn( $u, $p ) => $da( $p ) ? $p->get_permalink() : $u, 30, 2 );
		add_filter( 'woocommerce_show_variation_price', fn( $v, $p ) => $da( $p ) ? false : $v, 20, 2 ); // scrie deja sub titlu
		// Pe pagina produsului raman variantele, fara butonul de cos si fara „anunta-ma cand revine”: produsul nu e epuizat, doar se cere altfel.
		add_action( 'woocommerce_before_variations_form', function () use ( $da ) { if ( $da( $GLOBALS['product'] ?? null ) ) { remove_action( 'woocommerce_single_variation', 'woocommerce_single_variation_add_to_cart_button', 20 ); } } );
		add_filter( 'pre_option_woocommerce_customer_stock_notifications_allow_signups', fn( $v ) => did_action( 'wp' ) && is_product() && $da( wc_get_product( get_queried_object_id() ) ) ? 'no' : $v, 20 );
		add_action( 'mro_zona_produs-cos', fn( $p ) => $da( $p ) ? print mro_sablon( 'cerere-oferta', 'formular', array( 'p' => $p ) ) : null, 1 );

		// Lista stransa de client sta in browser pana cand o trimite.
		add_filter( 'mro_date_js', fn( $d ) => $d + array( 'cerere' => mro_pagina_url( 'cerere-oferta' ) ) );
		add_action( 'mro_zona_antet', function () { $p = (int) ( get_option( 'mro_pagini', array() )['cerere-oferta'] ?? 0 ); if ( ! $p || is_page( $p ) || is_checkout() ) { return; } echo '<div class="mro-cerere-bara" hidden><a href="' . esc_url( get_permalink( $p ) ) . '"><span>Cererea ta de ofertă</span> (<b>0</b>)</a></div><script>try{var l=JSON.parse(localStorage.getItem("mro_oferta"))||[];if(l.length){var b=document.currentScript.previousElementSibling;b.querySelector("b").textContent=l.length;b.hidden=false}}catch(e){}</script>'; }, 20 );
		add_action( 'woocommerce_after_cart_totals', function () { if ( mro_set( 'cerere-oferta', 'cos' ) && mro_oferta_alese( array_map( fn( $x ) => array( 'p' => $x['variation_id'] ?: $x['product_id'], 'q' => $x['quantity'] ), WC()->cart->get_cart() ) ) && ! mro_oferta_din( WC()->cart->get_cart() ) ) { echo '<div class="mro-cere-cosul"><button type="button" class="mro-link" data-mro-cere-cosul>Vrei multe bucăți? Cere ofertă pentru coș</button><p class="mro-mesaj" role="status" hidden></p></div>'; } }, 20 );
		mro_ajax( 'oferta', 'mro_oferta_primeste' );
		mro_ajax( 'oferta_lista', function () { $l = mro_oferta_alese( wp_unslash( $_POST['linii'] ?? '' ) ); return array( 'linii' => $l, 'html' => $l ? mro_sablon( 'cerere-oferta', 'lista', array( 'linii' => $l ) ) : '' ); }, false ); // phpcs:ignore
		mro_ajax( 'oferta_cos', fn() => array( 'linii' => mro_oferta_alese( array_map( fn( $x ) => array( 'p' => $x['variation_id'] ?: $x['product_id'], 'q' => $x['quantity'] ), WC()->cart->get_cart() ) ) ), false );

		// Pagina cererii; cu linkul din email, pagina ofertei. Raspunsul e al unui singur client: nu se tine in cache si nu se indexeaza.
		add_shortcode( 'cerere_oferta', function () { $x = mro_cere( 'oferta' ); if ( ! $x ) { return mro_sablon( 'cerere-oferta', 'trimite' ); } $r = mro_oferta_din_link( $x ); return $r && $r->trimis ? mro_sablon( 'cerere-oferta', 'oferta', array( 'r' => $r, 'nu' => mro_oferta_de_ce_nu( $r ) ) ) : '<p class="mro-mesaj" data-tip="rau" role="alert">Linkul nu mai e bun. Scrie-ne și îți trimitem altul.</p>'; } );
		$a_ei = fn() => mro_cere( 'oferta' ) && is_page( (int) ( get_option( 'mro_pagini', array() )['cerere-oferta'] ?? 0 ) ?: -1 );
		add_action( 'template_redirect', function () use ( $a_ei ) { if ( $a_ei() ) { nocache_headers(); header( 'Referrer-Policy: same-origin' ); if ( ! defined( 'DONOTCACHEPAGE' ) ) { define( 'DONOTCACHEPAGE', true ); } add_filter( 'wp_robots', 'wp_robots_no_robots' ); } } );
		add_filter( 'the_title', fn( $t, $id = 0 ) => ! is_admin() && did_action( 'wp' ) && $id && (int) $id === get_queried_object_id() && $a_ei() ? 'Oferta ta' : $t, 10, 2 );

		add_action( 'woocommerce_product_options_general_product_data', fn() => woocommerce_wp_checkbox( array( 'id' => '_mro_oferta', 'label' => 'Doar cu cerere de ofertă' ) ) );
		add_action( 'woocommerce_admin_process_product_object', fn( $p ) => isset( $_POST['product-type'] ) ? $p->update_meta_data( '_mro_oferta', isset( $_POST['_mro_oferta'] ) ? 'yes' : '' ) : null ); // phpcs:ignore
		add_filter( 'mro_de_facut', function ( $l ) { global $wpdb; $l[] = array( (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}mro_oferte WHERE stare = 'noua'" ), 'cerere de ofertă așteaptă răspuns', 'cereri de ofertă așteaptă răspuns', 'admin.php?page=mro-oferte&stare=noua' ); return $l; } ); // phpcs:ignore
	},
);
