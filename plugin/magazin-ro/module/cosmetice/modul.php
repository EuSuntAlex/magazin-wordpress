<?php
/** Magazin de cosmetice: lista de ingrediente INCI, termenul dupa deschidere, la ce si cum se foloseste, pret pe 100 ml sau pe litru. */
defined( 'ABSPATH' ) || exit;
if ( ! function_exists( 'mro_cosmetic_html' ) ) {
	/** Avertismentele si firma responsabila se scriu la „Producător și siguranță”, care le arata deja la orice produs. Lista INCI ramane la fel in orice limba. */
	function mro_cosmetice_campuri(): array {
		return array(
			'_mro_fel_cosmetice' => array( 'E produs cosmetic', 'alege', 'La „Nu”, produsul nu mai apare la Verificare.', 'coloana' => 'Cosmetic', 'optiuni' => array( '' => 'Da', 'nu' => 'Nu' ) ),
			'_mro_functie'       => array( 'La ce folosește', 'zona', 'Doar dacă nu se înțelege din nume. Fără promisiuni de tratament: un cosmetic nu vindecă.' ),
			'_mro_mod'           => array( 'Cum se folosește', 'zona', '', 'coloana' => 'Mod de folosire' ),
			'_mro_inci'          => array( 'Ingrediente (INCI)', 'zona', 'Copiate de pe ambalaj, cu numele internaționale. Nu se traduc.', 'varianta' => 1 ),
			'_mro_pao'           => array( 'Termen după deschidere (luni)', 'numar', 'Numărul de lângă borcanul deschis de pe ambalaj: 12M înseamnă 12.' ),
		);
	}
	function mro_cosmetic_lipsa( WC_Product $p ): array {
		$l = $p->is_type( 'variable' ) ? array_filter( array_map( 'wc_get_product', $p->get_children() ) ) : array( $p );
		return array_keys( array_filter( array( 'lista de ingrediente' => array_filter( $l, fn( $v ) => '' === mro_camp( $v, '_mro_inci' ) ), 'cantitatea' => array_filter( $l, fn( $v ) => ! mro_cantitate( $v ) ) ) ) );
	}
	function mro_cosmetic_html( ?WC_Product $p ): string {
		if ( ! $p || $p->is_virtual() || 'nu' === mro_camp( $p, '_mro_fel_cosmetice' ) ) { return ''; } $z = fn( $k ) => nl2br( esc_html( mro_camp( $p, $k ) ) ); $pao = (int) mro_camp_numar( $p, '_mro_pao' ); $inci = $z( '_mro_inci' );
		$r = array( 'La ce folosește' => $z( '_mro_functie' ), 'Cum se folosește' => $z( '_mro_mod' ), 'După deschidere' => $pao > 0 ? esc_html( 'Se folosește în ' . mro_cate( $pao, 'lună', 'luni' ) . '.' ) : '', 'Ingrediente' => $inci ? "<span translate=\"no\" data-mro-inci>$inci</span>" : '' ); if ( ! array_filter( $r ) ) { return ''; }
		return mro_fisa_sectiune( 'compozitie', 'Compoziție și folosire', array( 'Cantitate netă' => esc_html( mro_camp( $p, '_mro_cantitate' ) ) ) + $r );
	}
}
return array(
	'titlu' => 'Cosmetice', 'grup' => 'produs', 'implicit' => false,
	'descriere' => 'Pentru magazine de cosmetice: lista de ingrediente (INCI), termenul după deschidere, la ce și cum se folosește, preț pe litru sau pe kilogram. Se completează pe produs, în fila „Cosmetic”, sau din fișierul Excel. Avertismentele și firma responsabilă se scriu la „Producător și siguranță”.',
	'setari' => array( 'categorii' => array( 'eticheta' => 'Categoriile cu produse cosmetice', 'tip' => 'text', 'implicit' => '', 'ajutor' => 'Numele lor, despărțite prin virgulă. Gol = tot magazinul vinde cosmetice.' ) ),
	'porneste' => function () {
		mro_pret_unitate_porneste();
		mro_fisa( 'cosmetice', array( 'fila' => 'Cosmetic', 'titlu' => 'Informațiile de la cosmetice', 'nota' => 'Cantitatea se scrie în fila General, sub preț.', 'campuri' => mro_cosmetice_campuri(), 'lipsa' => 'mro_cosmetic_lipsa', 'html' => 'mro_cosmetic_html' ) );
		add_action( 'mro_zona_produs-jos', fn( $p ) => print mro_cosmetic_html( $p ), 6 ); // phpcs:ignore
		add_filter( 'woocommerce_available_variation', function ( $d, $p, $v ) { $x = (string) $v->get_meta( '_mro_inci' ); return '' === $x ? $d : $d + array( 'mro_inci' => $x ); }, 20, 3 );
	},
);
