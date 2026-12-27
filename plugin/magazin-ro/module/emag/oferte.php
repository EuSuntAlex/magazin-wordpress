<?php
/**
 * Preturile si stocurile, din magazin spre eMAG. Tabelul mro_emag are cate un rand pentru fiecare oferta de acolo si pentru fiecare produs care asteapta sa ajunga
 * acolo: „produs” e produsul sau varianta din magazin (0 cat timp e doar pe eMAG), „propus” e cel cu care se potriveste, pana il legi tu. „de_trimis” creste la
 * fiecare schimbare si se face zero doar daca nu s-a mai schimbat nimic cat timp pleca; „trimis” e semnul ultimelor valori primite de eMAG.
 */
defined( 'ABSPATH' ) || exit;
if ( function_exists( 'mro_emag_tabel' ) ) { return; }

function mro_emag_tabel(): string { global $wpdb; return $wpdb->prefix . 'mro_emag'; }
function mro_emag_are_tabel(): bool { global $wpdb; static $are = false; return $are = $are || $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( mro_emag_tabel() ) ) ); }
/** Oferta cu numarul ei de pe eMAG sau cea a unui produs din magazin. */
function mro_emag_oferta( int $id ): ?object { global $wpdb; return $id ? $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . mro_emag_tabel() . ' WHERE id=%d', $id ) ) : null; } // phpcs:ignore
function mro_emag_a_produsului( int $produs ): ?object { global $wpdb; return $produs && mro_emag_are_tabel() ? $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . mro_emag_tabel() . ' WHERE produs=%d', $produs ) ) : null; } // phpcs:ignore
function mro_emag_scrie( int $id, array $v ): void { global $wpdb; $wpdb->update( mro_emag_tabel(), $v, array( 'id' => $id ) ); }

/** Sincronizarea merge doar dupa ce ai vazut diferentele si ai pornit-o din Magazin > eMAG. */
function mro_emag_pornit(): bool { return (int) get_option( 'mro_emag_pornit' ) > 0 && MRO_Emag::merge() && MRO_Emag::cont(); }
/** Alt cont: ofertele celui vechi nu mai au ce cauta aici. Comenzile aduse raman. */
function mro_emag_uita(): void { global $wpdb; if ( mro_emag_are_tabel() ) { $wpdb->query( 'TRUNCATE ' . mro_emag_tabel() ); } foreach ( array( 'pornit', 'citit', 'semn', 'comenzi_cand', 'lista', 'retururi', 'neintrate' ) as $k ) { delete_option( "mro_emag_$k" ); } delete_transient( 'mro_emag_lista_rau' ); } // phpcs:ignore

/* ---- Ce se vinde acolo si cu cat ---- */

