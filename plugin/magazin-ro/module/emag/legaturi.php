<?php
/** Legaturile cu restul magazinului: ce porneste trimiterea, sarcinile din fundal, campurile de pe produs, „De făcut azi” si Verificarea. */
defined( 'ABSPATH' ) || exit;
if ( function_exists( 'mro_emag_carlige' ) ) { return; }

/** O data pe zi: contul, ofertele de acolo si tot ce difera de magazin. Lista categoriilor, o data pe saptamana. Daca eMAG tocmai nu raspunde, se incearca iar peste putin, nu a doua zi. */
function mro_emag_zilnic(): void {
	if ( ! MRO_Emag::merge() ) { return; } try { MRO_Emag::leaga(); MRO_Emag::bine( 'cont' ); } catch ( MRO_Curier_Eroare $e ) { $peste = MRO_Emag::rau( $e, 'cont' ); if ( ! is_int( as_next_scheduled_action( 'mro_emag_zi', array(), 'magazin-ro' ) ) ) { as_schedule_single_action( time() + $peste, 'mro_emag_zi', array(), 'magazin-ro' ); } return; }
	mro_emag_citeste(); mro_emag_toate(); mro_emag_curata_dosarul(); $l = get_option( 'mro_emag_lista' ); if ( ( $l['cand'] ?? 0 ) < time() - WEEK_IN_SECONDS ) { mro_emag_lista_citeste(); }
}
/** Contul tocmai s-a scris: legatura se incearca pe loc, iar ofertele si categoriile se citesc in fundal. */
function mro_emag_cont_nou(): array {
	try { $t = MRO_Emag::leaga(); } catch ( MRO_Curier_Eroare $e ) { MRO_Emag::rau( $e, 'cont' ); return array( 0, $e->getMessage() ); }
	foreach ( array( 'mro_emag_citeste' => array( 1 ), 'mro_emag_categorii' => array() ) as $k => $a ) { as_unschedule_all_actions( $k ); as_schedule_single_action( time() + 2, $k, $a, 'magazin-ro' ); } return array( 1, "$t Vezi ofertele în Magazin > " . MRO_Emag::nume() . ', peste un minut.' );
}
function mro_emag_campuri(): array {
	return array(
		'_mro_emag'      => array( 'Se vinde pe eMAG', 'alege', 'Gol = după setarea din Magazin > Funcții.', 'optiuni' => array( '' => 'După setare', 'da' => 'Da', 'nu' => 'Nu' ), 'varianta' => 1 ),
		'_mro_emag_pret' => array( 'Preț pe eMAG', 'numar', 'Cu TVA. Gol = prețul din magazin, cu adaosul din setări.', 'varianta' => 1 ),
		'_mro_emag_nume' => array( 'Numele de pe eMAG', 'text', 'Gol = numele produsului, marca și varianta.', 'varianta' => 1 ),
		'_mro_emag_pnk'  => array( 'Cod PNK', 'text', 'Dacă produsul există deja pe eMAG: codul de la sfârșitul adresei lui, după /pd/. După codul de bare îl găsim singuri.', 'varianta' => 1 ),
		'_mro_emag_cat'  => array( 'ID-ul categoriei eMAG', 'numar', 'Doar dacă produsul nu merge în categoria aleasă în Magazin > eMAG > Categorii.' ),
		'_mro_emag_car'  => array( 'Caracteristici pentru eMAG', 'zona', 'Câte una pe rând: Stil: Scandinav. Mai multe valori se despart cu punct și virgulă. Au întâietate față de atributele produsului.', 'varianta' => 1 ),
	);
}
/** Ce scrie in fila eMAG a produsului: cum stau ofertele lui. */
function mro_emag_stare_html( WC_Product $p ): string {
	if ( ! $p->get_id() || ! mro_emag_are_tabel() ) { return ''; } if ( ! mro_emag_pornit() ) { return 'Sincronizarea nu e pornită. <a href="' . esc_url( mro_emag_url() ) . '">Magazin &gt; ' . esc_html( MRO_Emag::nume() ) . '</a>'; } $h = array();
	foreach ( $p->is_type( 'variable' ) ? array_filter( array_map( 'wc_get_product', $p->get_children() ) ) : array( $p ) as $v ) {
		$r = mro_emag_a_produsului( $v->get_id() ); $nu = mro_emag_de_ce_nu( $v ); list( $fel, $t ) = $r ? mro_emag_cum( $r ) : array( '', '' === $nu ? 'Nu e pe ' . MRO_Emag::nume() . '.' : $nu ); $u = $r ? mro_emag_link( (string) $r->pnk ) : ''; if ( $r && '' !== $nu ) { $t = "$nu $t"; }
		$h[] = ( $v === $p ? '' : '<strong>' . esc_html( implode( ', ', array_filter( array_map( fn( $a ) => $a[2] ? implode( ' ', $a[1] ) : '', mro_emag_atribute( $v ) ) ) ) ) . ':</strong> ' ) . '<span' . ( 'rau' === $fel ? ' style="color:#b32d2e"' : '' ) . '>' . esc_html( $t ) . '</span>' . ( $u ? ' <a href="' . esc_url( $u ) . '" target="_blank" rel="noopener">Vezi pe eMAG</a>' : '' );
	}
	return implode( '<br>', array_slice( $h, 0, 60 ) );
}

