<?php
/**
 * Vanzarile pe luni, pentru raportul contabil si pentru profit. O comanda are mai multe documente: vanzarea si, separat, fiecare retur. Sumele sunt in bani si
 * pornesc de la TVA-ul scris in comanda, nu de la unul recalculat: totalul lunii e exact suma comenzilor. Cotele sunt [cota => [baza, TVA]]; cota 0 inseamna
 * fara TVA.
 */
defined( 'ABSPATH' ) || exit;

function mro_bani( $lei ): int { return (int) round( (float) $lei * 100 ); }
/** „1.234,50” */
function mro_suma( int $bani ): string { return number_format( $bani / 100, 2, ',', '.' ); }
function mro_moneda(): string { return 'RON' === get_woocommerce_currency() ? 'lei' : get_woocommerce_currency(); }
/** Cotele taxelor din comanda: [id-ul taxei => „21”]. */
function mro_vanzare_procente( WC_Abstract_Order $o ): array {
	$r = array(); foreach ( $o->get_items( 'tax' ) as $t ) { $p = $t->get_rate_percent(); $r[ (int) $t->get_rate_id() ] = (string) (float) ( null === $p ? WC_Tax::get_rate_percent_value( $t->get_rate_id() ) : $p ); } return $r;
}
/** Cota unui rand: a taxei care are o suma pe el. */
function mro_vanzare_cota( $i, array $procente ): string {
	$c = '0'; foreach ( $i ? ( $i->get_taxes()['total'] ?? array() ) : array() as $id => $s ) { if ( (float) $s && (float) ( $procente[ $id ] ?? 0 ) > (float) $c ) { $c = $procente[ $id ]; } } return $c;
}
function mro_cote_aduna( array $a, array $b, int $semn = 1 ): array { foreach ( $b as $c => $x ) { $a[ $c ] = array( ( $a[ $c ][0] ?? 0 ) + $semn * $x[0], ( $a[ $c ][1] ?? 0 ) + $semn * $x[1] ); } return $a; }
/** Suma fiecarei cote, cu TVA. */
function mro_cote_brut( array $cote ): array { return array_map( 'array_sum', $cote ); }
/** Rotunjeste la ban, iar diferenta pana la $tinta intra in suma cea mai mare. */
function mro_cote_rotunjeste( array $x, int $tinta ): array {
	$x = array_map( fn( $v ) => (int) round( $v ), $x ); $d = $tinta - array_sum( $x ); if ( ! $d ) { return $x; } if ( ! $x ) { return array( 0 => $d ); } $m = array_map( 'abs', $x ); $x[ array_search( max( $m ), $m, true ) ] += $d; return $x;
}

/** Vanzarea, pe cote. Bazele si TVA-ul dau impreuna exact totalul comenzii. */
function mro_vanzare_cote( WC_Order $o ): array {
	$p = mro_vanzare_procente( $o ); $b = $t = $r = array(); $tva = mro_bani( $o->get_total_tax() );
	foreach ( $o->get_items( array( 'line_item', 'shipping', 'fee' ) ) as $i ) { $c = mro_vanzare_cota( $i, $p ); $b[ $c ] = ( $b[ $c ] ?? 0 ) + 100 * (float) $i->get_total(); }
	foreach ( $o->get_items( 'tax' ) as $x ) { $c = $p[ (int) $x->get_rate_id() ]; $t[ $c ] = ( $t[ $c ] ?? 0 ) + 100 * ( (float) $x->get_tax_total() + (float) $x->get_shipping_tax_total() ); }
	$b = mro_cote_rotunjeste( $b, mro_bani( $o->get_total() ) - $tva ); $t = mro_cote_rotunjeste( $t, $tva ); foreach ( $b + $t as $c => $x ) { $y = array( $b[ $c ] ?? 0, $t[ $c ] ?? 0 ); if ( array_filter( $y ) ) { $r[ $c ] = $y; } } return $r;
}

