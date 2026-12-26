<?php
/**
 * Retururile unei comenzi. Stau pe comanda, in _mro_retururi. Cel deschis isi arata pasul in _mro_retur (cerut, acceptat, primit), ca sa se numere in
 * „De făcut azi”. Se inchide ca platit, refuzat sau inchis (nu era nimic de dat inapoi). Sumele sunt in bani, cu TVA inclus.
 *
 * Un rand poate fi cerut in schimbul altui produs, nu pe bani: [rand => varianta], in „schimb”. De el se ocupa functia „Schimb de produs”, chiar daca ai
 * oprit-o intre timp; fara folderul ei, tot ce se returneaza e pe bani. Un retur doar cu schimburi se inchide ca schimbat sau renuntat.
 */
defined( 'ABSPATH' ) || exit;
if ( function_exists( 'mro_retururi' ) ) { return; }

function mro_retururi( WC_Order $o ): array { $l = $o->get_meta( '_mro_retururi' ); return is_array( $l ) ? array_values( $l ) : array(); }
function mro_retur_deschis( WC_Order $o ): ?array { foreach ( array_reverse( mro_retururi( $o ) ) as $r ) { if ( in_array( $r['pas'], array( 'cerut', 'acceptat', 'primit' ), true ) ) { return $r; } } return null; }
/** Randurile returului, dupa ultimul pas: ce a ajuns, altfel ce ai acceptat, altfel ce a cerut clientul. */
function mro_retur_q( array $r ): array { return $r['pri'] ?: ( $r['acc'] ?: $r['q'] ); }
/** Dintre randuri, cele pentru care clientul vrea banii. */
function mro_retur_pe_bani( array $r, array $q ): array { return function_exists( 'mro_schimb_noua' ) ? array_diff_key( $q, $r['schimb'] ?? array() ) : $q; }
/** Returul are numai produse schimbate cu altele? Atunci nu e o retragere din contract si nu asteapta nimeni bani. */
function mro_retur_doar_schimb( array $r ): bool { return ! empty( $r['schimb'] ) && ! mro_retur_pe_bani( $r, mro_retur_q( $r ) ); }
/** Legea da 14 zile de la cerere, si pentru trimiterea produselor, si pentru bani. */
function mro_retur_pana( array $r ): int { return ( new DateTimeImmutable( '@' . $r['cerut'] ) )->setTimezone( wp_timezone() )->modify( '+14 days' )->setTime( 23, 59 )->getTimestamp(); }
/** „8 ianuarie”, cu anul doar cand nu e cel de acum. */
function mro_retur_zi( int $t ): string { return wp_date( wp_date( 'Y', $t ) === wp_date( 'Y' ) ? 'j F' : 'j F Y', $t ); }

/** Cine e autentificat are voie sa dea banii inapoi? Un angajat are doar daca i-ai dat dreptul, din functia „Angajați”. */
function mro_retur_ai_voie(): bool { return ! function_exists( 'mro_angajat_fara_bani' ) || ! mro_activ( 'angajati' ) || ! mro_angajat_fara_bani(); }
function mro_retur_bani( $lei ): int { return (int) round( (float) $lei * 100 ); }
/** Functia lucreaza acum: rambursarea si starea pe care le schimba ea nu mai inchid o data returul. */
function mro_retur_lucreaza( ?bool $da = null ): bool { static $x = false; if ( null !== $da ) { $x = $da; } return $x; }

/** Pastreaza returul pe comanda si, daca e deschis, pasul si termenul lui (doar cand sunt bani de dat). Un retur inchis lasa loc altei cereri pentru produsele ramase. */
function mro_retur_salveaza( WC_Order $o, array $r, string $ce ): void {
	$l = mro_retururi( $o ); $k = array_search( $r['nr'], array_column( $l, 'nr' ), true ); $r['drum'][] = array( time(), $ce ); $l[ false === $k ? count( $l ) : $k ] = $r; $o->update_meta_data( '_mro_retururi', $l ); $d = mro_retur_deschis( $o );
	$semne = $d ? array( '_mro_retur' => $d['pas'] ) + ( mro_retur_doar_schimb( $d ) ? array() : array( '_mro_retur_pana' => mro_retur_pana( $d ), '_order_withdrawal_requested' => 'yes' ) ) : array();
	foreach ( array( '_mro_retur', '_mro_retur_pana', '_order_withdrawal_requested' ) as $m ) { if ( isset( $semne[ $m ] ) ) { $o->update_meta_data( $m, $semne[ $m ] ); } else { $o->delete_meta_data( $m ); } }
	$o->save(); $o->add_order_note( ( mro_retur_doar_schimb( $r ) ? 'Schimb: ' : 'Retur: ' ) . $ce, 0, (bool) get_current_user_id() );
	do_action( 'mro_retur_salvat', $o, $r ); // ce tine de el in alte functii: comanda cu produsele noi, AWB-ul de retur
}

