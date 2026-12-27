<?php
/**
 * Comenzile aceluiasi client, venite la putin timp una de alta. Se cauta dupa telefon (ultimele noua cifre) si dupa email, la cateva secunde dupa ce
 * comanda intra in lucru, nu in timp ce clientul asteapta pagina. Cele gasite poarta acelasi semn, _mro_dubla: numarul celei mai vechi dintre ele.
 */
defined( 'ABSPATH' ) || exit;
if ( function_exists( 'mro_dubla_chei' ) ) { return; }

function mro_dubla_chei( WC_Order $o ): array { $t = substr( (string) preg_replace( '/\D/', '', $o->get_billing_phone() ), -9 ); $e = strtolower( trim( $o->get_billing_email() ) ); return array_merge( 9 === strlen( $t ) ? array( "t$t" ) : array(), $e ? array( "e$e" ) : array() ); }

/** Mai poate fi pusa in colet cu alta: are ce sa plece, nu a plecat, nu are AWB si nu e deja unita. Schimburile si comenzile de pe eMAG au drumul lor. */
function mro_dubla_libera( WC_Order $o ): bool {
	return $o->has_status( array( 'processing', 'on-hold' ) ) && $o->get_shipping_methods() && ! mro_e_emag( $o ) && ! $o->get_meta( '_mro_unita_in' ) && ! $o->get_meta( '_mro_schimb_din' ) && ! $o->get_meta( '_mro_colet_cu' ) && ! $o->get_meta( '_mro_awb' ) && ! ( function_exists( 'mro_awb_al' ) && mro_awb_al( $o )[0] );
}
function mro_dubla_cu_semn( string $s ): array { return '' === $s ? array() : wc_get_orders( array( 'type' => 'shop_order', 'limit' => 50, 'orderby' => 'ID', 'order' => 'ASC', 'meta_key' => '_mro_dubla', 'meta_value' => $s ) ); } // phpcs:ignore

/** Cauta perechea unei comenzi. Cu $toate, cautarea ceruta de tine: fara limita de ore si fara sa tina cont ca ai zis odata „sunt diferite”. */
function mro_dubla_cauta( int $id, bool $toate = false ): int {
	$o = wc_get_order( $id ); $ore = (float) mro_set( 'comenzi-duble', 'ore' ); if ( ! $o instanceof WC_Order || ( $ore <= 0 && ! $toate ) || ! mro_dubla_libera( $o ) || ! ( $k = mro_dubla_chei( $o ) ) ) { return 0; }
	$t = $o->get_date_created() ? $o->get_date_created()->getTimestamp() : time(); $s = (int) ( $ore * HOUR_IN_SECONDS ); $nu = $toate ? array() : array_map( 'intval', (array) ( $o->get_meta( '_mro_nu_uni' ) ?: array() ) );
	$l = wc_get_orders( array( 'type' => 'shop_order', 'status' => array( 'wc-processing', 'wc-on-hold' ), 'limit' => 300, 'orderby' => 'date', 'order' => 'DESC' ) + ( $toate ? array() : array( 'date_created' => ( $t - $s ) . '...' . ( $t + $s ) ) ) );
	$l = array_values( array_filter( $l, fn( $x ) => $x->get_id() !== $id && ! in_array( $x->get_id(), $nu, true ) && array_intersect( $k, mro_dubla_chei( $x ) ) && mro_dubla_libera( $x ) ) ); if ( ! $l ) { return 0; }
	$semn = (string) ( current( array_filter( array_map( fn( $x ) => (string) $x->get_meta( '_mro_dubla' ), $l ) ) ) ?: min( $id, ...array_map( fn( $x ) => $x->get_id(), $l ) ) ); $nou = (string) $o->get_meta( '_mro_dubla' ) !== $semn;
	foreach ( array_merge( array( $o ), $l ) as $x ) { if ( $toate ) { $x->delete_meta_data( '_mro_nu_uni' ); } if ( $toate || (string) $x->get_meta( '_mro_dubla' ) !== $semn ) { $x->update_meta_data( '_mro_dubla', $semn ); $x->save(); } }
	if ( $nou ) { $o->add_order_note( 'Același client mai are ' . ( 1 === count( $l ) ? 'comanda' : 'comenzile' ) . ' #' . implode( ', #', array_map( fn( $x ) => $x->get_order_number(), $l ) ) . ', neplecată încă. Le poți uni din caseta „Altă comandă a clientului”.' ); } return count( $l );
}
/** Daca pagina comenzii sau AWB-ul automat ajung inaintea cautarii, ea se face acum. */
function mro_dubla_acum( WC_Order $o ): WC_Order { if ( ! as_has_scheduled_action( 'mro_dubla_cauta', array( $o->get_id() ), 'magazin-ro' ) ) { return $o; } as_unschedule_action( 'mro_dubla_cauta', array( $o->get_id() ), 'magazin-ro' ); mro_dubla_cauta( $o->get_id() ); return wc_get_order( $o->get_id() ) ?: $o; }

/** Celelalte comenzi neplecate ale clientului, cele mai vechi intai. */
function mro_dubla_ale( WC_Order $o ): array {
	$s = (string) $o->get_meta( '_mro_dubla' ); if ( '' === $s || ! mro_dubla_libera( $o ) ) { return array(); } $nu = array_map( 'intval', (array) ( $o->get_meta( '_mro_nu_uni' ) ?: array() ) );
	return array_values( array_filter( mro_dubla_cu_semn( $s ), fn( $x ) => $x->get_id() !== $o->get_id() && ! in_array( $x->get_id(), $nu, true ) && mro_dubla_libera( $x ) ) );
}
/** Dupa ce una a plecat, s-a unit sau a fost anulata: semnul ramane doar cat timp mai sunt cel putin doua de pus impreuna. */
function mro_dubla_curata( string $s ): void {
	$l = mro_dubla_cu_semn( $s ); $bune = array_filter( $l, fn( $x ) => (bool) mro_dubla_ale( $x ) );
	foreach ( array_diff_key( $l, $bune ) as $x ) { $x->delete_meta_data( '_mro_dubla' ); $x->save(); mro_dubla_porneste_awb( $x ); }
}
function mro_dubla_porneste_awb( WC_Order $o ): void { if ( function_exists( 'mro_awb_programeaza' ) && mro_activ( 'stari-comanda' ) ) { mro_awb_programeaza( $o, 1 ); } }
/** „Sunt comenzi diferite”: nu mai intreaba de ele. O comanda noua a clientului intreaba doar de ea. */
function mro_dubla_nu( WC_Order $o ): void {
	$l = array_merge( array( $o ), mro_dubla_ale( $o ) ); $ids = array_map( fn( $x ) => $x->get_id(), $l ); $s = (string) $o->get_meta( '_mro_dubla' );
	foreach ( $l as $x ) { $x->update_meta_data( '_mro_nu_uni', array_values( array_unique( array_merge( (array) ( $x->get_meta( '_mro_nu_uni' ) ?: array() ), array_diff( $ids, array( $x->get_id() ) ) ) ) ) ); $x->save(); } mro_dubla_curata( $s );
}
