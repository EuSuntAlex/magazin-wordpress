<?php
/** Personalizarea dupa comanda: ce se vede pe rand, in emailuri si pe listele de lucru, ce nu se poate returna si datele clientului. */
defined( 'ABSPATH' ) || exit;
if ( function_exists( 'mro_pers_pe_rand' ) ) { return; }

/** Ce a cerut clientul pe un rand al comenzii. */
function mro_pers_pe_rand( $i ): array { $v = $i instanceof WC_Order_Item ? $i->get_meta( '_mro_pers' ) : array(); return is_array( $v ) ? $v : array(); }

/** Pe rand, textul apare exact cum a fost scris, iar poza ca poza. */
function mro_pers_in_comanda( $l, $i ) {
	$v = mro_pers_pe_rand( $i ); if ( ! $v || ! is_array( $l ) ) { return $l; } $panou = is_admin();
	foreach ( $v as $x ) { foreach ( $l as $m ) { if ( $m->key === $x['nume'] && empty( $m->mro_pers ) && strtr( $x['val'], array( '<' => '‹', '>' => '›' ) ) === (string) $m->value ) { $m->mro_pers = 1; $m->display_key = esc_html( $x['nume'] ); $m->display_value = mro_pers_arata( $x, $panou ); break; } } } return $l;
}

/** Comenzile unui email care au produse personalizate. */
function mro_pers_comenzi( string $email ): array { return array_filter( wc_get_orders( array( 'type' => 'shop_order', 'billing_email' => $email, 'limit' => -1 ) ), fn( $o ) => array_filter( $o->get_items(), 'mro_pers_pe_rand' ) ); }
function mro_pers_gdpr_exporta( string $email ): array {
	$d = array(); foreach ( mro_pers_comenzi( $email ) as $o ) { foreach ( $o->get_items() as $id => $i ) { $r = array(); foreach ( mro_pers_pe_rand( $i ) as $v ) { $r[] = array( 'name' => $v['nume'], 'value' => 'poza' === $v['tip'] ? ( mro_pers_poza_este( $v['fisier'] ) ? esc_url( mro_pers_poza_url( $v['fisier'] ) ) : 'poza s-a șters' ) : esc_html( $v['val'] ) ); }
		if ( $r ) { $d[] = array( 'group_id' => 'mro-personalizare', 'group_label' => 'Produse personalizate', 'item_id' => "mro-personalizare-$id", 'data' => array_merge( array( array( 'name' => 'Comanda', 'value' => $o->get_order_number() ), array( 'name' => 'Produs', 'value' => esc_html( $i->get_name() ) ) ), $r ) ); } } } return array( 'data' => $d, 'done' => true );
}
/** Pozele se sterg; textul ramane pe comanda, ca restul ei. O comanda inca in lucru are nevoie de poza. */
function mro_pers_gdpr_sterge( string $email ): array {
	$n = 0; $raman = array(); foreach ( mro_pers_comenzi( $email ) as $o ) { $lucru = $o->has_status( array( 'pending', 'on-hold', 'processing' ) ); foreach ( $o->get_items() as $i ) { foreach ( mro_pers_pe_rand( $i ) as $v ) { if ( 'poza' !== $v['tip'] || ! mro_pers_poza_este( $v['fisier'] ) ) { continue; } if ( $lucru ) { $raman[ $o->get_id() ] = 'Poza din comanda ' . $o->get_order_number() . ' a rămas, fiindcă produsul nu e gata. Se șterge singură la termenul din setări.'; } else { $n += (int) mro_pers_poza_sterge( $v['fisier'] ); } } } }
	return array( 'items_removed' => $n > 0, 'items_retained' => (bool) $raman, 'messages' => array_values( $raman ), 'done' => true );
}