/** Produsul de baza al unei variante, altfel chiar el. */
function mro_emag_baza( WC_Product $p ): ?WC_Product { $b = $p->is_type( 'variation' ) ? wc_get_product( $p->get_parent_id() ) : $p; return $b ?: null; }
/** De ce nu se poate vinde pe eMAG, orice ai alege; '' daca se poate. */
function mro_emag_de_ce_nu( WC_Product $p ): string {
	$b = mro_emag_baza( $p ); if ( ! $b || ! $b->is_type( array( 'simple', 'variable' ) ) ) { return 'Pe eMAG ajung doar produsele simple și variantele.'; } if ( 'yes' === $b->get_meta( '_mro_card' ) ) { return 'Cardurile cadou se vând doar în magazin.'; } if ( $p->is_virtual() ) { return 'Produsele care nu se livrează nu se vând pe eMAG.'; }
	if ( ! mro_camp_numar( $p, '_mro_emag_pret' ) && function_exists( 'mro_oferta_ceruta' ) && mro_activ( 'cerere-oferta' ) && mro_oferta_ceruta( $p ) ) { return 'Se vinde doar cu cerere de ofertă. Ca să ajungă pe eMAG, scrie-i un preț pentru eMAG.'; }
	$x = mro_activ( 'comanda-minima' ) ? max( (int) $b->get_meta( '_mro_min' ), (int) $b->get_meta( '_mro_pas' ) ) : 0; if ( $x > 1 && ! mro_camp_numar( $p, '_mro_emag_pret' ) ) { return 'În magazin se vinde de la ' . mro_cate( $x, 'bucată', 'bucăți' ) . ', iar pe eMAG se poate cumpăra și una. Dacă e bine așa, scrie-i un preț pentru eMAG.'; }
	return function_exists( 'mro_pers_cere' ) && mro_activ( 'personalizare' ) && mro_pers_cere( $b ) ? 'Are un câmp de personalizare obligatoriu, iar pe eMAG clientul nu are unde să îl completeze.' : '';
}
function mro_emag_vandut( WC_Product $p ): bool {
	$b = mro_emag_baza( $p ); if ( ! $b || $p->is_type( 'variable' ) || 'publish' !== $p->get_status() || 'publish' !== $b->get_status() ) { return false; } $a = mro_camp( $p, '_mro_emag' );
	return ( 'da' === $a || ( 'nu' !== $a && 'toate' === mro_set( 'emag', 'ce' ) && 'hidden' !== $b->get_catalog_visibility() ) ) && '' === mro_emag_de_ce_nu( $p );
}
/** Cota de TVA a produsului, in procente; 0 la o firma neplatitoare. */
function mro_emag_tva( WC_Product $p ): float { return wc_tax_enabled() && $p->is_taxable() ? (float) array_sum( array_column( WC_Tax::get_base_tax_rates( $p->get_tax_class() ), 'rate' ) ) : 0.0; }
/** Cota pe care o are oferta acum pe eMAG; null cand nu o stim. */
function mro_emag_tva_lor( object $r ): ?float { $x = MRO_Emag::cont()['tva'][ (int) $r->tva ] ?? null; return null === $x ? null : (float) $x; }
/** Pretul de pe eMAG, cu TVA: [pretul, pretul vechi taiat sau 0]. Cel scris pe produs e intocmai; altfel, cel din magazin cu adaosul din setari. */
function mro_emag_pret( WC_Product $p ): array {
	$x = (float) mro_camp_numar( $p, '_mro_emag_pret' ); if ( $x > 0 ) { return array( round( $x, 2 ), 0.0 ); } $f = 1 + max( -90, (float) mro_set( 'emag', 'adaos' ) ) / 100; if ( ! wc_prices_include_tax() ) { $f *= 1 + mro_emag_tva( $p ) / 100; }
	list( $acum, $intreg ) = mro_ca_vitrina( fn() => array( (float) $p->get_price(), (float) $p->get_regular_price() ) ); if ( ! mro_set( 'emag', 'reduceri' ) ) { $acum = max( $acum, (float) $p->get_regular_price( 'edit' ) ); $intreg = 0.0; }
	$rot = fn( float $v ) => match ( (string) mro_set( 'emag', 'rotunjire' ) ) { '99' => floor( round( $v, 2 ) ) + 0.99, 'leu' => ceil( round( $v, 2 ) ), default => round( $v, 2 ) }; if ( $acum <= 0 ) { return array( 0.0, 0.0 ); }
	$a = $rot( $acum * $f ); $i = $intreg > $acum ? $rot( $intreg * $f ) : 0.0; return array( $a, $i > $a ? $i : 0.0 );
}
function mro_emag_stoc( WC_Product $p ): int {
	if ( apply_filters( 'mro_comenzi_oprite', false ) || ! $p->is_in_stock() || 'onbackorder' === $p->get_stock_status() ) { return 0; } $d = mro_activ( 'precomanda' ) ? mro_camp( $p, '_mro_precomanda' ) : ''; if ( $d && strtotime( $d ) > time() ) { return 0; } // ce nu a sosit inca nu se poate preda curierului
	return min( 65535, max( 0, $p->managing_stock() ? (int) floor( (float) $p->get_stock_quantity() ) - max( 0, (int) mro_set( 'emag', 'rezerva' ) ) : (int) mro_set( 'emag', 'nenumarat' ) ) );
}
/** In cate zile dai coletul curierului: cea mai mica valoare primita de eMAG care iti ajunge. null = nu ai scris nimic, iar oferta era deja acolo: raman zilele din contul lor. */
function mro_emag_pregatire( WC_Product $p, bool $era_acolo = false ): ?int {
	$z = (string) mro_set( 'emag', 'pregatire' ); $merge = mro_activ( 'livrare-estimata' ); $x = $merge ? mro_camp( $p, '_mro_pregatire' ) : ''; if ( $era_acolo && '' === $z && '' === $x ) { return null; }
	$z = '' === $z ? 1 : max( 0, (int) $z ); if ( $merge ) { $z = max( $z, (int) ( '' === $x ? mro_set( 'livrare-estimata', 'pregatire' ) : $x ) ); }
	$l = MRO_Emag::cont()['timpi'] ?? array(); foreach ( $l as $t ) { if ( $t >= $z ) { return (int) $t; } } return $l ? (int) end( $l ) : min( 255, $z );
}
/**
 * Ce pleaca la eMAG pentru un produs. „date” sunt campurile lor, „semn” spune daca s-a schimbat ceva fata de ultima data, „tine” e ce scriem in tabel dupa ce il
 * primesc. Intoarce un text cand nu se poate trimite. Un pret taiat nu se poate sterge la eMAG, iar daca ramane sub cel nou il refuza: cand reducerea din magazin
 * s-a terminat, revine cel pus de vanzator pe eMAG (prp_lor) sau pleaca unul cu un ban peste pret. Cel al vanzatorului nu se atinge cat timp magazinul nu are o reducere.
 */
