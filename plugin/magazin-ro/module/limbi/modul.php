<?php
/**
 * Mai multe limbi. Romana sta la adresele obisnuite, celelalte sub /en/, /hu/ si asa mai departe, cu aceleasi adrese dupa. Magazinul lucreaza in romana, iar
 * pagina si emailul se traduc la iesire (traduce.php), din traducerile venite cu sablonul sau scrise in Magazin > Traduceri (inventar.php, panou.php).
 */
defined( 'ABSPATH' ) || exit;
foreach ( array( 'traduce', 'inventar', 'pagini', 'email' ) as $f ) { require_once __DIR__ . "/$f.php"; }
return array(
	'titlu' => 'Mai multe limbi', 'grup' => 'vanzare', 'implicit' => false,
	'descriere' => 'Magazinul întreg și în engleză, la adresele care încep cu /en/, cu emailurile comenzii în limba clientului. Textele șablonului vin traduse. Produsele, paginile și meniul le traduci în Magazin > Traduceri, acolo sau într-un Excel. Comenzile, facturile și panoul rămân în română.',
	'setari' => array_map( fn( $x ) => array( 'eticheta' => $x[1], 'tip' => 'da_nu', 'implicit' => 'en_US' === $x[2] ? 1 : 0 ) + ( 'en_US' === $x[2] ? array( 'ajutor' => 'Textele șablonului sunt deja traduse. La celelalte limbi le traduci și pe ele.' ) : array() ), mro_limbi_toate() ) + array( 'antet' => array( 'eticheta' => 'Alegerea limbii și în antet', 'tip' => 'da_nu', 'implicit' => 1, 'ajutor' => 'În subsol e mereu.' ) ),
	'activare' => function () {
		mro_tabel( 'traduceri', "id bigint unsigned NOT NULL AUTO_INCREMENT,\nlimba varchar(5) NOT NULL,\namprenta char(32) NOT NULL,\nsursa mediumtext NOT NULL,\ntradus mediumtext NOT NULL,\ntipar tinyint unsigned NOT NULL DEFAULT 0,\nmodificat datetime NOT NULL,\nPRIMARY KEY  (id),\nUNIQUE KEY amprenta (amprenta,limba),\nKEY tipar (limba,tipar)" );
		mro_tabel( 'texte', "id bigint unsigned NOT NULL AUTO_INCREMENT,\namprenta char(32) NOT NULL,\nfel varchar(12) NOT NULL,\nobiect bigint unsigned NOT NULL DEFAULT 0,\nordine int unsigned NOT NULL DEFAULT 0,\nunde varchar(190) NOT NULL DEFAULT '',\nsursa mediumtext NOT NULL,\nvenite varchar(60) NOT NULL DEFAULT '',\nversiune varchar(20) NOT NULL DEFAULT '',\nPRIMARY KEY  (id),\nKEY amprenta (amprenta),\nKEY obiect (obiect,fel)" );
		mro_limbi_dictionar_nou(); mro_limbi_umple_tot( defined( 'WP_CLI' ) && WP_CLI ? 60 : 3 ); mro_limbi_index_uita();
	},
	'porneste' => function () {
		// O limba pornita sau oprita schimba si ce gaseste cautarea.
		add_action( 'update_option_mro_setari', function ( $v, $n ) { if ( ( $v['limbi'] ?? array() ) != ( $n['limbi'] ?? array() ) ) { mro_limbi_index_uita(); } }, 10, 2 ); // phpcs:ignore
		if ( ! mro_limbi_active() ) { return; }
		mro_limbi_porneste_paginile(); mro_limbi_porneste_emailurile(); add_action( 'mro_limbi_umple', fn() => mro_limbi_umple_tot() );
		$uita = fn( $id ) => mro_limbi_uita_obiect( (int) ( 'product_variation' === get_post_type( $id ) ? wp_get_post_parent_id( $id ) : $id ) );
		foreach ( array( 'save_post_product', 'save_post_page', 'save_post_post', 'woocommerce_update_product', 'woocommerce_new_product_variation', 'woocommerce_update_product_variation', 'before_delete_post' ) as $k ) { add_action( $k, $uita ); }
		if ( is_admin() ) { require_once __DIR__ . '/panou.php'; mro_limbi_porneste_panoul(); }
	},
);
