<?php
/** Ce tine un schimb inceput pana la capat. Porneste odata cu retururile, si cu functia „Schimb de produs” oprita: ea hotaraste doar daca se pot cere altele. */
defined( 'ABSPATH' ) || exit;
if ( function_exists( 'mro_schimb_urmeaza' ) ) { return; }

function mro_schimb_urmeaza(): void {
	if ( ! function_exists( 'mro_retururi' ) ) { return; }
	add_filter( 'mro_retur_acceptat', 'mro_schimb_verifica_acceptarea', 5, 3 ); add_filter( 'mro_retur_acceptat', 'mro_schimb_la_acceptare', 20, 2 ); add_action( 'mro_retur_salvat', 'mro_schimb_dupa_inchidere', 10, 2 );
	add_action( 'template_redirect', 'mro_schimb_renunt_primit', 5 ); add_action( 'mro_retur_la_acceptare', 'mro_schimb_cand', 10, 2 ); add_filter( 'woocommerce_hidden_order_itemmeta', fn( $l ) => array_merge( $l, array( '_mro_in_locul' ) ) );

	// Emailurile WooCommerce care ar vorbi despre plata, anulare sau bani inapoi. Raman „a plecat” si „a ajuns”.
	$e = fn( $o ) => $o instanceof WC_Order && mro_e_schimb( $o );
	foreach ( array( 'customer_on_hold_order', 'customer_processing_order', 'new_order', 'customer_review_request' ) as $k ) { add_filter( "woocommerce_email_enabled_$k", fn( $da, $o = null ) => $da && ! $e( $o ), 20, 2 ); }
	foreach ( array( 'cancelled_order', 'customer_cancelled_order' ) as $k ) { add_filter( "woocommerce_email_enabled_$k", fn( $da, $o = null ) => $da && ! ( $e( $o ) && mro_schimb_neincheiat( $o ) ), 20, 2 ); }
	foreach ( array( 'customer_refunded_order', 'customer_partially_refunded_order' ) as $k ) { add_filter( "woocommerce_email_enabled_$k", fn( $da, $o = null, $email = null ) => $da && ! mro_rambursare_schimb( $email->refund ?? null ), 20, 3 ); }
	add_filter( 'woocommerce_should_send_review_request', fn( $da, $o ) => $da && ! $e( $o ), 20, 2 );

	// Comanda noua, la client: nu e nimic de platit.
	add_filter( 'woocommerce_get_order_item_totals', function ( $l, $o ) use ( $e ) { if ( $e( $o ) && isset( $l['payment_method'] ) ) { $l['payment_method']['value'] = 'Schimb, nu ai nimic de plătit'; } return $l; }, 20, 2 );
	add_filter( 'mro_pas_plata', fn( $p, $o ) => $e( $o ) ? mro_schimb_pas( $o ) : $p, 10, 2 );
	add_filter( 'mro_urmarire_mesaj', fn( $t, $o ) => $e( $o ) && $o->has_status( 'cancelled' ) && mro_schimb_neincheiat( $o ) ? 'Schimbul nu mai are loc, deci am anulat comanda asta.' : $t, 10, 2 );
	add_filter( 'mro_urmarire_jos', fn( $h, $o ) => $e( $o ) ? $h . mro_schimb_de_unde( $o ) : $h, 20, 2 );
	add_action( 'woocommerce_view_order', function ( $id ) use ( $e ) { $o = wc_get_order( $id ); echo $e( $o ) ? mro_schimb_de_unde( $o ) : ''; }, 3 ); // phpcs:ignore

	// Comanda noua, la tine. Una uitata tine stocul blocat, deci dupa 14 zile apare in „De făcut azi”.
	add_filter( 'mro_liste_comenzi', fn( $l ) => $l + array( 'schimburi' => array( 'cu produse date la schimb', '_mro_schimb_din' ) ) );
	add_filter( 'mro_de_facut', fn( $l ) => array_merge( $l, array( array( mro_schimburi_in_asteptare( 14 ), 'schimb la care produsele vechi nu au venit în 14 zile', 'schimburi la care produsele vechi nu au venit în 14 zile', 'admin.php?page=wc-orders&status=wc-on-hold&mro_lista=schimburi', 'cele noi sunt puse deoparte din stoc' ) ) ) );
	add_filter( 'mro_pregatire_note', fn( $l, $o ) => $e( $o ) ? array_merge( $l, array( 'Produse date la schimb: nimic de încasat.' ) ) : $l, 10, 2 );
	add_filter( 'mro_lista_sub_stare', function ( $t, $o ) use ( $e ) { $v = ! $t && $e( $o ) ? mro_schimb_veche( $o ) : null; return $v ? 'Schimb pentru #' . $v->get_order_number() : $t; }, 10, 2 );
	add_action( 'add_meta_boxes', function ( $ecran, $x ) use ( $e ) {
		$n = $x instanceof WC_Order ? $x : ( $x instanceof WP_Post && 'shop_order' === $x->post_type ? wc_get_order( $x->ID ) : null ); if ( ! $e( $n ) ) { return; } $o = mro_schimb_veche( $n );
		add_meta_box( 'mro-schimb', $o ? 'Schimb pentru comanda #' . $o->get_order_number() : 'Schimb de produs', fn() => mro_schimb_caseta( $n, $o ), $ecran, 'normal', 'high' );
	}, 30, 2 );
}