function mro_emag_valori( WC_Product $p, object $r ) {
	if ( 'RON' !== get_option( 'woocommerce_currency' ) ) { return MRO_Emag::nume() . ' primește doar prețuri în lei, iar magazinul e în altă monedă.'; }
	list( $pret, $intreg ) = mro_emag_pret( $p ); if ( $pret <= 0 ) { return 'Nu are preț.'; } $cota = mro_emag_tva( $p ); $x = mro_emag_tva_lor( $r ); $tva = null !== $x && abs( $x - $cota ) < 0.01 ? (int) $r->tva : 0; foreach ( $tva ? array() : MRO_Emag::cont()['tva'] ?? array() as $id => $c ) { if ( abs( $c - $cota ) < 0.01 ) { $tva = $id; } }
	if ( ! $tva ) { return 'Contul ' . MRO_Emag::nume() . ' nu are cota de TVA de ' . wc_format_localized_decimal( $cota ) . '%. Verifică taxa produsului.'; } $net = fn( float $x ) => round( $x / ( 1 + $cota / 100 ), 4 ); $n = $net( $pret ); $stoc = mro_emag_stoc( $p ); $zile = mro_emag_pregatire( $p, (int) $r->pe_emag && ! (int) $r->facut );
	$pus = (int) $r->prp_pus; $lor = $pus ? (float) $r->prp_lor : (float) $r->prp; $prp = 0; $taiat = array(); if ( $intreg > 0 ) { $prp = $net( $intreg ); } elseif ( $pus && $lor > $n ) { $prp = $lor; $taiat = array( 'prp' => $lor, 'prp_pus' => 0 ); } elseif ( (float) $r->prp > 0 && ( $pus || $lor <= $n ) ) { $prp = round( $n + 0.01, 4 ); }
	if ( $prp && ! $taiat ) { $taiat = array( 'prp' => $prp, 'prp_pus' => 1, 'prp_lor' => $lor ); }
	$d = array( 'id' => (int) $r->id, 'sale_price' => $n ) + ( $prp ? array( 'recommended_price' => $prp ) : array() ); $min = (float) $r->minim; $max = (float) $r->maxim; if ( $min <= 0 || $n < $min || $n > $max ) { $min = round( $n * 0.5, 4 ); $max = round( $n * 2, 4 ); $d += array( 'min_sale_price' => $min, 'max_sale_price' => $max ); }
	return array( 'date' => $d + array( 'vat_id' => $tva, 'stock' => array( array( 'warehouse_id' => 1, 'value' => $stoc ) ), 'status' => 1 ) + ( null === $zile ? array() : array( 'handling_time' => array( array( 'warehouse_id' => 1, 'value' => $zile ) ) ) ), 'semn' => md5( (string) wp_json_encode( array( $pret, $intreg, $tva, $stoc, $zile ) ) ), 'tine' => array( 'pret' => $n, 'minim' => $min, 'maxim' => $max, 'stoc' => $stoc, 'stare' => 1 ) + $taiat );
}

/* ---- Ce s-a schimbat ---- */

function mro_emag_programeaza( int $peste = 40 ): void { if ( mro_emag_pornit() && function_exists( 'as_schedule_single_action' ) && ! is_int( as_next_scheduled_action( 'mro_emag_trimite', array(), 'magazin-ro' ) ) ) { as_schedule_single_action( time() + $peste, 'mro_emag_trimite', array(), 'magazin-ro' ); } }
/** Un produs sau o varianta s-a schimbat: randul ei asteapta sa plece. Un produs nou bifat primeste acum randul lui. Trece pe aici si stocul unei comenzi: orice s-ar strica, comanda clientului merge mai departe. */
function mro_emag_atinge( int $id ): void { if ( $id && mro_emag_pornit() ) { MRO_Emag::incearca( "produsul $id", fn() => mro_emag_pe_lista( $id ) ); } }
function mro_emag_pe_lista( int $id ): void {
	global $wpdb; $p = wc_get_product( $id ); $ids = $p && $p->is_type( 'variable' ) ? array_merge( array( $id ), array_map( 'intval', $p->get_children() ) ) : array( $id );
	$n = (int) $wpdb->query( 'UPDATE ' . mro_emag_tabel() . ' SET de_trimis=de_trimis+1 WHERE produs IN (' . implode( ',', $ids ) . ')' ); // phpcs:ignore
	foreach ( $p ? $ids : array() as $i ) { $x = $i === $id ? $p : wc_get_product( $i ); if ( $x && mro_emag_vandut( $x ) && ! mro_emag_a_produsului( $i ) ) { $n += mro_emag_rand_nou( $x ) ? 1 : 0; } } if ( $n ) { mro_emag_programeaza(); }
}
/** Randul unui produs care nu e inca pe eMAG. Numarul lui acolo e id-ul din magazin, daca nu l-a luat alta oferta. */
function mro_emag_rand_nou( WC_Product $p ): int {
	global $wpdb; $t = mro_emag_tabel(); $id = $p->get_id(); if ( $id > 16777215 || mro_emag_oferta( $id ) ) { $id = (int) $wpdb->get_var( "SELECT MAX(id) FROM $t" ) + 1; } if ( $id > 16777215 ) { return 0; } // phpcs:ignore
	return $wpdb->insert( $t, array( 'id' => $id, 'produs' => $p->get_id(), 'nume' => mb_substr( $p->get_name(), 0, 250 ), 'cod' => mro_emag_cod( $p ), 'de_trimis' => 1 ) ) ? $id : 0;
}
/** Codul trimis la eMAG: SKU-ul, fara spatii, virgule si punct si virgula, cel mult 25 de semne. O varianta fara codul ei nu il ia pe al produsului: trebuie sa fie unic. */
function mro_emag_cod( WC_Product $p ): string { return substr( (string) preg_replace( '/[\s,;]+/', '', $p->get_sku( 'edit' ) ), 0, 25 ) ?: 'P' . $p->get_id(); }