function mro_emag_carlige(): void {
	// Ce se schimba in magazin.
	foreach ( array( 'woocommerce_new_product', 'woocommerce_update_product', 'woocommerce_new_product_variation', 'woocommerce_update_product_variation', 'woocommerce_product_set_stock_status', 'woocommerce_variation_set_stock_status' ) as $h ) { add_action( $h, fn( $id ) => mro_emag_atinge( (int) $id ) ); }
	foreach ( array( 'woocommerce_product_set_stock', 'woocommerce_variation_set_stock' ) as $h ) { add_action( $h, fn( $p ) => $p instanceof WC_Product ? mro_emag_atinge( $p->get_id() ) : null ); }
	foreach ( array( 'trashed_post', 'untrashed_post', 'before_delete_post' ) as $h ) { add_action( $h, fn( $id ) => in_array( get_post_type( $id ), array( 'product', 'product_variation' ), true ) ? mro_emag_atinge( (int) $id ) : null ); }
	foreach ( array( 'trashed_post', 'before_delete_post' ) as $h ) { add_action( $h, fn( $id ) => in_array( get_post_type( $id ), array( 'product', 'product_variation' ), true ) ? mro_emag_fara_pereche( (int) $id ) : null ); }
	// O ciorna adusa de pe eMAG se leaga cand o publici. Pe eMAG isi tine pretul de acolo, daca nu ai scris tu altul: adaosul din setari ar veni inca o data peste el.
	add_action( 'transition_post_status', function ( $nou, $vechi, $post ) { $id = 'publish' === $nou && 'publish' !== $vechi && 'product' === $post->post_type ? (int) get_post_meta( $post->ID, '_mro_emag_adus', true ) : 0; if ( ! $id || ! mro_emag_are_tabel() ) { return; } add_action( 'woocommerce_after_product_object_save', function ( $p ) use ( $id, $post ) { $r = $p->get_id() === $post->ID ? mro_emag_oferta( $id ) : null; if ( $r && ! (int) $r->produs && (int) $r->propus === $post->ID ) { delete_post_meta( $post->ID, '_mro_emag_adus' ); mro_emag_leaga( $r, ! mro_camp_numar( $p, '_mro_emag_pret' ) ); mro_emag_programeaza(); } } ); }, 10, 3 );
	add_action( 'delete_attachment', function ( $id ) { $c = (string) get_post_meta( $id, '_mro_emag_jpg', true ); $f = wp_upload_dir( null, false )['basedir'] . "/$c"; if ( $c && is_file( $f ) ) { wp_delete_file( $f ); } } );

	// Sarcinile din fundal.
	add_action( 'mro_emag_trimite', fn() => mro_emag_trimite() ); add_action( 'mro_emag_citeste', fn( $p = 1 ) => mro_emag_citeste( max( 1, (int) $p ) ) ); add_action( 'mro_emag_aduce', fn( $l ) => mro_emag_aduce( array_map( 'intval', (array) $l ) ) ); add_action( 'mro_emag_categorii', fn() => mro_emag_lista_citeste() );
	mro_cron( 'mro_emag_des', 'mro_15min' ); add_action( 'mro_emag_des', function () { mro_emag_comenzi(); mro_emag_compara(); } ); mro_cron( 'mro_emag_zi', 'daily' ); add_action( 'mro_emag_zi', fn() => mro_emag_zilnic() );
	add_action( 'update_option_mro_setari', function ( $v, $n ) {
		$v = (array) ( $v['emag'] ?? array() ); $n = (array) ( $n['emag'] ?? array() ); if ( $v === $n ) { return; } $c = fn( $x ) => array_intersect_key( $x, array_flip( array( 'platforma', 'utilizator', 'parola' ) ) ); if ( $c( $v ) === $c( $n ) ) { mro_emag_compara(); return; }
		delete_option( 'mro_emag_stare' ); if ( MRO_Emag::merge() && did_action( 'admin_post_mro_salveaza' ) ) { set_transient( 'mro_emag_rezultat', mro_emag_cont_nou(), 5 * MINUTE_IN_SECONDS ); }
	}, 20, 2 );
	add_action( 'admin_notices', function () { $r = 'toplevel_page_magazin-ro' === ( get_current_screen()->id ?? '' ) ? get_transient( 'mro_emag_rezultat' ) : null; if ( $r ) { delete_transient( 'mro_emag_rezultat' ); echo '<div class="notice notice-' . ( $r[0] ? 'success' : 'error' ) . '"><p>' . esc_html( $r[1] ) . '</p></div>'; } } );

	// In politica de confidentialitate: clientul de pe eMAG nu ne-a dat noua datele, deci trebuie sa afle de aici de unde le avem.
	add_shortcode( 'emag', fn() => MRO_Emag::are_cont() ? '<p>' . esc_html( 'Dacă ai comandat de la noi prin ' . MRO_Emag::nume() . ', primim de acolo numele, telefonul, adresa și produsele alese, ca să ți le trimitem și să facem factura. Înapoi trimitem starea comenzii, AWB-ul și factura. De contul tău de acolo răspund ei, după regulile lor.' ) . '</p>' : '' );

	// Comenzile si panoul.
	mro_emag_porneste_raspunsul(); mro_emag_porneste_caseta(); mro_emag_porneste_awb();
	mro_fisa( 'emag', array( 'fila' => 'eMAG', 'titlu' => 'eMAG', 'nota' => '', 'stare' => 'mro_emag_stare_html', 'campuri' => mro_emag_campuri() ) ); if ( is_admin() ) { mro_emag_porneste_pagina(); mro_emag_porneste_lista(); }
	add_filter( 'mro_de_facut', function ( $l ) {
		if ( ! mro_emag_pornit() ) { return $l; } $s = MRO_Emag::stare(); $n = MRO_Emag::nume(); $l[] = array( mro_emag_cate( 'probleme' ), "produs are o problemă pe $n", "produse au probleme pe $n", 'admin.php?page=mro-emag&ce=probleme' );
		$ce = array( 'comenzi' => 'nu dă comenzile', 'oferte' => 'nu primește prețurile și stocurile', 'retururi' => 'nu dă retururile' )[ 1 === count( $s['ce'] ) ? $s['ce'][0] : '' ] ?? 'nu primește stocurile și nu dă comenzile'; $l[] = array( $s['problema'] && $s['de_la'] < time() - 2 * HOUR_IN_SECONDS ? 1 : 0, "legătură nu merge de două ore: $n $ce", '', 'admin.php?page=mro-emag' );
		$l[] = array( count( mro_emag_neintrate() ), "comandă de pe $n nu a putut intra în magazin", "comenzi de pe $n nu au putut intra în magazin", 'admin.php?page=mro-emag' ); return $l;
	} );
	add_filter( 'mro_verificare', function ( $l ) {
		$s = MRO_Emag::stare(); $n = MRO_Emag::nume(); $cont = MRO_Emag::are_cont(); $rau = mro_emag_cate( 'probleme' ); $nu = count( mro_emag_neintrate() );
		$l[] = mro_rand( 'eMAG', array( $cont ? '' : "Lipsesc utilizatorul și parola contului de vânzător $n.", MRO_Emag::merge() ? $s['problema'] : '', $nu && mro_emag_pornit() ? mro_cate( $nu, 'comandă nu a putut intra în magazin.', 'comenzi nu au putut intra în magazin.' ) : '', 'RON' === get_woocommerce_currency() ? '' : 'Magazinul nu vinde în lei, iar prețurile pleacă spre eMAG în lei.', $cont && ! $s['problema'] && ! mro_emag_pornit() ? "Sincronizarea cu $n nu e pornită. Vezi întâi diferențele, apoi apasă „Pornește sincronizarea”." : '' ), 'Prețurile, stocurile și comenzile merg. ' . ( mro_emag_cate( 'active' ) ? 'Se vând ' . mro_cate( mro_emag_cate( 'active' ), 'produs', 'produse' ) . '.' : '' ), 'lansare', 'admin.php?page=mro-emag' );
		if ( $rau ) { global $wpdb; $l[] = mro_rand( 'Produsele de pe eMAG', array( mro_cate( $rau, 'produs are o problemă.', 'produse au probleme.' ) ), '', 'lansare', 'admin.php?page=mro-emag&ce=probleme', array_map( fn( $r ) => $r->nume . ': ' . mro_emag_cum( $r )[1], $wpdb->get_results( 'SELECT * FROM ' . mro_emag_tabel() . ' WHERE ' . mro_emag_unde( 'probleme' ) . ' LIMIT 5' ) ) ); } // phpcs:ignore
		if ( ! mro_emag_pornit() || ! mro_set( 'emag', 'comenzi' ) ) { return $l; } $l[] = mro_rand( 'AWB-ul prin eMAG', array( preg_match( '/\d{8,}/', preg_replace( '/\D/', '', mro_firma( 'telefon' ) ) ) ? '' : 'Lipsește telefonul firmei, pe care îl cere curierul. Scrie-l în Magazin > Funcții > Datele firmei.', empty( MRO_Emag::cont()['adrese'] ) ? 'Contul de vânzător nu are o adresă de ridicare. Adaug-o acolo.' : '' ), 'Se face din comandă.', 'lansare', 'admin.php?page=mro-emag' );
		$p = get_post( (int) ( get_option( 'mro_pagini', array() )['confidentialitate'] ?? 0 ) ); if ( $p ) { $l[] = mro_rand( 'eMAG, în politica de confidențialitate', array( preg_match( '/\[emag\]|' . preg_quote( $n, '/' ) . '/iu', $p->post_content ) ? '' : "Politica nu spune că primești datele clienților de pe $n. Pune în ea [emag]: textul se scrie singur." ), 'E pomenit.', 'lansare', get_edit_post_link( $p, 'raw' ) ?? '' ); } return $l;
	} );
}
