<?php
/**
 * Unirea a doua comenzi neplatite intr-una singura. Produsele trec cu tot ce stiu: pretul platit, TVA-ul, stocul deja scazut. Adresa, livrarea si plata raman
 * ale comenzii deschise. Cealalta se anuleaza fara sa intoarca stocul si fara email de anulare, iar in ea ramane scris unde s-a dus.
 */
defined( 'ABSPATH' ) || exit;
if ( function_exists( 'mro_uneste' ) ) { return; }

function mro_uneste_platita( WC_Order $o ): bool { return $o->get_date_paid() || ! in_array( $o->get_payment_method(), array( 'cod', 'bacs', 'cheque' ), true ); }
/** De ce nu se pot uni intr-o singura comanda. Gol = se pot. */
function mro_uneste_nu( WC_Order $o, WC_Order $x ): string {
	foreach ( array( $o, $x ) as $c ) {
		$n = 'Comanda #' . $c->get_order_number(); if ( mro_uneste_platita( $c ) ) { return "$n e plătită deja."; }
		if ( 'yes' === $c->get_meta( '_order_withdrawal_requested' ) || $c->get_meta( '_mro_retururi' ) || $c->get_refunds() ) { return "$n are un retur."; } if ( $c->get_meta( '_mro_colet_are' ) ) { return "$n pleacă deja în același colet cu alta."; }
	} return $o->get_currency() === $x->get_currency() ? '' : 'Comenzile sunt în monede diferite.';
}
function mro_uneste_e_ramburs( WC_Order_Item_Fee $f ): bool { return 'Taxă ramburs' === $f->get_name(); }
function mro_uneste_bani( iterable $randuri ): float { $s = 0.0; foreach ( $randuri as $i ) { $s += (float) $i->get_total() + (float) $i->get_total_tax(); } return $s; }

/** Pragul de livrare gratuita la adresa comenzii, 0 daca nu e niciunul. */
function mro_uneste_prag( WC_Order $o ): float {
	$a = fn( $k ) => $o->{"get_shipping_$k"}() ?: $o->{"get_billing_$k"}(); $z = WC_Shipping_Zones::get_zone_matching_package( array( 'destination' => array( 'country' => $a( 'country' ), 'state' => $a( 'state' ), 'postcode' => $a( 'postcode' ) ) ) );
	foreach ( $z->get_shipping_methods( true ) as $m ) { if ( 'free_shipping' === $m->id && in_array( $m->requires, array( 'min_amount', 'either' ), true ) ) { return (float) $m->min_amount; } } return 0.0;
}
/** Se propune livrarea gratuita: produsele la un loc trec de prag sau cealalta comanda o avea deja asa. */
function mro_uneste_gratis( WC_Order $o, WC_Order $x ): bool {
	if ( mro_uneste_bani( $o->get_shipping_methods() ) <= 0 ) { return false; } $p = mro_uneste_prag( $o );
	return ( $p > 0 && mro_uneste_bani( $o->get_items() ) + mro_uneste_bani( $x->get_items() ) + 0.004 >= $p ) || ( ! mro_e_ridicare( $x ) && mro_uneste_bani( $x->get_shipping_methods() ) <= 0 );
}
/** Taxa de ramburs dispare daca produsele la un loc trec de suma de la care e gratuita. */
function mro_uneste_fara_taxa( float $produse ): bool { $g = mro_activ( 'taxa-ramburs' ) ? (float) mro_set( 'taxa-ramburs', 'gratuit' ) : 0.0; return $g > 0 && $produse >= $g; }
/** Totalul la care se ajunge, aratat inainte de buton. */
function mro_uneste_total( WC_Order $o, WC_Order $x, bool $gratis ): float {
	$p = mro_uneste_bani( $o->get_items() ) + mro_uneste_bani( $x->get_items() ); $t = $gratis ? 0.0 : mro_uneste_bani( $o->get_shipping_methods() );
	foreach ( $o->get_items( 'fee' ) as $f ) { $t += mro_uneste_e_ramburs( $f ) && mro_uneste_fara_taxa( $p ) ? 0 : mro_uneste_bani( array( $f ) ); } foreach ( $x->get_items( 'fee' ) as $f ) { $t += mro_uneste_e_ramburs( $f ) ? 0 : mro_uneste_bani( array( $f ) ); } return round( $p + $t, 2 );
}
function mro_uneste_produse( WC_Order $o ): string { return implode( ', ', array_map( fn( $i ) => $i->get_quantity() . ' × ' . wp_strip_all_tags( $i->get_name() ), $o->get_items() ) ); }
/** Un rand al comenzii, copiat in alta, cu tot ce are scris pe el. */
function mro_uneste_muta( WC_Order $o, WC_Order_Item $i, WC_Order $x ): void { $n = clone $i; $n->set_id( 0 ); $n->add_meta_data( '_mro_din', $x->get_id(), true ); $o->add_item( $n ); }