/** Produsele alese care nu au inca rand; cele fara oferta pe eMAG care nu se mai vand ies din tabel. */
function mro_emag_aduna(): void {
	global $wpdb; if ( ! mro_emag_pornit() ) { return; } $t = mro_emag_tabel(); $toate = 'toate' === mro_set( 'emag', 'ce' );
	$ids = $wpdb->get_col( "SELECT p.ID FROM $wpdb->posts p LEFT JOIN $t e ON e.produs=p.ID" . ( $toate ? '' : " JOIN $wpdb->postmeta m ON m.meta_key='_mro_emag' AND m.meta_value='da' AND m.post_id IN (p.ID, p.post_parent)" ) . " WHERE e.id IS NULL AND p.post_type IN ('product','product_variation') AND p.post_status='publish' GROUP BY p.ID ORDER BY p.ID" ); // phpcs:ignore
	foreach ( $ids as $i => $id ) { MRO_Emag::incearca( "produsul $id", function () use ( $id ) { $p = wc_get_product( (int) $id ); if ( $p && mro_emag_vandut( $p ) ) { mro_emag_rand_nou( $p ); } } ); if ( 199 === $i % 200 && wp_cache_supports( 'flush_runtime' ) ) { wp_cache_flush_runtime(); } }
	foreach ( $wpdb->get_results( "SELECT id, produs FROM $t WHERE pe_emag=0" ) as $r ) { MRO_Emag::incearca( "produsul {$r->produs}", function () use ( $r, $t, $wpdb ) { $p = wc_get_product( (int) $r->produs ); if ( ! $p || ! mro_emag_vandut( $p ) ) { $wpdb->delete( $t, array( 'id' => $r->id ) ); } } ); } // phpcs:ignore
}
/** Tot ce e legat se mai socoteste o data; pleaca doar ce difera. */
function mro_emag_toate(): void { global $wpdb; if ( ! mro_emag_pornit() ) { return; } mro_emag_aduna(); $wpdb->query( 'UPDATE ' . mro_emag_tabel() . ' SET de_trimis=de_trimis+1 WHERE produs>0' ); update_option( 'mro_emag_semn', mro_emag_semn(), false ); mro_emag_programeaza(); } // phpcs:ignore
/** Ce schimba toate ofertele deodata, fara sa se salveze vreun produs: setarile de aici, promotiile zilei, vacanta, zilele de pregatire, taxele. */
function mro_emag_semn(): string {
	$s = (array) get_option( 'mro_setari', array() ); $e = array_intersect_key( (array) ( $s['emag'] ?? array() ), array_flip( array( 'platforma', 'ce', 'adaos', 'rotunjire', 'reduceri', 'rezerva', 'nenumarat', 'pregatire', 'garantie', 'brand', 'valori', 'continut' ) ) );
	return md5( (string) wp_json_encode( array( $e, function_exists( 'mro_promotii' ) && mro_activ( 'promotii' ) ? mro_promotii() : '', (bool) apply_filters( 'mro_comenzi_oprite', false ), mro_activ( 'livrare-estimata' ) ? mro_set( 'livrare-estimata', 'pregatire' ) : '', wc_tax_enabled(), get_option( 'mro_emag_categorii' ), MRO_Emag::cont()['tva'] ?? '' ) ) );
}
function mro_emag_compara(): void { if ( mro_emag_pornit() && mro_emag_semn() !== get_option( 'mro_emag_semn' ) ) { mro_emag_toate(); } }

/* ---- Trimiterea ---- */