/** Cate bucati se mai pot intoarce din fiecare rand: cele cumparate, fara cele pentru care ai dat deja banii. */
function mro_retur_ramase( WC_Order $o ): array { $r = array(); foreach ( $o->get_items() as $id => $i ) { $n = $i->get_quantity() + $o->get_qty_refunded_for_item( $id ); if ( $n > 0 ) { $r[ $id ] = $n; } } return $r; }
/** Ce poate cere clientul singur: fara produsele facute pentru el sau care se strica repede. Tu le poti inregistra si pe acelea, de exemplu la un defect. */
function mro_retur_deloc( WC_Order $o, int $id ): string { $i = $o->get_item( $id ); return $i && function_exists( 'mro_fara_retur_rand' ) && mro_activ( 'retragere' ) ? mro_fara_retur_rand( $i, true ) : ''; }
function mro_retur_de_cerut( WC_Order $o ): array { return array_filter( mro_retur_ramase( $o ), fn( $id ) => ! mro_retur_deloc( $o, $id ), ARRAY_FILTER_USE_KEY ); }
/** Cantitatile venite dintr-un formular: [rand => bucati], cel mult cate au ramas. */
function mro_retur_ales( WC_Order $o, $cerut ): array {
	$r = array(); $ram = mro_retur_ramase( $o ); foreach ( is_array( $cerut ) ? $cerut : array() as $id => $n ) { $n = min( is_scalar( $n ) ? (int) $n : 0, (int) ( $ram[ (int) $id ] ?? 0 ) ); if ( $n > 0 ) { $r[ (int) $id ] = $n; } } return $r;
}
function mro_retur_tot( WC_Order $o, array $q ): bool { foreach ( mro_retur_ramase( $o ) as $id => $n ) { if ( ( $q[ $id ] ?? 0 ) < $n ) { return false; } } return true; }
/** „Cană de dimineață × 2”, cate un text de fiecare rand; la un schimb, si ce primeste in loc. Randul poate fi sters intre timp din comanda. */
function mro_retur_lista( WC_Order $o, array $q, array $schimb = array() ): array {
	$l = array(); foreach ( $q as $id => $n ) { $i = $o->get_item( $id ); $l[] = html_entity_decode( wp_strip_all_tags( $i ? $i->get_name() : 'Produs' ), ENT_QUOTES, 'UTF-8' ) . " × $n" . ( isset( $schimb[ $id ] ) && function_exists( 'mro_schimb_nume' ) ? ', în schimb: ' . mro_schimb_nume( (int) $schimb[ $id ] ) : '' ); } return $l;
}

/** Cat s-a dat deja inapoi pe fiecare rand al comenzii: [rand => bani]. */
function mro_retur_dat( WC_Order $o ): array {
	$r = array(); foreach ( $o->get_refunds() as $x ) { foreach ( $x->get_items( array( 'line_item', 'shipping', 'fee' ) ) as $i ) { $id = (int) $i->get_meta( '_refunded_item_id' ); $r[ $id ] = ( $r[ $id ] ?? 0 ) - mro_retur_bani( (float) $i->get_total() + (float) $i->get_total_tax() ); } } return $r;
}
/**
 * Socoteala: [produse => [rand => bani], sgr => [randul garantiei => bani], taxe => [livrarea si celelalte taxe ramase], max => cat a mai ramas de dat din comanda, tot => se intoarce tot ce a ramas].
 * Ultima bucata de pe un rand ia si restul de la rotunjiri. O comanda din care s-a schimbat un produs nu se mai intoarce toata: clientul a ramas cu cel nou.
 */
function mro_retur_socoteala( WC_Order $o, array $q ): array {
	$dat = mro_retur_dat( $o ); $ram = mro_retur_ramase( $o ); $p = array(); $t = array(); $suma = fn( $i ) => mro_retur_bani( (float) $i->get_total() + (float) $i->get_total_tax() );
	foreach ( $q as $id => $n ) { $i = $o->get_item( $id ); if ( ! $i ) { continue; } $rest = max( 0, $suma( $i ) - ( $dat[ $id ] ?? 0 ) ); $p[ $id ] = $n >= ( $ram[ $id ] ?? 0 ) ? $rest : min( $rest, (int) round( $suma( $i ) * $n / $i->get_quantity() ) ); }
	$sgr = function_exists( 'mro_sgr_retur' ) ? mro_sgr_retur( $o, $q, $dat ) : array(); $ale = function_exists( 'mro_sgr_taxa' ) ? mro_sgr_taxa( $o ) : array(); // garantia ambalajelor se da inapoi cu produsul, nu cu livrarea
	foreach ( $o->get_items( array( 'shipping', 'fee' ) ) as $id => $i ) { $v = $suma( $i ) - ( $dat[ $id ] ?? 0 ); if ( $v && ! isset( $ale[ $id ] ) ) { $t[ $id ] = $v; } }
	return array( 'produse' => $p, 'sgr' => $sgr, 'taxe' => $t, 'max' => $o->get_date_paid() ? mro_retur_bani( $o->get_remaining_refund_amount() ) : 0, 'tot' => mro_retur_tot( $o, $q ) && ! mro_schimbata( $o ) );
}
/** Cat se da inapoi, in bani. La un retur intreg, cu livrarea, se da tot ce a mai ramas din comanda. */
function mro_retur_suma( array $s, bool $cu_livrarea ): int { return $s['tot'] && $cu_livrarea ? $s['max'] : min( $s['max'], array_sum( $s['produse'] ) + array_sum( $s['sgr'] ) + ( $cu_livrarea ? array_sum( $s['taxe'] ) : 0 ) ); }
/** Partea platita cu un card cadou nu se da in bani, ci se intoarce pe card: [randul cuponului => bani]. */
function mro_retur_card_parte( WC_Order $o, array $q ): array { return function_exists( 'mro_card_parte' ) && mro_activ( 'card-cadou' ) ? mro_card_parte( $o, $q ) : array(); }
function mro_retur_card_pune( WC_Order $o, array $parte ): void { if ( $parte && function_exists( 'mro_card_inapoi' ) && mro_activ( 'card-cadou' ) ) { mro_card_inapoi( $o, $parte ); } }
function mro_retur_card_cadou( WC_Order $o, array $q ): int { return (int) array_sum( mro_retur_card_parte( $o, $q ) ); }

