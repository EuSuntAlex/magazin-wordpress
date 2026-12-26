<?php
/** Caseta „Altă comandă a clientului” din pagina comenzii: ce mai are de primit, cat face impreuna, butonul de unire. */
defined( 'ABSPATH' ) || exit;
if ( function_exists( 'mro_dubla_caseta' ) ) { return; }

function mro_dubla_link( WC_Order $x ): string { return '<a href="' . esc_url( $x->get_edit_order_url() ) . '">#' . esc_html( $x->get_order_number() ) . '</a>'; }
function mro_dubla_plata( WC_Order $x ): string { return $x->get_payment_method_title() ?: 'fără plată'; }

/** Ce e altfel la cealalta comanda si se pierde la unire: [ce, cum e aici, cum e acolo]. */
function mro_dubla_diferente( WC_Order $o, WC_Order $x ): array {
	$a = fn( WC_Order $c ) => trim( (string) preg_replace( '/\s+/u', ' ', wp_strip_all_tags( str_replace( array( '<br/>', '<br />', '<br>' ), ', ', $c->get_formatted_shipping_address() ?: $c->get_formatted_billing_address() ) ) ) );
	$f = fn( WC_Order $c ) => $c->get_billing_company() ?: $c->get_formatted_billing_full_name(); $r = array();
	foreach ( array( 'livrarea' => fn( $c ) => $c->get_shipping_method(), 'adresa' => $a, 'factura pe' => $f, 'plata' => 'mro_dubla_plata' ) as $k => $g ) { $aici = $g( $o ); $acolo = $g( $x ); if ( mb_strtolower( $aici ) !== mb_strtolower( $acolo ) ) { $r[] = array( $k, $aici, $acolo ); } } return $r;
}

function mro_dubla_caseta( WC_Order $o ): void {
	$e = 'esc_html'; $but = fn( $v, $t, $c = '', $q = '' ) => '<button type="submit" class="button ' . $c . '" name="mro_dubla[fa]" value="' . esc_attr( $v ) . '"' . ( $q ? ' data-intreaba="' . esc_attr( $q ) . '"' : '' ) . '>' . $t . '</button>'; $u = (int) $o->get_meta( '_mro_unita_in' );
	echo '<style>#mro-dubla .mro-d-rand{padding:12px 0;border-top:1px solid #ececee}#mro-dubla .mro-d-rand p{margin:0 0 8px}#mro-dubla .mro-d-nota{color:#50575e}#mro-dubla label{display:block;margin:0 0 4px}@media(max-width:782px){#mro-dubla .button{min-height:40px;white-space:normal}#mro-dubla label{padding:4px 0}}</style>';
	if ( $u ) { $x = wc_get_order( $u ); echo '<p>' . ( $x ? 'Produsele ei sunt acum în comanda ' . mro_dubla_link( $x ) . '.' : 'Produsele ei au trecut în altă comandă.' ) . ' Nu o porni din nou: ai trimite totul de două ori.</p>'; return; } // phpcs:ignore
	$frati = mro_colet_frati( $o );
	if ( $frati ) {
		$n = implode( ', ', array_map( 'mro_dubla_link', $frati ) ); $cu = (int) $o->get_meta( '_mro_colet_cu' ); $m = $cu ? wc_get_order( $cu ) : null;
		echo '<p>' . ( $m ? 'Pleacă într-un singur colet cu ' . $n . '. <strong>AWB-ul se face din comanda ' . mro_dubla_link( $m ) . '</strong>, aici nu mai trebuie altul.' : 'În același colet pleacă și ' . $n . '. <strong>AWB-ul se face de aici.</strong>' ) . '</p>'; // phpcs:ignore
		if ( $m ) { echo '<style>[data-sameday-add-awb-order-id],.mro-awb{display:none!important}</style>'; } if ( $o->has_status( array( 'processing', 'on-hold' ) ) && ! ( function_exists( 'mro_awb_al' ) && mro_awb_al( $o )[0] ) ) { echo '<p>' . $but( 'separat', 'Trimite-le separat' ) . '</p>'; } // phpcs:ignore
	}
	$l = mro_dubla_ale( $o ); if ( $l ) { echo '<p>Clientul mai are ' . ( 1 === count( $l ) ? 'o comandă care nu a plecat' : 'comenzi care nu au plecat' ) . '. Le poți trimite într-un singur colet.</p>'; }
	foreach ( $l as $x ) {
		$id = $x->get_id(); $nr = '#' . $x->get_order_number(); $d = $x->get_date_created(); echo '<div class="mro-d-rand"><p><strong>' . mro_dubla_link( $x ) . '</strong>, ' . $e( $d ? wp_date( 'j F, H:i', $d->getTimestamp() ) : '' ) . ', ' . $e( mro_dubla_plata( $x ) ) . ', ' . $e( mro_lei( (float) $x->get_total(), $x->get_currency() ) ) . '<br>' . $e( mro_uneste_produse( $x ) ) . '</p>'; // phpcs:ignore
		$nu = mro_uneste_nu( $o, $x );
		if ( ! $nu ) {
			$dif = mro_dubla_diferente( $o, $x ); if ( $dif ) { echo '<p class="mro-d-nota">Se păstrează ce e în comanda asta: '; echo implode( '; ', array_map( fn( $r ) => $e( "$r[0] „" . ( $r[1] ?: 'nimic' ) . '”' ) . $e( " (în $nr: „" . ( $r[2] ?: 'nimic' ) . '”)' ), $dif ) ) . '.</p>'; } // phpcs:ignore
			$t = fn( bool $g ) => 'total ' . mro_lei( mro_uneste_total( $o, $x, $g ), $o->get_currency() ); $g = mro_uneste_gratis( $o, $x );
			if ( mro_uneste_bani( $o->get_shipping_methods() ) > 0 ) { foreach ( array( 'o' => 'Livrarea se plătește o singură dată', 'gratis' => 'Livrarea e gratuită' ) as $v => $n ) { echo '<label><input type="radio" name="mro_dubla[livrare][' . (int) $id . ']" value="' . $v . '"' . checked( 'gratis' === $v, $g, false ) . '> ' . $e( "$n, " . $t( 'gratis' === $v ) ) . '</label>'; } } else { echo '<p>Împreună: ' . $e( $t( false ) ) . '.</p>'; } // phpcs:ignore
			echo '<p style="margin-top:10px">' . $but( "uneste:$id", $e( "Unește $nr în comanda asta" ), 'button-primary', "Unești comanda $nr în asta? Clientul primește un email cu totalul nou, iar pasul nu se poate întoarce." ) . '</p>'; // phpcs:ignore
		} else {
			$n2 = mro_colet_nu( $o, $x ); echo '<p>' . $e( $nu ) . ' ' . $e( $n2 ?: 'Rămân două comenzi, fiecare cu plata și factura ei, dar pot pleca în același colet.' ) . '</p>'; // phpcs:ignore
			if ( ! $n2 ) { $cap = mro_colet_cap( $o, $x ); $s = mro_uneste_platita( $cap ) ? 0 : mro_uneste_bani( $cap->get_shipping_methods() ); if ( $s > 0 ) { echo '<label><input type="checkbox" name="mro_dubla[fara][' . (int) $id . ']" value="1" checked> ' . $e( 'Scoate livrarea de la comanda cu ramburs, #' . $cap->get_order_number() . ' (−' . mro_lei( $s, $cap->get_currency() ) . '): e plătită la cealaltă' ) . '</label>'; } echo '<p style="margin-top:10px">' . $but( "colet:$id", 'Pune-le în același colet', 'button-primary' ) . '</p>'; } // phpcs:ignore
		} echo '</div>';
	}
	if ( $l ) { echo '<p>' . $but( 'nu', 'Sunt comenzi diferite, nu mă mai întreba', 'button-link' ) . '</p><script>(function(c){c&&c.addEventListener("click",e=>{const b=e.target.closest("[data-intreaba]");if(b&&!confirm(b.dataset.intreaba))e.preventDefault()})})(document.getElementById("mro-dubla"))</script>'; } // phpcs:ignore
}