/** Un rand intors: [cota, baza, TVA], cu minus. Suma scrisa toata intr-un camp, fara TVA separat, se desparte aici. */
function mro_vanzare_rand_intors( WC_Order_Item $i, WC_Order $o, array $procente ): array {
	$c = mro_vanzare_cota( $i, $procente ) ?: mro_vanzare_cota( $o->get_item( (int) $i->get_meta( '_refunded_item_id' ), false ), $procente ); $x = mro_bani( $i->get_total() ); $t = mro_bani( $i->get_total_tax() );
	if ( ! $t && (float) $c ) { $t = (int) round( $x * $c / ( 100 + $c ) ); $x -= $t; } return array( $c, $x, $t );
}
/** Un retur, pe cote, cu minus. $rest e ce a mai ramas din comanda pana la el: ultimul retur o inchide pe fiecare cota, nu doar pe total. */
function mro_vanzare_retur( WC_Order_Refund $r, WC_Order $o, array $rest ): array {
	$suma = -mro_bani( $r->get_amount() ); if ( $suma + array_sum( mro_cote_brut( $rest ) ) <= 0 ) { return array_filter( mro_cote_aduna( array(), $rest, -1 ), 'array_filter' ); }
	$p = mro_vanzare_procente( $o ) + mro_vanzare_procente( $r ); $d = array(); $n = 1;
	foreach ( $r->get_items( array( 'line_item', 'shipping', 'fee' ) ) as $i ) { list( $c, $x, $t ) = mro_vanzare_rand_intors( $i, $o, $p ); $d = mro_cote_aduna( $d, array( $c => array( $x, $t ) ) ); ++$n; }
	$lipsa = $suma - array_sum( mro_cote_brut( $d ) ); if ( ! $lipsa ) { return $d; }
	if ( abs( $lipsa ) <= $n && $d ) { $m = array_map( 'abs', mro_cote_brut( $d ) ); $d[ array_search( max( $m ), $m, true ) ][0] += $lipsa; return $d; }
	// Bani dati inapoi fara sa alegi un produs: se impart pe cotele comenzii, dupa cat a mai ramas pe fiecare.
	$b = array_filter( mro_cote_brut( mro_cote_aduna( $rest, $d ) ), fn( $x ) => $x > 0 ); foreach ( mro_imparte( $lipsa, $b ) as $c => $s ) { $t = (int) round( $s * $c / ( 100 + $c ) ); $d = mro_cote_aduna( $d, array( $c => array( $s - $t, $t ) ) ); } return $d;
}

/** Vanzarea si retururile ei, in ordine: [fel, id-ul rambursarii, data, cotele]. */
function mro_vanzare_documente( WC_Order $o ): array {
	$rest = mro_vanzare_cote( $o ); $l = array( array( 'vanzare', 0, $o->get_date_paid(), $rest ) ); $ret = $o->get_refunds(); usort( $ret, fn( $a, $b ) => array( (int) $a->get_date_created()?->getTimestamp(), $a->get_id() ) <=> array( (int) $b->get_date_created()?->getTimestamp(), $b->get_id() ) );
	foreach ( $ret as $r ) { $c = mro_vanzare_retur( $r, $o, $rest ); $rest = mro_cote_aduna( $rest, $c ); $l[] = array( 'retur', $r->get_id(), $r->get_date_created(), $c ); } return $l;
}

/**
 * Un produs schimbat cu altul iese din comanda lui ca rambursare fara bani, cu semnul _mro_schimb, iar cel nou pleaca intr-o comanda facuta de magazin, cu
 * semnul _mro_schimb_din. Impreuna fac zero. Semnele se citesc de aici, ca socotelile sa ramana bune si dupa ce functia „Schimb de produs” e oprita sau stearsa.
 */