/** Trimite ce asteapta: intai preturile si stocurile, apoi produsele noi. Daca eMAG nu raspunde, tot ce nu a plecat ramane pe lista si se incearca mai tarziu. */
function mro_emag_trimite( int $secunde = 200 ): void {
	global $wpdb; if ( ! mro_emag_pornit() ) { return; } $pana = time() + $secunde; if ( (int) get_option( 'mro_emag_comenzi_cand' ) < time() - MINUTE_IN_SECONDS ) { mro_emag_comenzi(); } // intai ce s-a vandut acolo intre timp: altfel stocul trimis ar pune bucata aceea la loc
	if ( ! mro_zavor( 'mro_emag_lucru', 10 * MINUTE_IN_SECONDS ) ) { mro_emag_programeaza( 90 ); return; } $t = mro_emag_tabel(); $iar = 0; $vazute = array(); $era = MRO_Emag::$ajunse; wc_set_time_limit( 600 );
	try {
		foreach ( array( array( 1, MRO_Emag::BUCATA, 'mro_emag_trimite_bucata' ), array( 0, 10, 'mro_emag_publica' ) ) as list( $pe, $cate, $f ) ) {
			while ( ! $iar && $l = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $t WHERE de_trimis>0 AND pe_emag=%d ORDER BY id LIMIT %d", $pe, $cate ) ) ) { // phpcs:ignore
				$l = array_filter( $l, function ( $r ) use ( &$vazute ) { $vazute[ $r->id ] = ( $vazute[ $r->id ] ?? 0 ) + 1; return $vazute[ $r->id ] <= 3; } ); if ( ! $l ) { break; } // un rand schimbat mereu nu ne tine aici la nesfarsit
				// Cat pleaca preturile, clientii cumpara prin alte procese: un rand schimbat intre timp nu se judeca dupa stocul vechi, altfel pe eMAG s-ar vinde o bucata care nu mai e.
				mro_proaspat( ...array_map( 'intval', array_column( $l, 'produs' ) ) ); $f( $l ); if ( time() > $pana ) { $iar = 5; }
			}
		}
		// Daca nu a avut ce trimite, o problema mai veche nu a trecut: o citire spune daca merge iar.
		if ( MRO_Emag::$ajunse > $era ) { MRO_Emag::bine( 'oferte' ); } elseif ( in_array( 'oferte', MRO_Emag::stare()['ce'], true ) && ! is_int( as_next_scheduled_action( 'mro_emag_citeste', null, 'magazin-ro' ) ) ) { as_schedule_single_action( time() + 5, 'mro_emag_citeste', array( 1 ), 'magazin-ro' ); }
	} catch ( Throwable $e ) { $iar = MRO_Emag::rau( $e, 'oferte' ); } finally { mro_descuie( 'mro_emag_lucru' ); }
	if ( $iar || (int) $wpdb->get_var( "SELECT COUNT(*) FROM $t WHERE de_trimis>0" ) ) { mro_emag_programeaza( $iar ?: 60 ); } // phpcs:ignore
}
/** Randul a fost judecat: se sterge de pe lista doar daca nu s-a mai schimbat intre timp. */
function mro_emag_gata( object $r, array $v = array() ): void { global $wpdb; if ( $v ) { mro_emag_scrie( (int) $r->id, $v ); } $wpdb->query( $wpdb->prepare( 'UPDATE ' . mro_emag_tabel() . ' SET de_trimis=0 WHERE id=%d AND de_trimis=%d', $r->id, $r->de_trimis ) ); } // phpcs:ignore
/** Un produs la care ceva se strica in magazin sau pe care eMAG il refuza iese din rand, cu motivul scris la el: ceilalti pleaca. */
function mro_emag_rand( object $r, callable $f ): void {
	try { $e = MRO_Emag::incearca( "produsul {$r->produs}", $f ); if ( '' !== $e ) { $e = "Produsul nu a putut pleca, din cauza unei erori din magazin: $e."; } } catch ( MRO_Curier_Refuz $x ) { $e = $x->getMessage(); } if ( '' !== $e ) { mro_emag_gata( $r, array( 'eroare' => mb_substr( $e, 0, 600 ) ) ); }
}
/** Pana la 50 de oferte care sunt deja pe eMAG. Cele neschimbate se trimit doar o data la sase zile: eMAG cere sa fie improspatate. */
function mro_emag_trimite_bucata( array $l ): void {
	$trimise = $date = $fise = array(); $vechi = time() - 6 * DAY_IN_SECONDS;
	foreach ( $l as $r ) { mro_emag_rand( $r, function () use ( $r, $vechi, &$trimise, &$date, &$fise ) {
		$p = wc_get_product( (int) $r->produs ) ?: null; if ( ! $p || ! mro_emag_vandut( $p ) ) {
			if ( ! (int) $r->produs || 1 !== (int) $r->stare ) { mro_emag_gata( $r, array( 'eroare' => '' ) + ( $p ? array() : array( 'produs' => 0 ) ) ); return; }
			$trimise[ (int) $r->id ] = array( $r, array( 'tine' => array( 'stare' => 0 ) + ( $p ? array() : array( 'produs' => 0 ) ), 'semn' => '' ) ); $date[] = array( 'id' => (int) $r->id, 'status' => 0 ); return;
		}
		$v = mro_emag_valori( $p, $r ); if ( is_string( $v ) ) { mro_emag_gata( $r, array( 'eroare' => $v ) ); return; }
		$fise[ (int) $r->id ] = array( $r, $p ); if ( $v['semn'] === $r->trimis && (int) $r->cand > $vechi && 1 === (int) $r->stare ) { mro_emag_gata( $r ); return; } $trimise[ (int) $r->id ] = array( $r, $v ); $date[] = $v['date'];
	} ); }
	foreach ( $date ? MRO_Emag::scrie( 'offer/save', $date ) : array() as $id => $e ) {
		list( $r, $v ) = $trimise[ $id ]; if ( '' !== $e ) { unset( $fise[ $id ] ); } mro_emag_gata( $r, '' === $e ? $v['tine'] + array( 'trimis' => $v['semn'], 'cand' => time(), 'eroare' => '' ) : array( 'eroare' => mro_text_scurt( $e, 600 ) ) );
	}
	mro_emag_fise( $fise );
}