/** Pune comanda $x in $o. Intoarce true sau de ce nu s-a putut. */
function mro_uneste( WC_Order $o, WC_Order $x, bool $gratis ) {
	if ( ! mro_dubla_libera( $o ) || ! mro_dubla_libera( $x ) || $o->get_id() === $x->get_id() ) { return new WP_Error( 'unire', 'Una dintre comenzi s-a schimbat între timp. Reîncarcă pagina.' ); } $nu = mro_uneste_nu( $o, $x ); if ( $nu ) { return new WP_Error( 'unire', $nu ); }
	$t = mro_uneste_total( $o, $x, $gratis ); if ( 'cod' === $o->get_payment_method() && function_exists( 'mro_ramburs_se_poate' ) && mro_activ( 'taxa-ramburs' ) && ! mro_ramburs_se_poate( $t ) ) { return new WP_Error( 'unire', 'Împreună fac ' . mro_lei( $t ) . ', iar la livrare se pot plăti cel mult ' . mro_lei( (float) mro_set( 'taxa-ramburs', 'maxim' ) ) . '. Trimite-le separat sau cere plata prin transfer.' ); }
	if ( ! mro_zavor( 'mro_zavor_unire', 60 ) ) { return new WP_Error( 'unire', 'Se unesc alte comenzi chiar acum. Încearcă din nou peste un minut.' ); }
	$d = $o->get_data_store(); $numarata = (bool) $d->get_recorded_sales( $o ); $pune = function ( bool $da ) use ( $o, $d, $numarata ) { $numarata && $d->set_recorded_sales( $o->get_id(), $da ); };
	try {
		// De la 11.4, WooCommerce numara singur ca vandut orice rand pus intr-o comanda deja numarata. Randurile de aici s-au numarat o data, la comanda lor.
		$pune( false );
		foreach ( $x->get_items() as $i ) { mro_uneste_muta( $o, $i, $x ); } foreach ( $x->get_items( 'fee' ) as $f ) { if ( ! mro_uneste_e_ramburs( $f ) ) { mro_uneste_muta( $o, $f, $x ); } }
		// Acelasi cupon pe amandoua: un singur rand, cu reducerile adunate. Folosirea in plus o scade WooCommerce, cand anuleaza cealalta comanda; la un cupon mutat, se pune la loc.
		$are = array(); $noi = array(); foreach ( $o->get_items( 'coupon' ) as $c ) { $are[ $c->get_code() ] = $c; }
		foreach ( $x->get_items( 'coupon' ) as $c ) { $v = $are[ $c->get_code() ] ?? null; if ( $v ) { $v->set_discount( (float) $v->get_discount() + (float) $c->get_discount() ); $v->set_discount_tax( (float) $v->get_discount_tax() + (float) $c->get_discount_tax() ); $v->save(); } else { mro_uneste_muta( $o, $c, $x ); $noi[] = $c->get_code(); } }
		if ( $gratis ) { foreach ( $o->get_shipping_methods() as $s ) { $s->set_total( 0 ); $s->set_taxes( array( 'total' => array() ) ); $s->save(); } }
		foreach ( $o->get_items( 'fee' ) as $id => $f ) { if ( mro_uneste_e_ramburs( $f ) && mro_uneste_fara_taxa( mro_uneste_bani( $o->get_items() ) ) ) { $o->remove_item( $id ); } }
		if ( ! $o->get_customer_id() && $x->get_customer_id() && strtolower( $o->get_billing_email() ) === strtolower( $x->get_billing_email() ) ) { $o->set_customer_id( $x->get_customer_id() ); } // una facuta fara cont: comanda unita ramane in contul lui
		if ( $x->get_customer_note() ) { $o->set_customer_note( trim( $o->get_customer_note() . "\n" . $x->get_customer_note() ) ); }
		// Termenele: cel mai lung. Data estimata a livrarii vine de la comanda mai noua.
		foreach ( array( '_mro_plata_pana', '_mro_pleaca_din' ) as $k ) { if ( (string) $x->get_meta( $k ) > (string) $o->get_meta( $k ) ) { $o->update_meta_data( $k, $x->get_meta( $k ) ); } } if ( $x->get_id() > $o->get_id() && $x->get_meta( '_mro_livrare_estimata' ) ) { $o->update_meta_data( '_mro_livrare_estimata', $x->get_meta( '_mro_livrare_estimata' ) ); }
		$o->save(); $o = wc_get_order( $o->get_id() ); $o->update_taxes(); $o->calculate_totals( false ); $o->save(); $pune( true ); $o = wc_get_order( $o->get_id() );
		do_action( 'mro_comenzi_unite', $o, $x ); // ce tin alte functii pe comanda: soldul cardului cadou, punctele, ambalajul
		foreach ( $noi as $k ) { $c = new WC_Coupon( $k ); if ( $c->get_id() ) { $c->increase_usage_count( $o->get_user_id() ?: $o->get_billing_email() ); } }

		// Stocul si vanzarile s-au numarat deja si acum sunt ale comenzii unite: anularea nu are ce sa intoarca.
		$x = wc_get_order( $x->get_id() ); foreach ( $x->get_items() as $i ) { $i->delete_meta_data( '_reduced_stock' ); $i->save(); } $d->set_stock_reduced( $x->get_id(), false ); $d->set_recorded_sales( $x->get_id(), false );
		$x = wc_get_order( $x->get_id() ); $semn = (string) $o->get_meta( '_mro_dubla' ); $x->update_meta_data( '_mro_unita_in', $o->get_id() ); $x->delete_meta_data( '_mro_dubla' ); $x->update_status( 'cancelled', "Unită cu comanda #{$o->get_order_number()}, în care sunt acum toate produsele." );
		$o = wc_get_order( $o->get_id() ); $o->add_order_note( "Am unit aici comanda #{$x->get_order_number()}: " . mro_uneste_produse( $x ) . '. ' . ( $gratis ? 'Livrarea e gratuită.' : 'Livrarea se plătește o singură dată.' ), 0, true );
		mro_dubla_curata( $semn ); $o = wc_get_order( $o->get_id() ); mro_uneste_email( $o, $x, 'unite' ); if ( ! mro_dubla_ale( $o ) ) { mro_dubla_porneste_awb( $o ); }
		if ( function_exists( 'mro_factura_activa' ) && mro_activ( 'facturi' ) && mro_facturi_merg() && mro_factura_activa( $o ) ) { mro_factura_acum( $o, array( 'refa', 'ceruta' ) ); } return true;
	} finally { $pune( true ); mro_descuie( 'mro_zavor_unire' ); }
}
function mro_uneste_email( WC_Order $o, WC_Order $x, string $fel ): void { $e = WC()->mailer()->get_emails()['MRO_Email_Unite'] ?? null; if ( $e && $o->get_billing_email() ) { mro_in_limba( mro_limba_comenzii( $o ), fn() => $e->trigger( $o, $x, $fel ) ); } }