function mro_e_schimb( ?WC_Order $o ): bool { return $o && $o->get_meta( '_mro_schimb_din' ); }
/** Comanda din schimb e facuta, dar produsul vechi nu a ajuns: banii ei sunt inca in comanda veche. */
function mro_schimb_neincheiat( WC_Order $o ): bool { return mro_e_schimb( $o ) && ! $o->get_meta( '_mro_schimb_gata' ); }
/** Cate comenzi asteapta produsele vechi; cu $zile, doar cele care asteapta de mai mult. In lista stau „în așteptare”, dar nu au nimic de platit. */
function mro_schimburi_in_asteptare( int $zile = 0 ): int { return (int) wc_get_orders( array( 'type' => 'shop_order', 'status' => 'on-hold', 'limit' => 1, 'paginate' => true, 'return' => 'ids', 'meta_query' => array( mro_semn_comanda( '_mro_schimb_din' ) ) ) + ( $zile ? array( 'date_created' => '<' . ( time() - $zile * DAY_IN_SECONDS ) ) : array() ) )->total; } // phpcs:ignore
function mro_rambursare_schimb( $r ): bool { $r = $r instanceof WC_Order_Refund || ! $r ? $r : wc_get_order( $r ); return $r instanceof WC_Order_Refund && $r->get_meta( '_mro_schimb' ); }
/** Din comanda s-a schimbat vreun produs? */
function mro_schimbata( WC_Order $o ): bool { return (bool) array_filter( $o->get_refunds(), 'mro_rambursare_schimb' ); }
/** Cat s-a dat inapoi in bani, fara produsele schimbate cu altele. */
function mro_dat_inapoi( WC_Order $o ): float { $s = 0.0; foreach ( $o->get_refunds() as $r ) { $s += mro_rambursare_schimb( $r ) ? 0 : (float) $r->get_amount(); } return $s; }

/**
 * Comanda vine de pe eMAG: clientul le plateste lor, iar tot ei ii dau banii inapoi. Semnele ei, ca si cele de la schimb, se citesc de aici, ca starile si
 * socotelile sa ramana bune si dupa ce functia „eMAG Marketplace” e oprita sau stearsa.
 */
function mro_e_emag( ?WC_Order $o ): bool { return $o && $o->get_meta( '_mro_emag_id' ); }
/** Se plateste la livrare? In magazin sau pe eMAG. */
function mro_e_ramburs( WC_Order $o ): bool { return 'cod' === $o->get_payment_method() || ( 'emag' === $o->get_payment_method() && 'ramburs' === $o->get_meta( '_mro_emag_plata' ) ); }
// Rambursul de pe eMAG se incaseaza ca al nostru: la „Finalizată”, nu cand comanda intra in lucru.
add_filter( 'woocommerce_payment_complete_order_status', fn( $s, $id, $o = null ) => $o instanceof WC_Order && 'emag' === $o->get_payment_method() && mro_e_ramburs( $o ) ? 'completed' : $s, 10, 3 );

/** Au venit banii? Un ramburs trecut ca livrat si apoi refuzat are data platii, dar curierul n-a luat nimic; pe cei ai unei comenzi eMAG anulate i-a dat inapoi eMAG. */
function mro_vanzare_incasata( WC_Order $o ): bool {
	return $o->get_date_paid() && ! $o->has_status( array( 'pending', 'failed', 'on-hold' ) ) && ! mro_schimb_neincheiat( $o ) && ! ( ( 'cod' === $o->get_payment_method() || mro_e_emag( $o ) ) && $o->has_status( array( 'cancelled', 'refuzata', 'returnata' ) ) && ! $o->get_refunds() && ! $o->get_meta( '_mro_ramburs_primit' ) );
}

/** Pe pagina de multumire: vanzarea e buna de numarat? Nu si cand plata n-a mers ori banca nu a confirmat-o inca. */
function mro_vanzare_confirmata( $o ): bool { return $o instanceof WC_Order && ! $o->has_status( array( 'failed', 'cancelled' ) ) && ! $o->needs_payment(); }

/** Comenzile gasite cu o cautare, cate 100, ca o luna mare sa incapa in memorie. */
function mro_comenzi_cauta( array $q ): Generator {
	for ( $p = 1; ; $p++ ) { $l = wc_get_orders( $q + array( 'type' => 'shop_order', 'limit' => 100, 'paged' => $p, 'orderby' => 'ID', 'order' => 'ASC' ) ); foreach ( $l as $o ) { yield $o; } if ( count( $l ) < 100 ) { return; } if ( wp_cache_supports( 'flush_runtime' ) ) { wp_cache_flush_runtime(); } }
}
/**
 * Vanzarile si retururile unei luni („2026-11”), dupa ziua in care s-au incasat: [comanda, vanzare sau retur, id-ul rambursarii, ziua, cotele]. Rambursul se
 * socoteste incasat la livrare. Banii dati inapoi inainte sa fie platita comanda se scad in ziua platii.
 */