/* ---- Citirea ---- */

/** Ofertele din cont, toate, cu pasi de cel mult doua minute. Ruleaza la conectare, o data pe zi si din pagina. */
function mro_emag_citeste( int $pagina = 1 ): void {
	if ( ! MRO_Emag::merge() || ! MRO_Emag::cont() || ! mro_emag_are_tabel() ) { return; } $iar = fn( int $p, int $peste ) => is_int( as_next_scheduled_action( 'mro_emag_citeste', null, 'magazin-ro' ) ) ? null : as_schedule_single_action( time() + $peste, 'mro_emag_citeste', array( $p ), 'magazin-ro' );
	if ( ! mro_zavor( 'mro_emag_lucru', 10 * MINUTE_IN_SECONDS ) ) { $iar( $pagina, 90 ); return; } $pana = time() + 120; wc_set_time_limit( 600 );
	try {
		foreach ( MRO_Emag::pagini( 'product_offer/read', array(), $pagina ) as $n => $l ) { foreach ( $l as $x ) { mro_emag_primeste( $x ); } if ( time() > $pana && 100 === count( $l ) ) { $iar( $n + 1, 5 ); return; } }
		update_option( 'mro_emag_citit', time(), false ); mro_emag_potriveste(); MRO_Emag::bine( 'oferte' );
	} catch ( Throwable $e ) { $iar( 1, MRO_Emag::rau( $e, 'oferte' ) ); } finally { mro_descuie( 'mro_emag_lucru' ); }
	mro_emag_programeaza();
}
/** O oferta asa cum e acum la eMAG. Daca altcineva i-a schimbat pretul, stocul sau starea, magazinul le trimite iar pe ale lui. */
function mro_emag_primeste( array $x ): void {
	global $wpdb; $id = (int) ( $x['id'] ?? 0 ); if ( $id < 1 ) { return; } $v = fn( $y ) => is_array( $y ) ? ( isset( $y['value'] ) ? $y : ( is_array( $y[0] ?? null ) ? $y[0] : array() ) ) : array( 'value' => $y ); $doc = $v( $x['validation_status'] ?? array() ); $of = $v( $x['offer_validation_status'] ?? array() ); $r = mro_emag_oferta( $id );
	$n = array( 'nume' => mb_substr( mro_text_scurt( (string) ( $x['name'] ?? '' ) ), 0, 250 ), 'pnk' => mb_substr( (string) ( $x['part_number_key'] ?? '' ), 0, 30 ), 'cod' => mb_substr( (string) ( $x['part_number'] ?? '' ), 0, 60 ), 'ean' => mb_substr( (string) ( ( (array) ( $x['ean'] ?? array() ) )[0] ?? '' ), 0, 20 ), 'pe_emag' => 1, 'stare' => (int) ( $x['status'] ?? 0 ), 'valid' => (int) ( $doc['value'] ?? 0 ), 'oferta_valid' => (int) ( $of['value'] ?? 0 ), 'pret' => (float) ( $x['sale_price'] ?? 0 ), 'prp' => (float) ( $x['recommended_price'] ?? 0 ), 'stoc' => (int) ( $x['general_stock'] ?? 0 ), 'tva' => (int) ( $x['vat_id'] ?? 0 ), 'motiv' => mb_substr( MRO_Emag::texte( array( $doc['errors'] ?? '', $x['doc_errors'] ?? '', $of['errors'] ?? '' ) ), 0, 900 ) );
	if ( ! $r ) { $wpdb->insert( mro_emag_tabel(), array( 'id' => $id ) + $n ); return; }
	if ( '' === $n['motiv'] && 0 === $n['valid'] && 0 === (int) $r->valid ) { unset( $n['motiv'] ); } // ce a spus la trimitere despre fisa ramane pana o primeste
	if ( (int) $r->produs && $r->trimis && ( abs( $n['pret'] - (float) $r->pret ) > 0.0002 || $n['stoc'] !== (int) $r->stoc || $n['stare'] !== (int) $r->stare ) ) { $n += array( 'trimis' => '', 'de_trimis' => $r->de_trimis + 1 ); } mro_emag_scrie( $id, $n );
}
/** Ofertele nelegate se potrivesc cu produsele dupa cod, apoi dupa codul de bare. De legat le legi tu: altfel o oferta facuta de mana in contul lor s-ar opri singura. */
function mro_emag_potriveste(): void {
	global $wpdb; $t = mro_emag_tabel(); $libere = $wpdb->get_results( "SELECT id, cod, ean, propus FROM $t WHERE produs=0 AND pe_emag=1" ); if ( ! $libere ) { return; } $norm = fn( $s ) => strtolower( substr( (string) preg_replace( '/[\s,;]+/', '', (string) $s ), 0, 25 ) ); $cod = $ean = array(); // phpcs:ignore
	$luate = array_flip( $wpdb->get_col( "SELECT produs FROM $t WHERE produs>0" ) ); $l = $wpdb->get_results( "SELECT l.product_id AS id, l.sku, l.global_unique_id AS ean, p.post_parent AS parinte FROM {$wpdb->prefix}wc_product_meta_lookup l JOIN $wpdb->posts p ON p.ID=l.product_id WHERE p.post_status IN ('publish','future','private','draft','pending') AND ( p.post_type='product_variation' OR NOT EXISTS ( SELECT 1 FROM $wpdb->posts v WHERE v.post_parent=p.ID AND v.post_type='product_variation' ) )" ); // phpcs:ignore
	$pune = function ( array &$h, string $k, int $id ) { if ( '' !== $k ) { $h[ $k ] = isset( $h[ $k ] ) ? 0 : $id; } }; // acelasi cod la doua produse nu spune nimic
	$ales = array_column( $wpdb->get_results( "SELECT post_id, meta_value FROM $wpdb->postmeta WHERE meta_key='_mro_emag' AND meta_value<>''", ARRAY_A ), 'meta_value', 'post_id' ); // phpcs:ignore
	foreach ( $l as $x ) { if ( ! isset( $luate[ $x->id ] ) && 'nu' !== ( $ales[ $x->id ] ?? $ales[ $x->parinte ] ?? '' ) ) { $pune( $cod, $norm( $x->sku ), (int) $x->id ); $pune( $ean, (string) $x->ean, (int) $x->id ); } }
	foreach ( $libere as $r ) { $p = $cod[ $norm( $r->cod ) ] ?? 0; $p = $p ?: ( '' !== $r->ean ? $ean[ $r->ean ] ?? 0 : 0 ); if ( $p && isset( $luate[ $p ] ) ) { $p = 0; } if ( $p ) { $luate[ $p ] = 1; } if ( $p !== (int) $r->propus && ( $p || ! mro_emag_ciorna( (int) $r->propus ) ) ) { mro_emag_scrie( (int) $r->id, array( 'propus' => $p ) ); } }
}
/** Produsul facut de noi dintr-o oferta de pe eMAG si nepublicat inca. */
function mro_emag_ciorna( int $id ): bool { return $id && get_post_meta( $id, '_mro_emag_adus', true ) && 'trash' !== get_post_status( $id ); }
/**
 * De ce nu se leaga oferta de produsul asta; '' cand se poate. Legata de un produs nepublicat, o oferta care se vinde s-ar opri pe eMAG, iar de unul cu alt TVA i s-ar
 * schimba cota. Ramane neatinsa pana indrepti tu.
 */
