<?php
/**
 * Bauturi. Garantia SGR (HG 1074/2021): se plateste pe ambalaj, separat de pret, si se scrie separat si pe factura; nu e parte din pret, deci nu are TVA. In cos e o
 * singura taxa, „Garanție SGR”, cu numarul de ambalaje. Fiecare rand al comenzii tine minte cate ambalaje are bucata, ca o comanda veche sa nu se schimbe odata cu
 * produsul. Plus: taria alcoolica si vanzarea doar celor peste 18 ani.
 */
defined( 'ABSPATH' ) || exit;
if ( function_exists( 'mro_sgr' ) ) { return; }

function mro_bauturi_campuri(): array {
	return array(
		'_mro_fel_bauturi' => array( 'E băutură', 'alege', 'La „Nu”, produsul nu mai apare la Verificare.', 'coloana' => 'Băutură', 'optiuni' => array( '' => 'Da', 'nu' => 'Nu' ) ),
		'_mro_sgr'         => array( 'Ambalaje cu garanție SGR', 'numar', 'Câte sticle sau doze cu semnul SGR sunt într-o bucată: 1 la o sticlă, 6 la un bax de 6. Scrie 0 dacă ambalajul nu are garanție.', 'varianta' => 1, 'exemplu' => '1' ),
		'_mro_alcool'      => array( 'Tăria alcoolică (% vol)', 'numar', 'Peste 1,2% vol se scrie pe pagina produsului, iar produsul se vinde doar celor peste 18 ani.' ),
		'_mro_18'          => array( 'Se vinde doar peste 18 ani', 'alege', '', 'coloana' => 'Doar peste 18 ani', 'optiuni' => array( '' => 'Automat, la peste 1,2% vol alcool', 'energizant' => 'Da, e băutură energizantă', 'da' => 'Da, din alt motiv', 'nu' => 'Nu' ) ),
	);
}

/** Cate ambalaje cu garantie are o bucata din produs. */
function mro_sgr( WC_Product $p ): int { return max( 0, (int) round( (float) mro_camp_numar( $p, '_mro_sgr' ) ) ); }
function mro_sgr_pret(): float { return round( max( 0, (float) mro_set( 'bauturi', 'garantie', 0.5 ) ), 2 ); }
function mro_sgr_nume( int $n ): string { return 'Garanție SGR (' . mro_cate( $n, 'ambalaj', 'ambalaje' ) . ')'; }
/** „+ 0,50 lei garanție SGR”, sub pret; la un produs cu variante, de la cea mai mica la cea mai mare. */
function mro_sgr_html( WC_Product $p ): string {
	$l = array( mro_sgr( $p ) ); if ( $p->is_type( 'variable' ) ) { $v = $p->get_visible_children(); _prime_post_caches( $v, false ); $l = array_map( fn( $i ) => max( 0, (int) round( (float) mro_numar( (string) get_post_meta( $i, '_mro_sgr', true ) ) ) ) ?: $l[0], $v ) ?: $l; }
	$a = min( $l ) * mro_sgr_pret(); $b = max( $l ) * mro_sgr_pret(); if ( $b <= 0 ) { return ''; } $bani = fn( float $x ) => wc_price( $x, array( 'decimals' => 2 ) );
	return '<small class="mro-unitate mro-sgr">+ ' . $bani( $a ) . ( $b > $a ? ' – ' . $bani( $b ) : '' ) . ' garanție SGR</small>';
}
/** Randul „Garanție SGR” al unei comenzi. */
function mro_sgr_taxa( WC_Order $o ): array { return array_filter( $o->get_items( 'fee' ), fn( $f ) => '' !== $f->get_meta( '_mro_sgr' ) ); }
/** Ambalajele de pe o bucata dintr-un rand: cele de la comanda; la randurile adaugate din panou, cele de pe produs. */
function mro_sgr_rand( WC_Order_Item_Product $i ): int { $m = $i->get_meta( '_mro_sgr' ); $p = '' === $m ? $i->get_product() : null; return '' !== $m ? (int) $m : ( $p ? mro_sgr( $p ) : 0 ); }
/**
 * Aduce garantia la zi cu produsele comenzii: la cele scrise din panou, la doua comenzi unite, cand un produs iese din comanda. Se cheama inainte de fiecare
 * recalculare. O comanda facuta inainte sa pornesti functia nu primeste garantie dupa ce a fost trimisa; nici produsele date la schimb.
 */