/** Cum se intorc banii: „cont” (transfer facut de tine), „card” (prin procesatorul care a luat plata) sau „credit” (ajung la banca, iar datoria clientului scade). */
function mro_retur_cale( WC_Order $o ): string { $f = mro_fel_plata( $o ); return in_array( $f, array( 'card', 'credit' ), true ) ? $f : 'cont'; }
/** Procesatorul poate da banii inapoi chiar din comanda? */
function mro_retur_automat( WC_Order $o ): bool { $g = 'card' === mro_retur_cale( $o ) ? wc_get_payment_gateway_by_order( $o ) : null; return $g && $g->can_refund_order( $o ); }
/** Comanda nu a plecat inca de la noi? La „În procesare”, un AWB facut inseamna ca probabil a plecat. */
function mro_retur_neplecata( WC_Order $o ): bool { return $o->has_status( array( 'on-hold', 'processing' ) ) && ! mro_expediata( $o ); }
/** Trebuie un IBAN: s-au incasat bani, iar inapoi pleaca doar prin transfer. La comanda inca nelivrata, cu ramburs, nu s-a platit nimic. */
function mro_retur_cere_iban( WC_Order $o ): bool { return 'cont' === mro_retur_cale( $o ) && (float) $o->get_total() > 0 && ( $o->get_date_paid() || $o->has_status( array( 'expediata', 'completed' ) ) ); }

function mro_retur_iban_curat( string $x ): string { return strtoupper( preg_replace( '/[^a-z0-9]/i', '', $x ) ); }
function mro_retur_iban_scris( string $x ): string { return trim( chunk_split( $x, 4, ' ' ) ); }
/** „în contul care se termină în 1234” sau „pe cardul cu care ai plătit”: asa apare in emailuri si pe site, unde nu punem IBAN-ul intreg. */
function mro_retur_unde( WC_Order $o, array $r ): string {
	$c = $r['bani'] ?? mro_retur_cale( $o ); if ( 'card' === $c ) { return 'pe cardul cu care ai plătit'; } if ( 'credit' === $c ) { return 'la tbi bank, în contul creditului tău'; } return $r['iban'] ? 'în contul care se termină în ' . substr( $r['iban'], -4 ) : ( 'bacs' === $o->get_payment_method() ? 'în contul din care ai plătit' : 'prin transfer bancar' );
}
/** Pasul returului, pentru lista de comenzi. */
function mro_retur_text( WC_Order $o ): string {
	$r = mro_retur_deschis( $o ); if ( ! $r ) { return ''; } if ( mro_retur_doar_schimb( $r ) ) { return 'cerut' === $r['pas'] ? 'Schimb de verificat' : 'Schimb pe drum'; }
	return array( 'cerut' => 'Retur de verificat', 'acceptat' => 'Retur pe drum', 'primit' => 'Retur ajuns, de dat banii' )[ $r['pas'] ] . ', până ' . wp_date( 'j M', mro_retur_pana( $r ) );
}
/** Cel mai apropiat termen dintre returururile aflate la un pas, pentru „De făcut azi”. */
function mro_retur_termen( string $pas ): string {
	$l = wc_get_orders( array( 'type' => 'shop_order', 'limit' => 1, 'orderby' => 'meta_value_num', 'order' => 'ASC', 'meta_key' => '_mro_retur_pana', 'meta_query' => array( mro_semn_comanda( '_mro_retur', $pas ) ) ) ); if ( ! $l ) { return ''; } // phpcs:ignore
	$t = (int) $l[0]->get_meta( '_mro_retur_pana' ); return ( $t < time() ? 'termenul a trecut pe ' : 'banii înapoi până pe ' ) . mro_retur_zi( $t );
}

/** Linkul semnat al comenzii: deschide cererea cu produsele ei, iar dupa cerere arata unde a ajuns returul. */
function mro_retur_url( WC_Order $o ): string { return add_query_arg( 'retur', $o->get_id() . '-' . mro_semneaza( 'retur|' . $o->get_id() ), function_exists( 'mro_retragere_url' ) && mro_activ( 'retragere' ) ? mro_retragere_url() : wc_get_page_permalink( 'myaccount' ) ); }