function mro_emag_nelegat( WC_Product $p, ?object $r = null ): string {
	$b = mro_emag_baza( $p ); if ( ! $b || 'publish' !== $p->get_status() || 'publish' !== $b->get_status() ) { return 'Nu e publicat în magazin, deci oferta rămâne cum e.'; } if ( $p->is_type( 'variable' ) ) { return 'Nu are încă nicio variantă.'; } $nu = mro_emag_de_ce_nu( $p ); $a = mro_emag_tva( $p ); $l = $r ? mro_emag_tva_lor( $r ) : null; if ( '' !== $nu || null === $l || abs( $a - $l ) < 0.01 ) { return $nu; }
	return 'Are TVA ' . wc_format_localized_decimal( (string) $a ) . '% în magazin și ' . wc_format_localized_decimal( (string) $l ) . '% pe ' . MRO_Emag::nume() . '. Îndreaptă-l unde e greșit, apoi leagă oferta.';
}
/** Un produs aruncat sau sters nu mai are ce oferta sa astepte. */
function mro_emag_fara_pereche( int $id ): void { global $wpdb; if ( mro_emag_are_tabel() ) { $wpdb->update( mro_emag_tabel(), array( 'propus' => 0 ), array( 'propus' => $id ) ); } }
/** Leaga oferta de produsul propus: de acum, pretul si stocul le da magazinul. Una oprita pe eMAG ramane oprita pana ii bifezi tu produsul. */
function mro_emag_leaga( object $r, bool $pretul_lor = false ): bool {
	$p = wc_get_product( (int) $r->propus ); if ( ! $p || '' !== mro_emag_nelegat( $p, $r ) || mro_emag_a_produsului( $p->get_id() ) ) { return false; } $id = $p->get_id(); mro_emag_scrie( (int) $r->id, array( 'produs' => $id, 'propus' => 0, 'trimis' => '', 'de_trimis' => $r->de_trimis + 1 ) );
	$scrie = array(); if ( 1 === (int) $r->stare && ! mro_emag_vandut( $p ) ) { $scrie['_mro_emag'] = 'da'; } if ( $pretul_lor && abs( mro_emag_pret_lor( $r ) - mro_emag_pret( $p )[0] ) >= 0.01 ) { $scrie['_mro_emag_pret'] = str_replace( '.', ',', wc_format_decimal( mro_emag_pret_lor( $r ), 2, true ) ); }
	if ( $scrie ) { foreach ( $scrie as $k => $v ) { $p->update_meta_data( $k, $v ); } $p->save(); } return true;
}
/** Pretul de pe eMAG, cu TVA, dupa cota ofertei. Daca e una pe care contul nu o mai are, cum ramane dupa o schimbare de TVA, se ia cea din magazin: altfel pretul ar parea mai mic. */
function mro_emag_pret_lor( object $r ): float { $c = mro_emag_tva_lor( $r ) ?? mro_emag_tva( wc_get_product( (int) $r->produs ?: (int) $r->propus ) ?: new WC_Product_Simple() ); return round( (float) $r->pret * ( 1 + $c / 100 ), 2 ); }
/** Porneste sincronizarea: leaga tot ce s-a potrivit si trimite. Cu $pretul_lor, ce are azi alt pret pe eMAG si-l pastreaza, scris pe produs. */
function mro_emag_porneste( bool $pretul_lor = false ): int {
	global $wpdb; if ( ! MRO_Emag::merge() || ! MRO_Emag::cont() ) { return 0; } update_option( 'mro_emag_pornit', time(), false ); $n = 0; foreach ( $wpdb->get_results( 'SELECT * FROM ' . mro_emag_tabel() . ' WHERE produs=0 AND propus>0' ) as $r ) { $n += ! mro_emag_ciorna( (int) $r->propus ) && mro_emag_leaga( $r, $pretul_lor ) ? 1 : 0; } mro_emag_toate(); return $n; // phpcs:ignore
}

