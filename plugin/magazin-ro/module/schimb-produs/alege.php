<?php
/**
 * Ce se poate cere in schimb: alta varianta a aceluiasi produs, la acelasi pret de acum, aflata in stoc. Asa nu ramane nicio diferenta de bani, iar clientul
 * primeste produsul nou la pretul pe care l-a platit. Tu poti alege din comanda si o varianta cu alt pret; diferenta nu o plateste nimeni. Aici sunt si
 * alegerea clientului din formularul de retur, si a ta din comanda.
 */
defined( 'ABSPATH' ) || exit;
if ( function_exists( 'mro_schimb_nume' ) ) { return; }

/** „Roșu ardei” sau „Negru, M”. */
function mro_schimb_nume( int $v ): string { $x = wc_get_product( $v ); return $x instanceof WC_Product_Variation ? ( html_entity_decode( wp_strip_all_tags( wc_get_formatted_variation( $x, true, false, false ) ), ENT_QUOTES, 'UTF-8' ) ?: $x->get_name() ) : 'alt produs'; }

/** Functia merge doar peste retururi si peste butonul de retragere. */
function mro_schimb_merge(): bool { return mro_activ( 'schimb-produs' ) && mro_activ( 'retururi' ) && mro_activ( 'retragere' ); }

/** Cu ce se poate schimba un rand al comenzii: [varianta => nume]. Doar dupa ce comanda a plecat; inainte, produsul se scoate din ea. $oricat: si cele cu alt pret. */
function mro_schimb_variante( WC_Order $o, int $id, bool $oricat = false ): array {
	$i = $o->get_item( $id ); $v = $i instanceof WC_Order_Item_Product ? $i->get_product() : null; $p = $v instanceof WC_Product_Variation ? wc_get_product( $v->get_parent_id() ) : null; $r = array();
	if ( ! $p || $v->is_virtual() || ! $o->has_status( array( 'expediata', 'completed' ) ) || ( function_exists( 'mro_fara_retur_rand' ) && mro_fara_retur_rand( $i ) ) ) { return $r; }
	if ( function_exists( 'mro_retur_card_parte' ) && mro_retur_card_parte( $o, array( $id => 1 ) ) ) { return $r; } // platit partial cu un card cadou: partea aceea se intoarce pe card, deci nu mai e un schimb simplu
	foreach ( $p->get_children() as $k ) {
		$x = $k === $v->get_id() ? null : wc_get_product( $k ); if ( ! $x || 'publish' !== $x->get_status() || ! $x->is_in_stock() || $x->is_on_backorder( 1 ) || in_array( '', $x->get_attributes(), true ) ) { continue; }
		$la_fel = mro_bani( $x->get_price() ) === mro_bani( $v->get_price() ); if ( $la_fel || ( $oricat && '' !== $x->get_price() ) ) { $r[ $k ] = mro_schimb_nume( $k ) . ( $la_fel ? '' : ' (acum ' . mro_lei( (float) wc_get_price_to_display( $x ) ) . ')' ); }
	}
	return $r;
}

/** Schimburile cerute, verificate: [rand => varianta] sau WP_Error, cu textul pentru cine le-a cerut. Un rand fara varianta e pe bani. */
function mro_schimb_verifica( WC_Order $o, array $q, array $cerut, bool $oricat = false ) {
	$r = $cate = array();
	foreach ( array_filter( array_map( fn( $v ) => is_scalar( $v ) ? absint( $v ) : 0, array_intersect_key( $cerut, $q ) ) ) as $id => $v ) {
		if ( ! isset( mro_schimb_variante( $o, $id, $oricat )[ $v ] ) ) { return new WP_Error( 'schimb', '„' . mro_schimb_nume( $v ) . ( $oricat ? '” nu mai e în stoc. ' : '” nu mai e în stoc sau are alt preț. ' ) . 'Alege altă variantă sau banii înapoi.' ); }
		$r[ $id ] = $v; $cate[ $v ] = ( $cate[ $v ] ?? 0 ) + $q[ $id ];
	}
	foreach ( $cate as $v => $n ) {
		$x = wc_get_product( $v ); $are = $x->managing_stock() ? (int) $x->get_stock_quantity() : $n; if ( $are >= $n ) { continue; } $nume = mro_schimb_nume( $v );
		return new WP_Error( 'schimb', 1 === $are ? "Din „{$nume}” mai avem o bucată. Alege mai puține sau altă variantă." : "Din „{$nume}” mai avem " . mro_cate( $are, 'bucată', 'bucăți' ) . '. Alege mai puține sau altă variantă.' );
	}
	return $r;
}

/** Ce a ales clientul la fiecare rand bifat, asa cum vine din formular. */
function mro_schimb_cerut( array $n, array $b ): array { return mro_schimb_merge() ? array_filter( array_map( fn( $x ) => is_array( $x ) && is_scalar( $x['schimb'] ?? '' ) ? absint( $x['schimb'] ?? 0 ) : 0, array_intersect_key( $b, $n ) ) ) : array(); }

function mro_schimb_optiuni( array $l, int $ales ): string {
	$h = '<option value="">Banii înapoi</option>'; if ( ! $l ) { return $h; }
	$h .= '<optgroup label="În schimb">'; foreach ( $l as $k => $n ) { $h .= '<option value="' . (int) $k . '"' . selected( $k, $ales, false ) . '>' . esc_html( $n ) . '</option>'; } return "$h</optgroup>";
}
/** Alegerea clientului, sub produsul bifat. Gol cand nu are cu ce schimba. */
function mro_schimb_alege( WC_Order $o, int $id, int $ales ): string {
	$l = mro_schimb_merge() ? mro_schimb_variante( $o, $id ) : array(); return $l ? '<label class="mro-schimb"><span>Ce vrei în loc</span><select class="mro-camp" name="mro_r[' . $id . '][schimb]">' . mro_schimb_optiuni( $l, $ales ) . '</select></label>' : '';
}
/** Alegerea ta, in caseta din comanda. Dupa ce produsele noi sunt puse deoparte ($facut), le poti doar pastra sau trece pe bani. */
function mro_schimb_camp( WC_Order $o, int $id, int $ales, bool $facut ): string {
	$n = $facut && ( $r = mro_retur_deschis( $o ) ) ? mro_schimb_noua( $r ) : null; if ( $n && mro_schimb_plecata( $n ) ) { return ''; } // cele noi au plecat: nu mai e nimic de ales
	$l = $facut || ! mro_schimb_merge() ? array() : mro_schimb_variante( $o, $id, true ); if ( $ales && ! isset( $l[ $ales ] ) ) { $l = array( $ales => mro_schimb_nume( $ales ) . ( $facut || isset( mro_schimb_variante( $o, $id, true )[ $ales ] ) ? '' : ' (nu mai e în stoc)' ) ) + $l; }
	return $l ? '<label><span class="screen-reader-text">Ce primește în loc</span><select name="mro_retur[schimb][' . $id . ']">' . mro_schimb_optiuni( $l, $ales ) . '</select></label>' : '';
}
