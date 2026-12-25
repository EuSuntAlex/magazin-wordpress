<?php
/**
 * Produse > Importă primeste si fisiere Excel. Fisierul devine, la incarcare, CSV-ul pe care il citeste importul WooCommerce, deci variantele, pozele si
 * coloanele proprii merg ca la orice import. Randurile fara cod se recunosc dupa nume: acelasi fisier, incarcat de doua ori, nu dubleaza nimic.
 */
defined( 'ABSPATH' ) || exit;
if ( ! function_exists( 'mro_excel_in_csv' ) ) {
	/** Schimba fisierul in CSV cu virgula, in UTF-8, cu numele coloanelor pe primul rand. False daca era deja asa: exportul WooCommerce trece neatins. */
	function mro_excel_in_csv( string $f ): bool {
		if ( 'csv' === mro_foaie_fel( $f ) && mro_foaie_csv_text( $f )[2] ) { return false; }
		// Foaia si randul cu cele mai multe nume de coloane cunoscute; altfel prima foaie, de la primul rand.
		$foaie = ''; $cap = 0; $max = -1; foreach ( mro_foaie_foi( $f ) as $n ) { $r = mro_foaie_inceput( $f, $n ); $k = mro_foaie_cap( $r ) ?: (int) array_key_first( $r ); $x = count( array_filter( array_map( fn( $v ) => mro_foaie_ce( (string) $v ), $r[ $k ] ?? array() ) ) ); if ( $r && $x > $max ) { $max = $x; $foaie = $n; $cap = $k; $antet = $r[ $k ]; } }
		if ( $max < 0 ) { throw new MRO_Fisier_Gresit( 'Fișierul nu are niciun rând completat.' ); } $antet = array_map( fn( $v, $i ) => '' === (string) $v ? 'Coloana ' . mro_foaie_coloana( $i ) : mro_foaie_text( $v ), $antet, array_keys( $antet ) ); $lat = count( $antet );
		// „1.250” scris de om ca text e o mie doua sute cincizeci; WooCommerce l-ar citi 1,25.
		$pret = array_keys( array_filter( $antet, fn( $v ) => preg_match( '/^(pret|vanzare|redus|achizitie)/', mro_foaie_ce( $v ) ) ) ); $texte = array_fill_keys( $pret, array() ); $randuri = function () use ( $f, $foaie, $cap ) { foreach ( mro_foaie_randuri( $f, $foaie ) as $nr => $r ) { if ( $nr > $cap ) { yield $r; } } };
		if ( $pret ) { foreach ( $randuri() as $r ) { foreach ( $pret as $i ) { if ( is_string( $r[ $i ] ?? 0 ) && count( $texte[ $i ] ) < 3000 ) { $texte[ $i ][] = $r[ $i ]; } } } } $zec = array_map( 'mro_numar_zecimala', $texte );
		$h = fopen( "$f.csv", 'wb' ); fputcsv( $h, $antet, ',', '"', '' ); // phpcs:ignore
		foreach ( $randuri() as $r ) { foreach ( $pret as $i ) { if ( is_string( $r[ $i ] ?? 0 ) ) { $r[ $i ] = mro_numar( $r[ $i ], $zec[ $i ] ) ?? ''; } } fputcsv( $h, array_map( 'mro_foaie_text', array_slice( array_pad( $r, $lat, '' ), 0, $lat ) ), ',', '"', '' ); } // phpcs:ignore
		fclose( $h ); copy( "$f.csv", $f ); unlink( "$f.csv" ); clearstatcache(); return true; // phpcs:ignore
	}
	/** Fisierul care se importa acum, daca l-am scris noi. */
	function mro_excel_al_nostru(): bool { return 1 === preg_match( '/-mro-\w+\.csv$/', mro_cere( 'file' ) ); }
	/** Produsul cu numele asta, dinainte de incarcarea fisierului. La actualizare, doar daca e unul singur: altfel nu se stie care. */
	function mro_excel_dupa_nume( string $n ): int {
		global $wpdb; $f = mro_cere( 'file' ); $t = is_file( $f ) ? (int) filemtime( $f ) : time();
		$l = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type='product' AND post_status IN ('publish','draft','private','pending','future') AND post_title IN (%s,%s) AND ( post_date<=%s OR post_status='future' ) ORDER BY ID LIMIT 2", $n, wp_filter_kses( $n ), wp_date( 'Y-m-d H:i:s', $t ) ) );
		return $l && ( 1 === count( $l ) || ! wc_string_to_bool( mro_cere( 'update_existing' ) ) ) ? (int) $l[0] : 0;
	}
	/** Pretul de achizitie intra doar cand magazinul are pornite costurile. */
	function mro_excel_cu_cost(): bool { return \Automattic\WooCommerce\Utilities\FeaturesUtil::feature_is_enabled( 'cost_of_goods_sold' ); }
	/** Numele de coloane pe care le scrie lumea, pe langa cele din WooCommerce. Un pret fara TVA nu devine singur pret de vanzare. */
	function mro_excel_potriveste( array $l, array $antet ): array {
		$ce = array( 'cod' => 'sku', 'ean' => 'global_unique_id', 'nume' => 'name', 'stoc' => 'stock_quantity', 'categorie' => 'category_ids', 'poze' => 'images', 'descriere' => 'description', 'descriere_scurta' => 'short_description', 'redus' => 'sale_price', 'redus_tva' => 'sale_price', 'vanzare' => 'regular_price', 'vanzare_tva' => 'regular_price', 'pret' => 'regular_price', 'pret_tva' => 'regular_price' );
		if ( mro_excel_cu_cost() ) { $ce += array( 'achizitie' => 'cogs_value', wc_tax_enabled() ? 'achizitie_fara' : 'achizitie_tva' => 'cogs_value' ); }
		$cunoscute = array( 'cogs_value', 'sku', 'name', 'regular_price', 'sale_price', 'stock_quantity', 'category_ids', 'images', 'description', 'short_description', 'global_unique_id' ); $u = get_option( 'woocommerce_weight_unit' ); $are = array_flip( array_intersect( $l, $cunoscute ) );
		foreach ( $l as $i => $c ) {
			$a = (string) ( is_int( $i ) ? $antet[ $i ] ?? '' : $i ); if ( strtolower( $a ) !== $c ) { continue; } $k = mro_foaie_ce( $a ); $n = $ce[ $k ] ?? '';
			if ( 'greutate' === $k && preg_match( '/\b(kg|g|gr|grame)\b/i', $a, $m ) && ( 'kg' === strtolower( $m[1] ) ? 'kg' : 'g' ) === $u ) { $n = 'weight'; } if ( $n && ! isset( $are[ $n ] ) ) { $l[ $i ] = $n; $are[ $n ] = 1; }
		}
		return $l;
	}
}
return array(
	'titlu' => 'Import din Excel', 'grup' => 'tehnic', 'descriere' => 'Produse > Importă primește direct fișierul Excel (.xlsx), nu doar CSV. Coloanele cu nume obișnuite, ca „Cod”, „Denumire”, „Preț” sau „Stoc”, se potrivesc singure, iar același fișier încărcat de două ori nu dublează produsele.',
	'porneste' => function () {
		add_filter( 'wp_handle_upload_prefilter', function ( $x ) {
			if ( ! is_admin() || 'product_importer' !== mro_cere( 'page' ) || ! empty( $x['error'] ) || ! is_file( $x['tmp_name'] ?? '' ) ) { return $x; }
			try {
				if ( 'csv' === mro_foaie_fel( $x['tmp_name'] ) && ( mro_cere( 'delimiter' ) || mro_cere( 'character_encoding' ) ) ) { return $x; } // omul a spus el cum e fisierul
				if ( mro_excel_in_csv( $x['tmp_name'] ) ) { $x = array( 'name' => pathinfo( $x['name'], PATHINFO_FILENAME ) . '-mro.csv', 'type' => 'text/csv', 'size' => filesize( $x['tmp_name'] ) ) + $x; }
			} catch ( MRO_Fisier_Gresit $e ) { $x['error'] = $e->getMessage(); }
			return $x;
		}, 20 );
		add_filter( 'woocommerce_product_csv_importer_args', fn( $a ) => mro_excel_al_nostru() ? array( 'delimiter' => ',', 'character_encoding' => 'UTF-8' ) + $a : $a );
		add_filter( 'woocommerce_csv_product_import_mapped_columns', 'mro_excel_potriveste', 20, 2 );
		add_filter( 'woocommerce_product_importer_parsed_data', function ( $d ) { if ( is_array( $d ) && ! empty( $d['name'] ) && empty( $d['id'] ) && empty( $d['sku'] ) && empty( $d['global_unique_id'] ) && 'variation' !== ( $d['type'] ?? '' ) ) { $i = mro_excel_dupa_nume( (string) $d['name'] ); if ( $i ) { $d['id'] = $i; } } return $d; } );

		add_action( 'load-product_page_product_importer', function () {
			add_filter( 'gettext_woocommerce', fn( $t, $o ) => array(
				'Import products from a CSV file' => 'Importă produse din Excel sau CSV', 'Choose a CSV file from your computer:' => 'Fișierul din calculatorul tău:', 'Upload CSV file' => 'Încarcă fișierul', 'Column mapping' => 'Potrivește coloanele', 'Map CSV fields to products' => 'Ce e în fiecare coloană', 'Select fields from your CSV file to map against products fields, or to ignore during import.' => 'Coloanele cu nume obișnuite sunt deja alese. Verifică-le și alege „Nu importa” la cele care nu îți trebuie.',
				'This tool allows you to import (or merge) product data to your store from a CSV or TXT file.' => 'Merge un fișier Excel (.xlsx) sau CSV, cu câte un produs pe rând și cu numele coloanelor sus. Dacă îl încarci de două ori, produsele nu se dublează.',
			)[ $o ] ?? $t, 20, 2 );
			if ( 'upload' === mro_cere( 'step', 'upload' ) ) { add_action( 'admin_footer', function () { ?><script>(function(){const p=document.querySelector('.woocommerce-importer header p');if(p)p.insertAdjacentHTML('beforeend',' <a href="<?php echo esc_js( wp_nonce_url( admin_url( 'admin-post.php?action=mro_excel_model' ), 'mro_excel_model' ) ); ?>">Descarcă un model</a>')})()</script><?php } ); }
		} );
		add_action( 'admin_post_mro_excel_model', function () {
			check_admin_referer( 'mro_excel_model' ); if ( ! current_user_can( 'import' ) && ! current_user_can( 'manage_woocommerce' ) ) { wp_die( 'Nu ai acces.' ); }
			$l = array( array( 'Cod', 'Denumire', 'Preț', 'Preț redus', 'Preț de achiziție', 'Stoc', 'Categorie', 'Descriere', 'Poze', 'Cod de bare' ), array( 'EX-001', 'Produs de exemplu', 120.0, 99.9, 55.0, 10, 'Categorie > Subcategorie', 'Textul de pe pagina produsului.', '', '' ), array( 'EX-002', 'Al doilea produs de exemplu', 45.5, '', '', 3, 'Categorie', '', '', '' ) );
			mro_panou_excel( 'model-produse.xlsx', array( 'Produse' => mro_excel_cu_cost() ? $l : array_map( fn( $r ) => array_values( array_diff_key( $r, array( 4 => 1 ) ) ), $l ) ) );
		} );
	},
);