/** Cum sta o oferta, pentru oameni: [„bine”, „asteapta”, „rau” sau „oprit”, textul]. */
function mro_emag_cum( object $r ): array {
	if ( '' !== (string) $r->eroare ) { return array( 'rau', (string) $r->eroare ); } if ( ! (int) $r->pe_emag ) { return array( 'asteapta', 'Așteaptă să plece spre eMAG.' ); } $motiv = $r->motiv ? " {$r->motiv}" : ''; $v = (int) $r->valid;
	$rau = array( 5 => 'eMAG a respins marca.', 6 => 'eMAG a respins codul de bare, iar oferta e oprită.', 8 => 'eMAG a respins fișa produsului.', 10 => 'eMAG a blocat produsul.' ); if ( isset( $rau[ $v ] ) ) { return array( 'rau', $rau[ $v ] . $motiv ); } if ( 1 !== (int) $r->stare ) { return array( 'oprit', 2 === (int) $r->stare ? 'Scos din vânzare pe eMAG.' : 'Oprit pe eMAG.' ); }
	if ( in_array( $v, array( 0, 1, 2, 4 ), true ) ) { return array( 'asteapta', 0 === $v ? 'Fișa nu e completă pe eMAG.' . $motiv : 'Fișa produsului așteaptă să fie verificată de eMAG.' ); } if ( 2 === (int) $r->oferta_valid ) { return array( 'asteapta', 'eMAG verifică prețul, pentru că e mult diferit de al altora.' . $motiv ); } if ( (int) $r->stoc < 1 ) { return array( 'oprit', 'Fără stoc.' ); }
	return array( 'bine', 12 === $v ? 'Se vinde. eMAG a respins ultima modificare a fișei.' . $motiv : ( 11 === $v ? 'Se vinde. Modificarea fișei așteaptă să fie verificată.' : 'Se vinde.' ) );
}
