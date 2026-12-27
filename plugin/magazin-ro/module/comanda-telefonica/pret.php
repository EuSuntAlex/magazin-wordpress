<?php
/**
 * Livrarea si taxa unei comenzi scrise din panou, cu aceleasi reguli ca pe site. Regulile (zone, praguri, easybox, taxa de ramburs) lucreaza pe un cos,
 * deci comanda se pune intr-unul doar in memorie. Cosul, sesiunea si clientul celui care lucreaza in panou se pun la loc dupa.
 */
defined( 'ABSPATH' ) || exit;
if ( class_exists( 'MRO_Cos_Comanda' ) ) { return; }

class MRO_Cos_Comanda extends WC_Cart {
	/** Nu trece prin constructorul WC_Cart: acela leaga cosul de sesiune si de carligele magazinului. */
	public function __construct( WC_Order $o ) {
		$this->session = new WC_Cart_Session( $this ); $this->fees_api = new WC_Cart_Fees(); $l = array(); $s = $st = $t = $tt = 0.0;
		foreach ( $o->get_items() as $id => $i ) {
			$p = $i->get_product(); if ( ! $p ) { continue; } $x = array( 'line_subtotal' => (float) $i->get_subtotal(), 'line_subtotal_tax' => (float) $i->get_subtotal_tax(), 'line_total' => (float) $i->get_total(), 'line_tax' => (float) $i->get_total_tax() );
			$l[ "c$id" ] = array( 'key' => "c$id", 'product_id' => $i->get_product_id(), 'variation_id' => $i->get_variation_id(), 'variation' => array(), 'quantity' => $i->get_quantity(), 'data' => $p, 'line_tax_data' => $i->get_taxes() ) + $x; $s += $x['line_subtotal']; $st += $x['line_subtotal_tax']; $t += $x['line_total']; $tt += $x['line_tax'];
		}
		$this->set_cart_contents( $l ); $this->set_applied_coupons( $o->get_coupon_codes() ); $this->set_totals( array( 'subtotal' => $s, 'subtotal_tax' => $st, 'discount_total' => $s - $t, 'discount_tax' => $st - $tt, 'cart_contents_total' => $t, 'cart_contents_tax' => $tt, 'total' => $t + $tt ) );
	}
	public function get_cart() { return $this->cart_contents; }
}

const MRO_ADRESA = array( 'first_name', 'last_name', 'company', 'address_1', 'address_2', 'city', 'state', 'postcode', 'country', 'phone' );

/** Ruleaza ceva cu comanda pusa in cos, la adresa data. */
function mro_tel_cu_cos( WC_Order $o, array $adresa, callable $f ) {
	$v = array( WC()->session, WC()->customer, WC()->cart ); include_once WC_ABSPATH . 'includes/wc-cart-functions.php'; include_once WC_ABSPATH . 'includes/wc-notice-functions.php'; $c = new WC_Customer();
	foreach ( $adresa as $k => $x ) { $c->{"set_billing_$k"}( $x ); $c->{"set_shipping_$k"}( $x ); }
	try { WC()->session = new class() extends WC_Session {}; WC()->customer = $c; WC()->cart = new MRO_Cos_Comanda( $o ); return $f( WC()->cart ); } finally { WC()->session = $v[0]; WC()->customer = $v[1]; WC()->cart = $v[2]; WC()->shipping()->reset_shipping(); }
}

/**
 * Ce se poate alege la comanda asta: livrari => [id => WC_Shipping_Rate], ramburs => taxa in lei, taxa => randul ei (doar la plata cu ramburs),
 * produse => lei, nu => de ce lipsesc unele livrari, propozitii gata de aratat.
 */
function mro_tel_oferta( WC_Order $o, array $adresa, string $livrare, string $plata ): array {
	return mro_tel_cu_cos( $o, $adresa, function ( WC_Cart $c ) use ( $o, $adresa, $livrare, $plata ) {
		$r = array(); if ( $c->needs_shipping() ) { $p = WC()->shipping()->calculate_shipping( $c->get_shipping_packages() ); $r = $p[0]['rates'] ?? array(); } $nu = array();
		$e = function_exists( 'mro_sameday_fara_easybox' ) && mro_activ( 'sameday' ) && $r ? mro_sameday_fara_easybox( $c ) : ''; if ( $e ) { $nu[] = "Easybox nu e disponibil: $e"; } foreach ( $r ? mro_curieri_legati() : array() as $k ) { $e = $k->fara_punct( $c ); if ( $e ) { $nu[] = $k->setare( 'nume_punct' ) . " nu e disponibil: $e"; } }
		// Harta cu puncte a celorlalti curieri merge doar in pagina de comanda a magazinului.
		$doar = array(); foreach ( $r as $id => $x ) { $k = mro_curier_ales( (string) $x->get_id() ); if ( $k && 'punct' === $k->fel( (string) $x->get_id() ) && null === $k->optiuni_punct( $o, $adresa['state'] ?? '' ) ) { $doar[] = "„{$x->get_label()}”"; unset( $r[ $id ] ); } }
		if ( $doar ) { $u = array_pop( $doar ); $nu[] = ( $doar ? implode( ', ', $doar ) . " și $u se aleg" : "$u se alege" ) . ' doar pe site, de către client: harta e în pluginul curierului.'; }
		$t = function_exists( 'mro_ramburs_taxa' ) && mro_activ( 'taxa-ramburs' ) ? mro_ramburs_taxa( $c, $livrare ) : 0; if ( $t && 'cod' === $plata ) { mro_taxa( $c, 'Taxă ramburs', $t ); }
		return array(
			'livrari' => $r, 'ramburs' => $t, 'taxa' => current( $c->fees_api()->get_fees() ) ?: null, 'produse' => (float) $c->get_total( 'edit' ), 'livrat' => $c->needs_shipping(),
			'nu' => $nu,
		);
	} );
}
function mro_tel_pret( WC_Shipping_Rate $r ): float { return round( (float) $r->get_cost() + array_sum( array_map( 'floatval', $r->get_taxes() ) ), 2 ); }