/** Butonul apasat in caseta. Comanda s-a salvat deja; eroarea apare sus, in pagina. */
function mro_dubla_din_caseta( int $id ): void {
	$v = isset( $_POST['mro_dubla'] ) && is_array( $_POST['mro_dubla'] ) ? wc_clean( wp_unslash( $_POST['mro_dubla'] ) ) : array(); list( $fa, $alta ) = explode( ':', ( $v['fa'] ?? '' ) . ':' ); $o = $fa ? wc_get_order( $id ) : null; if ( ! $o instanceof WC_Order ) { return; } // phpcs:ignore
	$x = $alta ? wc_get_order( absint( $alta ) ) : null; $r = true;
	if ( 'nu' === $fa ) { mro_dubla_nu( $o ); }
	elseif ( 'separat' === $fa ) { mro_colet_desface( $o, 'Comenzile nu mai pleacă în același colet. Fiecare are nevoie de AWB-ul ei.' ); }
	elseif ( ! $x instanceof WC_Order || ! in_array( $x->get_id(), array_map( fn( $y ) => $y->get_id(), mro_dubla_ale( $o ) ), true ) ) { $r = new WP_Error( 'unire', 'Cealaltă comandă a plecat sau s-a schimbat între timp.' ); }
	elseif ( 'uneste' === $fa ) { $r = mro_uneste( $o, $x, 'gratis' === ( $v['livrare'][ $x->get_id() ] ?? '' ) ); }
	elseif ( 'colet' === $fa ) { $r = mro_colet_leaga( $o, $x, ! empty( $v['fara'][ $x->get_id() ] ) ); }
	if ( is_wp_error( $r ) && class_exists( 'WC_Admin_Meta_Boxes' ) ) { WC_Admin_Meta_Boxes::add_error( $r->get_error_message() ); }
}