function mro_sgr_comanda( WC_Order $o ): void {
	$f = mro_sgr_taxa( $o ); if ( ! $f && ( ! mro_activ( 'bauturi' ) || ! $o->is_editable() || mro_e_schimb( $o ) ) ) { return; }
	$n = 0; foreach ( $o->get_items() as $i ) { $n += mro_sgr_rand( $i ) * (int) $i->get_quantity(); } $una = $f ? reset( $f ) : null; foreach ( array_slice( $f, 1, null, true ) as $id => $x ) { $o->remove_item( $id ); }
	if ( ! $n ) { if ( $una ) { $o->remove_item( $una->get_id() ); } return; } $pret = $una ? (float) $una->get_meta( '_mro_sgr_pret' ) : mro_sgr_pret(); if ( $pret <= 0 ) { return; }
	$nou = ! $una; $una ??= new WC_Order_Item_Fee(); if ( ! $nou && $n === (int) $una->get_meta( '_mro_sgr' ) && abs( (float) $una->get_total() - $n * $pret ) < 0.005 ) { return; }
	$una->set_props( array( 'name' => mro_sgr_nume( $n ), 'tax_class' => '', 'tax_status' => 'none', 'amount' => wc_format_decimal( $n * $pret ), 'total' => wc_format_decimal( $n * $pret ), 'taxes' => array( 'total' => array() ) ) ); $una->update_meta_data( '_mro_sgr', $n ); $una->update_meta_data( '_mro_sgr_pret', $pret ); if ( $nou ) { $o->add_item( $una ); } else { $una->save(); }
}
/** Garantia care se da inapoi odata cu produsele returnate: [randul garantiei => bani]. Legea o cere mereu, si cand livrarea nu se mai intoarce. */
function mro_sgr_retur( WC_Order $o, array $q, array $dat ): array {
	$r = array(); foreach ( mro_sgr_taxa( $o ) as $id => $f ) { $s = 0; foreach ( $q as $k => $n ) { $i = $o->get_item( $k ); if ( $i instanceof WC_Order_Item_Product ) { $s += (int) round( 100 * mro_sgr_rand( $i ) * $n * (float) $f->get_meta( '_mro_sgr_pret' ) ); } } $s = min( $s, (int) round( 100 * (float) $f->get_total() ) - ( $dat[ $id ] ?? 0 ) ); if ( $s > 0 ) { $r[ $id ] = $s; } } return $r;
}

/** De ce se vinde produsul doar celor peste 18 ani: alcool, energizant, altceva. Gol = il poate cumpara oricine. */
function mro_18( WC_Product $p ): string { $a = mro_camp( $p, '_mro_18' ); return match ( $a ) { 'nu' => '', 'da', 'energizant' => $a, default => (float) mro_camp_numar( $p, '_mro_alcool' ) > 1.2 ? 'alcool' : '' }; }
function mro_18_in( iterable $randuri ): bool { foreach ( $randuri as $i ) { $p = is_array( $i ) ? $i['data'] : $i->get_product(); if ( $p instanceof WC_Product && mro_18( $p ) ) { return true; } } return false; }
function mro_bauturi_lipsa( WC_Product $p ): array {
	$l = $p->is_type( 'variable' ) ? array_filter( array_map( 'wc_get_product', $p->get_children() ) ) : array( $p ); $n = array();
	if ( array_filter( $l, fn( $v ) => null === mro_camp_numar( $v, '_mro_sgr' ) ) ) { $n[] = 'garanția SGR (scrie 0 dacă nu are)'; } if ( array_filter( $l, fn( $v ) => ! mro_cantitate( $v ) ) ) { $n[] = 'cantitatea'; } return $n;
}
/** Sectiunea de pe pagina produsului: taria, 18+, garantia. */
function mro_bautura_html( ?WC_Product $p ): string {
	if ( ! $p || $p->is_virtual() ) { return ''; } $a = mro_camp_numar( $p, '_mro_alcool' ); $o = mro_18( $p ); $r = array(); $t = fn( $k ) => nl2br( esc_html( trim( (string) mro_set( 'bauturi', $k ) ) ) );
	if ( null !== $a && $a > 1.2 ) { $r['Tărie alcoolică'] = esc_html( rtrim( rtrim( number_format( $a, 1, ',', '' ), '0' ), ',' ) ) . '% vol'; }
	if ( $o ) { $r['Vârsta'] = 'Vindem produsul doar celor peste 18 ani.' . ( 'alcool' === $o && $t( 'avertisment' ) ? '<br>' . $t( 'avertisment' ) : '' ); }
	if ( mro_sgr_html( $p ) && $t( 'nota' ) ) { $r['Garanția SGR'] = $t( 'nota' ); } return mro_fisa_sectiune( 'bautura', 'Despre băutură', $r );
}