/** Cand pleaca produsele noi: alegi la acceptare, pentru schimbul asta. */
function mro_schimb_cand( WC_Order $o, array $r ): void {
	if ( empty( $r['schimb'] ) ) { return; } $platita = (bool) $o->get_date_paid(); $acum = $platita && 'acum' === mro_set( 'schimb-produs', 'cand' );
	echo '<fieldset class="mro-r-camp"><legend>Trimit produsele noi</legend><label><input type="radio" name="mro_retur[trimite]" value="dupa"' . checked( $acum, false, false ) . '> după ce primesc produsele vechi</label><label><input type="radio" name="mro_retur[trimite]" value="acum"' . checked( $acum, true, false ) . ( $platita ? '' : ' disabled' ) . '> imediat, fără să le aștept</label>' . ( $platita ? '' : '<span class="mro-r-nota">Comanda nu e încasată încă, deci produsele noi nu pot pleca înainte.</span>' ) . '</fieldset>';
}

/** In lista cererilor incheiate: unde sunt produsele noi. */
function mro_schimb_unde( array $r ): string { $n = mro_schimb_noua( $r ); return $n && ! $n->has_status( 'cancelled' ) ? 'Cele noi sunt în comanda <a href="' . esc_url( $n->get_edit_order_url() ) . '">#' . esc_html( $n->get_order_number() ) . '</a>.' : ''; }

/** Caseta din comanda noua: de unde vine si ce asteapta. */
function mro_schimb_caseta( WC_Order $n, ?WC_Order $o ): void {
	if ( ! $o ) { echo '<p>Comanda veche a fost ștearsă, deci schimbul nu se mai încheie singur. ' . ( mro_schimb_asteapta( $n ) ? 'Dacă produsele vechi au ajuns, treci tu comanda asta în „În procesare”. Dacă nu mai vin, anuleaz-o, ca cele noi să se întoarcă în stoc.' : 'Nu ai nimic de încasat.' ) . '</p>'; return; }
	$gata = (int) $n->get_meta( '_mro_schimb_gata' ); $link = '<a href="' . esc_url( $o->get_edit_order_url() ) . '#mro-retur">comanda #' . esc_html( $o->get_order_number() ) . '</a>';
	if ( $gata ) { $t = 'Produsele vechi au ajuns pe ' . esc_html( mro_retur_zi( $gata ) ) . '.'; } elseif ( $n->has_status( 'cancelled' ) ) { $t = 'Schimbul nu mai are loc.'; }
	else { $t = mro_schimb_asteapta( $n ) ? 'Produsele sunt puse deoparte și așteaptă să ajungă cele vechi. Atunci apeși „Am primit produsele” în ' . $link . ', iar comanda asta trece singură în lucru.' : 'Produsele pleacă înainte să ajungă cele vechi. Când ajung, apeși „Am primit produsele” în ' . $link . '.'; }
	echo '<p>Produsele de aici merg în locul celor din ' . $link . ', la prețul plătit pentru ele. Nu ai nimic de încasat.</p><p>' . $t . '</p>'; // phpcs:ignore
}