function mro_vanzari_luna( string $luna ): Generator {
	$de = new DateTimeImmutable( "$luna-01", wp_timezone() ); $zile = $de->getTimestamp() . '...' . ( $de->modify( '+1 month' )->getTimestamp() - 1 ); $vazute = array();
	foreach ( array( array( 'date_paid' => $zile ), array( 'type' => 'shop_order_refund', 'date_created' => $zile ) ) as $q ) { // platite in luna asta, apoi cele cu un retur facut in ea
		foreach ( mro_comenzi_cauta( $q ) as $o ) {
			$id = $o->get_parent_id() ?: $o->get_id(); if ( isset( $vazute[ $id ] ) ) { continue; } $vazute[ $id ] = 1; if ( $o instanceof WC_Order_Refund ) { $o = wc_get_order( $id ); } if ( ! $o instanceof WC_Order || ! mro_vanzare_incasata( $o ) ) { continue; } $p = $o->get_date_paid()->date( 'Y-m-d' );
			foreach ( mro_vanzare_documente( $o ) as list( $fel, $r, $d, $cote ) ) { $zi = max( $p, $d?->date( 'Y-m-d' ) ?? $p ); if ( str_starts_with( $zi, "$luna-" ) ) { yield array( $o, $fel, $r, $zi, $cote ); } }
		}
	}
}

/** Lunile, de la cea de acum pana la prima comanda: [„2026-11” => „noiembrie 2026”]. */
function mro_luni(): array {
	$o = wc_get_orders( array( 'type' => 'shop_order', 'limit' => 1, 'orderby' => 'date', 'order' => 'ASC' ) ); $prima = $o && $o[0]->get_date_created() ? $o[0]->get_date_created()->date( 'Y-m' ) : ''; $l = array(); $z = current_datetime()->modify( 'first day of this month' );
	do { $k = $z->format( 'Y-m' ); $l[ $k ] = wp_date( 'F Y', $z->getTimestamp() ); $z = $z->modify( '-1 month' ); } while ( $k > $prima && $prima && count( $l ) < 240 ); return $l;
}
/** Luna ceruta in pagina, altfel cea trecuta: socoteala se face dupa ce se incheie luna. Un magazin mai nou o arata pe cea de acum. */
function mro_luna_ceruta( array $luni ): string {
	$l = mro_cere( 'luna' ); if ( preg_match( '/^20\d\d-(0[1-9]|1[0-2])$/', $l ) ) { return $l; } $l = current_datetime()->modify( 'first day of last month' )->format( 'Y-m' ); return isset( $luni[ $l ] ) ? $l : (string) array_key_first( $luni );
}
/** Alegerea lunii, sus in pagina. $in_plus e ce mai sta in formular inainte de buton. */
function mro_luna_formular( string $pagina, array $luni, string $luna, string $in_plus = '' ): void {
	echo '<form method="get" action="' . esc_url( admin_url( 'admin.php' ) ) . '" class="jos"><input type="hidden" name="page" value="' . esc_attr( $pagina ) . '"><label>Luna <select name="luna">'; foreach ( $luni as $k => $n ) { echo '<option value="' . esc_attr( $k ) . '"' . selected( $k, $luna, false ) . '>' . esc_html( $n ) . '</option>'; } echo '</select></label>' . $in_plus . '<button class="button">Arată</button></form>'; // phpcs:ignore
}
/** „noiembrie 2026”; cu litera mare, pentru titluri. */
function mro_luna_nume( string $luna, bool $mare = false ): string { $n = wp_date( 'F Y', strtotime( "$luna-15" ) ); return $mare ? mb_strtoupper( mb_substr( $n, 0, 1 ) ) . mb_substr( $n, 1 ) : $n; }
