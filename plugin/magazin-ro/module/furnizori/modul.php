<?php
/**
 * Fisierele de la furnizori: preturi si stoc, dupa coloanele alese o singura data. Potrivirea si calculul sunt in calcul.php, aducerea fisierului si
 * scrierea in produse in lucru.php, paginile in pagina.php. Prima oara vezi lista schimbarilor si o aplici tu; apoi poate merge singur, in fiecare noapte.
 */
defined( 'ABSPATH' ) || exit;
foreach ( array( 'calcul', 'lucru' ) as $f ) { require_once __DIR__ . "/$f.php"; }
return array(
	'titlu' => 'Prețuri și stoc de la furnizori', 'grup' => 'tehnic', 'descriere' => 'În Magazin > Furnizori încarci lista furnizorului, în Excel sau CSV, sau pui linkul către ea. Îi arăți o dată ce e în fiecare coloană, iar magazinul ține minte. Vezi ce prețuri și stocuri se schimbă înainte să apeși; de la un link, se poate face singur în fiecare noapte.',
	'setari' => array(
		'salt'    => array( 'eticheta' => 'Un preț care sare cu mai mult de atât (%) te întreabă pe tine', 'tip' => 'numar', 'implicit' => 30, 'pas' => '1', 'ajutor' => 'Prinde o virgulă pusă greșit în fișierul furnizorului.' ),
		'in_stoc' => array( 'eticheta' => 'Câte bucăți pun dacă furnizorul scrie doar „în stoc”', 'tip' => 'numar', 'implicit' => 5, 'pas' => '1' ),
		'tva'     => array( 'eticheta' => 'TVA-ul furnizorului, în %, dacă firma ta nu e plătitoare', 'tip' => 'numar', 'implicit' => 21, 'pas' => '1', 'ajutor' => 'Se adaugă la prețurile de cumpărare scrise fără TVA. O firmă plătitoare folosește cota fiecărui produs.' ),
	),
	'activare' => function () { if ( ! wp_next_scheduled( 'mro_furnizori_zilnic' ) ) { wp_schedule_event( ( new DateTimeImmutable( 'tomorrow 04:10', wp_timezone() ) )->getTimestamp(), 'daily', 'mro_furnizori_zilnic' ); } },
	'porneste' => function () {
		add_action( 'mro_furnizori_zilnic', function () { $n = 0; foreach ( mro_furnizori() as $id => $f ) { if ( ! empty( $f['link'] ) && ! empty( $f['reguli']['zilnic'] ) ) { as_schedule_single_action( time() + 60 * $n++, 'mro_furnizor_zi', array( $id ), 'magazin-ro' ); } } } );
		add_action( 'mro_furnizor_zi', 'mro_furnizor_zi', 10, 2 ); add_action( 'mro_furnizor_continua', 'mro_furnizor_continua' );
		add_filter( 'mro_de_facut', function ( $l ) {
			$rau = array(); foreach ( mro_furnizori() as $id => $f ) { $s = mro_furnizor_stare( $id ); if ( ! empty( $s['problema'] ) ) { $rau[ $id ] = "{$f['nume']}: {$s['problema']}"; } $l[] = array( (int) ( $s['de_confirmat'] ?? 0 ), 'preț de confirmat', 'prețuri de confirmat', "admin.php?page=mro-furnizori&id=$id&vezi=1", "de la {$f['nume']}" ); }
			$l[] = array( count( $rau ), 'furnizor neactualizat', 'furnizori neactualizați', 'admin.php?page=mro-furnizori' . ( 1 === count( $rau ) ? '&id=' . key( $rau ) : '' ), implode( ' ', $rau ) ); return $l;
		} );

		// Codul de la furnizor, daca e altul decat al tau, si furnizorul de care tine produsul.
		add_filter( 'mro_csv', fn( $c ) => $c + array( '_mro_cod_furnizor' => array( 'Cod furnizor' ) ) );
		$campuri = function ( WC_Product $p, string $s = '', string $rand = '' ) {
			$l = array_map( fn( $f ) => $f['nume'], mro_furnizori() ); if ( ! $l || ! current_user_can( 'manage_woocommerce' ) ) { return; }
			woocommerce_wp_select( array( 'id' => "_mro_furnizor$s", 'label' => 'Furnizor', 'options' => array( '' => 'Niciunul' ) + $l, 'value' => (string) $p->get_meta( '_mro_furnizor' ), 'wrapper_class' => $rand ? "$rand form-row-first" : '', 'desc_tip' => true, 'description' => 'Doar fișierul lui schimbă prețul și stocul.' ) );
			woocommerce_wp_text_input( array( 'id' => "_mro_cod_furnizor$s", 'label' => 'Codul de la furnizor', 'value' => (string) $p->get_meta( '_mro_cod_furnizor' ), 'wrapper_class' => $rand ? "$rand form-row-last" : '', 'desc_tip' => true, 'description' => 'Doar dacă e altul decât codul produsului.' ) );
		};
		$pune = function ( WC_Product $p, string $s = '' ) { if ( ! isset( $_POST[ "_mro_cod_furnizor$s" ] ) || ! current_user_can( 'manage_woocommerce' ) ) { return; } $p->update_meta_data( '_mro_cod_furnizor', mro_cere( "_mro_cod_furnizor$s" ) ); $f = absint( mro_cere( "_mro_furnizor$s" ) ); if ( $f ) { $p->update_meta_data( '_mro_furnizor', $f ); } else { $p->delete_meta_data( '_mro_furnizor' ); } }; // phpcs:ignore
		add_action( 'woocommerce_product_options_sku', function () use ( $campuri ) { $p = wc_get_product( get_the_ID() ); if ( $p ) { $campuri( $p ); } } ); add_action( 'woocommerce_admin_process_product_object', fn( $p ) => $pune( $p ) );
		add_action( 'woocommerce_variation_options', function ( $i, $d, $v ) use ( $campuri ) { $p = wc_get_product( $v->ID ); if ( $p ) { echo '<div style="clear:both">'; $campuri( $p, "_$i", 'form-row' ); echo '</div>'; } }, 20, 3 ); add_action( 'woocommerce_admin_process_variation_object', fn( $p, $i ) => $pune( $p, "_$i" ), 10, 2 );
		if ( is_admin() ) { require_once __DIR__ . '/pagina.php'; mro_furnizori_porneste_pagina(); }
	},
);