/** Produsul adaugat din panou primeste TVA-ul pe loc, dupa adresa scrisa in pagina. WooCommerce asteapta butonul „Recalculeaza”, iar fara el comanda s-ar salva cu pretul fara TVA. */
function mro_tel_tva( array $noi, WC_Order $o ): void {
	$a = array(); foreach ( array( 'country', 'state', 'postcode', 'city' ) as $k ) { $a[ $k ] = isset( $_POST[ $k ] ) && is_string( $_POST[ $k ] ) ? wc_clean( wp_unslash( $_POST[ $k ] ) ) : ''; } $a = $o->get_taxable_location( $a['country'] ? $a : array() ); // phpcs:ignore
	foreach ( array_keys( $noi ) as $id ) { $i = $o->get_item( $id, false ); if ( $i ) { $i->calculate_taxes( $a ); $i->save(); } } $o->update_taxes(); $o->calculate_totals( false );
}

/** Comanda la care livrarea si plata se mai pot schimba: neplecata si neplatita. */
function mro_tel_se_poate( WC_Order $o ): bool { return $o->has_status( array( 'auto-draft', 'pending', 'on-hold', 'processing' ) ) && ! $o->get_date_paid() && ! mro_expediata( $o ) && ! mro_e_schimb( $o ) && ! mro_e_emag( $o ); } // la produsele date la schimb nu e nimic de incasat, iar pe eMAG livrarea si plata le-a ales clientul acolo

/** Adresa la care pleaca: cea de livrare, iar cand e goala, cea de facturare. $camp da valoarea scrisa in formular. */
function mro_tel_adresa( callable $camp ): array {
	$t = '' !== trim( $camp( 'shipping_address_1' ) . $camp( 'shipping_city' ) . $camp( 'shipping_state' ) ) ? 'shipping' : 'billing'; $a = array();
	foreach ( array( 'country', 'state', 'city', 'postcode', 'address_1' ) as $k ) { $a[ $k ] = $camp( "{$t}_$k" ); } $a['country'] = $a['country'] ?: WC()->countries->get_base_country(); return $a;
}
/** Adresa clientului dinainte sa aleaga un easybox; pluginul Sameday o tine pe comanda. Uneori scrie peste ea adresa easybox-ului: atunci ramane cea de facturare. */
function mro_tel_acasa( WC_Order $o ): array {
	$s = json_decode( (string) $o->get_meta( '_sameday_shipping_hd_address' ), true ); if ( ! is_array( $s ) ) { return array(); } $e = mro_tel_easybox( (string) $o->get_meta( '_sameday_shipping_locker_id' ) );
	if ( $e && str_replace( '"', '', $e['address'] ?? '' ) === ( $s['_shipping_address_1'] ?? '' ) ) { foreach ( MRO_ADRESA as $k ) { $s[ "_shipping_$k" ] = (string) $o->{"get_billing_$k"}(); } } return $s;
}

/** Livrarea din comanda, ca id de metoda, daca a pus-o caseta si nu a schimbat-o nimeni de mana. */
function mro_tel_a_noastra( WC_Order $o ): string { $m = (array) $o->get_meta( '_mro_tel' ); $s = 0; foreach ( $o->get_items( 'shipping' ) as $i ) { $s += round( (float) $i->get_total() + (float) $i->get_total_tax(), 2 ); } return isset( $m['livrare'] ) && $o->get_items( 'shipping' ) && abs( $s - (float) ( $m['pret'] ?? -1 ) ) < 0.005 ? (string) $m['livrare'] : ''; }

/** Easybox-ul ales pe harta: { id, name, address, city, county, … }. Sameday il numeste cand „id”, cand „lockerId”. */
function mro_tel_easybox( string $json ): array {
	$x = json_decode( $json, true ); if ( ! is_array( $x ) || empty( $x['name'] ) || empty( $x['lockerId'] ?? $x['id'] ?? '' ) ) { return array(); }
	$x = array_map( 'sanitize_text_field', array_filter( $x, 'is_scalar' ) ); $x['lockerId'] = $x['lockerId'] ?? $x['id']; return $x;
}
