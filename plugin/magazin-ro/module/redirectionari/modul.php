<?php
/**
 * Adresele magazinului vechi. O adresa din tabel trimite vizitatorul si Google, cu 301, la pagina ei de acum; ce se cauta si nu exista se strange intr-o lista.
 * Potrivirea adreselor e in adrese.php, listele puse de om in lista.php, pagina in pagina.php. Magazinul raspunde doar unde altfel ar fi „nu exista”, deci o
 * pagina care merge nu poate fi mutata din greseala; exceptie fac adresele cu numar („index.php?product_id=12”), la care WordPress ar arata prima pagina.
 */
defined( 'ABSPATH' ) || exit;
foreach ( array( 'adrese', 'lista' ) as $f ) { require_once __DIR__ . "/$f.php"; }
return array(
	'titlu' => 'Redirecționări', 'grup' => 'marketing', 'descriere' => 'Când muți un magazin, adresele vechi din Google și de pe alte site-uri duc la produsele noi. Le lipești sau le încarci dintr-un Excel, în Magazin > Redirecționări. Acolo vezi și ce adrese caută lumea și nu mai există.',
	'setari' => array(
		'singur' => array( 'eticheta' => 'Trimite singur o adresă veche la produsul, categoria sau pagina cu același nume', 'tip' => 'da_nu', 'implicit' => 1, 'ajutor' => 'De exemplu, /123-cana-rosie.html ajunge la produsul cu adresa „cana-rosie”.' ),
		'noteaza' => array( 'eticheta' => 'Ține minte ce adrese se caută și nu există', 'tip' => 'da_nu', 'implicit' => 1, 'ajutor' => 'Doar adresa, de câte ori și pagina cu linkul. Nimic despre vizitatori.' ),
	),
	'activare' => function () {
		mro_tabel( 'redirect', "id bigint unsigned NOT NULL AUTO_INCREMENT,\namprenta char(32) NOT NULL,\nveche varchar(500) NOT NULL,\nstea tinyint unsigned NOT NULL DEFAULT 0,\nfel char(1) NOT NULL DEFAULT '',\nobiect bigint unsigned NOT NULL DEFAULT 0,\nnoua varchar(500) NOT NULL DEFAULT '',\nvizite int unsigned NOT NULL DEFAULT 0,\nultima datetime DEFAULT NULL,\ncreat datetime NOT NULL,\nPRIMARY KEY  (id),\nUNIQUE KEY amprenta (amprenta),\nKEY stea (stea),\nKEY obiect (obiect)" );
		mro_tabel( 'adrese_lipsa', "id bigint unsigned NOT NULL AUTO_INCREMENT,\namprenta char(32) NOT NULL,\nadresa varchar(500) NOT NULL,\nde_la varchar(190) NOT NULL DEFAULT '',\nnume varchar(190) NOT NULL DEFAULT '',\nlista tinyint unsigned NOT NULL DEFAULT 0,\nvizite int unsigned NOT NULL DEFAULT 0,\nprima datetime NOT NULL,\nultima datetime NOT NULL,\nPRIMARY KEY  (id),\nUNIQUE KEY amprenta (amprenta),\nKEY vizite (vizite)" );
	},
	'porneste' => function () {
		add_action( 'mro_redirect_continua', 'mro_redirect_continua' );
		// Inaintea WordPress-ului, care ar ghici singur un produs cu nume asemanator.
		add_action( 'template_redirect', function () {
			if ( ! in_array( $_SERVER['REQUEST_METHOD'] ?? '', array( 'GET', 'HEAD' ), true ) ) { return; } $u = (string) ( $_SERVER['REQUEST_URI'] ?? '' ); $lipsa = is_404(); // phpcs:ignore
			if ( ! $lipsa && ( ! array_intersect( array_map( 'strtolower', array_map( 'strval', array_keys( $_GET ) ) ), (array) get_option( 'mro_redirect_chei', array() ) ) || is_cart() || is_checkout() || is_account_page() ) ) { return; } // phpcs:ignore
			$n = mro_adresa_norma( $u ); $id = 0; $spre = mro_redirect_spre( $n, ! $lipsa, $id ); if ( '' === $spre && $lipsa && ! $id && mro_set( 'redirectionari', 'singur' ) ) { $x = mro_redirect_sigur( $n ); $spre = $x ? mro_adresa_de_la( ...$x ) : ''; } if ( '' === $spre || mro_adresa_norma( $spre ) === $n ) { return; }
			if ( $id ) { global $wpdb; $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->prefix}mro_redirect SET vizite=vizite+1, ultima=%s WHERE id=%d", gmdate( 'Y-m-d H:i:s' ), $id ) ); }
			$r = array_filter( $_GET, fn( $k ) => mro_adresa_reclama( (string) $k ), ARRAY_FILTER_USE_KEY ); if ( $r ) { $spre = add_query_arg( array_map( fn( $v ) => rawurlencode( is_scalar( $v ) ? (string) wp_unslash( $v ) : '' ), $r ), $spre ); } // phpcs:ignore
			header( 'Cache-Control: max-age=3600' ); wp_redirect( $spre, 301, 'Magazin' ); exit; // phpcs:ignore — o ora, nu pe veci: o destinatie gresita se poate indrepta
		}, 1 );
		// Dupa ce a incercat si WordPress: ce ajunge aici chiar nu exista.
		add_action( 'template_redirect', function () {
			if ( ! mro_set( 'redirectionari', 'noteaza' ) || ! in_array( $_SERVER['REQUEST_METHOD'] ?? '', array( 'GET', 'HEAD' ), true ) ) { return; } // phpcs:ignore
			if ( is_404() || ( ( is_front_page() || is_home() ) && array_intersect( array( 'route', 'product_id', 'products_id', 'id_product', 'id_category', 'category_id', 'cPath', 'id_produs', 'prod_id' ), array_keys( $_GET ) ) ) ) { mro_lipsa_noteaza( (string) ( $_SERVER['REQUEST_URI'] ?? '' ) ); } // phpcs:ignore
		}, 999 );
		// Adresa veche poate veni si odata cu produsul, la import.
		add_filter( 'mro_csv', fn( $c ) => $c + array( '_mro_adresa_veche' => array( 'Adresa veche' ) ) );
		add_filter( 'woocommerce_csv_product_import_mapping_default_columns', function ( $l ) { foreach ( array( 'url vechi', 'link vechi', 'old url', 'permalink', 'product url', 'url produs', 'link produs' ) as $n ) { $l[ $n ] = '_mro_adresa_veche'; } return $l; }, 20 );
		add_action( 'woocommerce_product_import_inserted_product_object', function ( $p, $d ) { $v = trim( (string) ( $d['_mro_adresa_veche'] ?? '' ) ); if ( '' !== $v && 'variation' !== $p->get_type() ) { mro_redirect_pune( $v, array( 'p', $p->get_id(), '' ) ); mro_redirect_chei(); } }, 10, 2 );
		add_filter( 'mro_de_facut', function ( $l ) { global $wpdb; $l[] = array( (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}mro_adrese_lipsa WHERE vizite>=5 AND ultima>%s", gmdate( 'Y-m-d H:i:s', time() - 30 * DAY_IN_SECONDS ) ) ), 'adresă căutată nu mai există', 'adrese căutate nu mai există', 'admin.php?page=mro-redirectionari' ); return $l; } );
		add_filter( 'mro_verificare', function ( $l ) {
			global $wpdb; $t = $wpdb->prefix . 'mro_redirect'; $n = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $t" ); $asteapta = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}mro_adrese_lipsa WHERE lista=1" ); if ( ! $n && ! $asteapta ) { return $l; } // phpcs:ignore
			$moarte = array(); foreach ( $wpdb->get_results( "SELECT veche, fel, obiect FROM $t WHERE fel<>'' LIMIT 20000" ) as $r ) { if ( '' === mro_adresa_de_la( $r->fel, (int) $r->obiect ) ) { $moarte[] = $r->veche; } } // phpcs:ignore
			$l[] = mro_rand( 'Adrese vechi', array( $moarte ? ( 1 === count( $moarte ) ? 'O adresă veche duce la o pagină care nu mai e în magazin.' : mro_cate( count( $moarte ), '', 'adrese vechi' ) . ' duc la pagini care nu mai sunt în magazin.' ) : '', $asteapta ? ( 1 === $asteapta ? 'O adresă din lista ta nu are încă destinație.' : mro_cate( $asteapta, '', 'adrese' ) . ' din lista ta nu au încă destinație.' ) : '' ), 1 === $n ? 'Una, cu destinație.' : 'Toate cele ' . mro_cate( $n, '', 'adrese' ) . ' au destinație.', 'lansare', 'admin.php?page=mro-redirectionari', array_slice( $moarte, 0, 5 ) ); return $l;
		} );
		if ( is_admin() ) { require_once __DIR__ . '/pagina.php'; mro_redirect_porneste_pagina(); }
	},
);
