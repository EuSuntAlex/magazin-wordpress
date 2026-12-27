<?php
/** Card cadou: un produs obisnuit, bifat „Card cadou”. Dupa plata se face un cod cu soldul lui, trimis destinatarului. Soldul ramas se poate folosi mai tarziu. */
defined( 'ABSPATH' ) || exit;
if ( ! function_exists( 'mro_card_parte' ) ) {
	/**
	 * Cat din banii de pe cardurile cadou tine de produsele date: [randul cuponului => bani]. Restul reducerii de pe un produs vine din alte cupoane, deci
	 * se ia dupa ponderea cardului in toate reducerile comenzii. Ce s-a intors deja pe card nu se mai numara; ultimul produs intors ia tot ce a ramas.
	 */
	function mro_card_parte( WC_Order $o, array $q ): array {
		if ( ! $o->get_meta( '_mro_sold_scazut' ) ) { return array(); } $b = fn( $x ) => (int) round( 100 * (float) $x ); $rest = array(); $card = 0; $toate = 0; $red = 0; $ramane = false;
		foreach ( $o->get_items( 'coupon' ) as $id => $c ) { $d = $b( (float) $c->get_discount() + (float) $c->get_discount_tax() ); $toate += $d; $k = new WC_Coupon( $c->get_code() ); if ( $k->get_id() && '' !== $k->get_meta( '_mro_sold' ) ) { $card += $d; $rest[ $id ] = $d - (int) $c->get_meta( '_mro_inapoi' ); } }
		$rest = array_filter( $rest, fn( $x ) => $x > 0 ); if ( ! $rest || ! $toate ) { return array(); }
		foreach ( $o->get_items() as $id => $i ) { $n = $q[ $id ] ?? 0; $red += $n * $b( (float) $i->get_subtotal() + (float) $i->get_subtotal_tax() - (float) $i->get_total() - (float) $i->get_total_tax() ) / max( 1, $i->get_quantity() ); $ramane = $ramane || $i->get_quantity() + $o->get_qty_refunded_for_item( $id ) > $n; }
		return mro_imparte( $ramane ? min( array_sum( $rest ), (int) round( $red * $card / $toate ) ) : array_sum( $rest ), $rest );
	}
	/** Cardurile cadou folosite in comanda: [[randul cuponului, cuponul]]. */
	function mro_card_folosite( WC_Order $o ): array { return array_values( array_filter( array_map( fn( $c ) => array( $c, new WC_Coupon( $c->get_code() ) ), $o->get_items( 'coupon' ) ), fn( $x ) => $x[1]->get_id() && '' !== $x[1]->get_meta( '_mro_sold' ) ) ); }
	/** Cat ia din card randul lui din comanda, fara ce s-a intors deja pe el. */
	function mro_card_ia( WC_Order_Item_Coupon $c ): float { return round( (float) $c->get_discount() + (float) $c->get_discount_tax() - (int) $c->get_meta( '_mro_inapoi' ) / 100, 2 ); }
	/** Cardurile care nu mai au cat iau din comanda. Cativa bani in plus vin din rotunjirea TVA-ului. */
	function mro_card_lipsa( WC_Order $o ): array { return array_filter( mro_card_folosite( $o ), fn( $x ) => (float) $x[1]->get_meta( '_mro_sold' ) + 0.05 < mro_card_ia( $x[0] ) ); }
	/**
	 * Un singur proces umbla deodata la soldul cardurilor, iar soldul se citeste atunci din nou: altfel doua comenzi trimise in aceeasi clipa ar vedea amandoua acelasi
	 * sold si l-ar cheltui de doua ori. Daca nu ii vine randul in cinci secunde, lucreaza oricum: o comanda nu se pierde pentru asta.
	 */
	function mro_card_pe_rand( WC_Order $o, callable $f ) {
		$am = mro_zavor_rand( 'mro_carduri_sold', 30 );
		try { mro_proaspat( ...array_map( fn( $x ) => $x[1]->get_id(), mro_card_folosite( $o ) ) ); return $f(); } finally { if ( $am ) { mro_descuie( 'mro_carduri_sold' ); } }
	}
	/** Pune sumele inapoi pe carduri si tine minte pe comanda cat a pus, ca o anulare de mai tarziu sa nu le mai puna o data. */
	function mro_card_inapoi( WC_Order $o, array $parte ): void { if ( $parte ) { mro_card_pe_rand( $o, fn() => mro_card_pune( $o, $parte ) ); } }
	function mro_card_pune( WC_Order $o, array $parte ): void {
		foreach ( $parte as $id => $x ) {
			$c = $o->get_item( $id, false ); $k = $c ? new WC_Coupon( $c->get_code() ) : null; if ( ! $k || ! $k->get_id() || $x <= 0 ) { continue; }
			$s = round( (float) $k->get_meta( '_mro_sold' ) + $x / 100, 2 ); $k->update_meta_data( '_mro_sold', $s ); $k->set_amount( $s ); $k->save(); $c->update_meta_data( '_mro_inapoi', (int) $c->get_meta( '_mro_inapoi' ) + $x ); $c->save();
			$o->add_order_note( 'Pe cardul cadou ' . strtoupper( $c->get_code() ) . ' s-au întors ' . mro_lei( $x / 100, $o->get_currency() ) . '.' );
		}
	}
}
return array(
	'titlu' => 'Carduri cadou', 'grup' => 'vanzare', 'descriere' => 'Clientul cumpără un card, scrie cui îl trimite și un mesaj. Destinatarul primește codul pe email. Soldul nefolosit rămâne pe card.',
	'setari' => array( 'luni' => array( 'eticheta' => 'Valabil (luni)', 'tip' => 'numar', 'implicit' => 12 ) ),
	'porneste' => function () {
		$e = fn( $p ) => $p && 'yes' === ( $p->is_type( 'variation' ) ? wc_get_product( $p->get_parent_id() ) : $p )->get_meta( '_mro_card' );
		add_action( 'woocommerce_product_options_general_product_data', fn() => woocommerce_wp_checkbox( array( 'id' => '_mro_card', 'label' => 'Card cadou', 'description' => 'Bifează și „Virtual”. Valoarea cardului este prețul normal.' ) ) );
		add_action( 'woocommerce_admin_process_product_object', fn( $p ) => isset( $_POST['product-type'] ) ? $p->update_meta_data( '_mro_card', isset( $_POST['_mro_card'] ) ? 'yes' : '' ) : null ); // phpcs:ignore
		add_action( 'woocommerce_before_add_to_cart_button', function () use ( $e ) {
			if ( $e( mro_produs() ) ) { echo '<div class="mro-card-date"><label>Emailul destinatarului<input class="mro-camp" type="email" name="mro_card_email" required></label><label>De la<input class="mro-camp" name="mro_card_dela" maxlength="80" required></label><label>Mesaj (opțional)<textarea class="mro-camp" name="mro_card_mesaj" rows="3" maxlength="400"></textarea></label></div>'; }
		} );
		add_filter( 'woocommerce_add_to_cart_validation', function ( $ok, $id ) use ( $e ) { if ( $ok && $e( wc_get_product( $id ) ) && ! is_email( mro_cere( 'mro_card_email' ) ) ) { wc_add_notice( 'Scrie emailul destinatarului.', 'error' ); return false; } return $ok; }, 10, 2 );
		add_filter( 'mro_adauga_direct', fn( $da, $p ) => $da && ! $e( $p ), 10, 2 );
		add_filter( 'woocommerce_add_cart_item_data', function ( $d, $id ) use ( $e ) { if ( empty( $d['mro_card'] ) && $e( wc_get_product( $id ) ) ) { $d['mro_card'] = array( 'email' => sanitize_email( mro_cere( 'mro_card_email' ) ), 'dela' => mro_cere( 'mro_card_dela' ), 'mesaj' => sanitize_textarea_field( wp_unslash( $_REQUEST['mro_card_mesaj'] ?? '' ) ) ); } return $d; }, 10, 2 ); // phpcs:ignore
		add_filter( 'woocommerce_get_item_data', function ( $l, $x ) { if ( ! empty( $x['mro_card'] ) ) { $l[] = array( 'key' => 'Pentru', 'value' => $x['mro_card']['email'] ); } return $l; }, 10, 2 );
		add_filter( 'woocommerce_product_add_to_cart_url', fn( $u, $p ) => $e( $p ) ? $p->get_permalink() : $u, 10, 2 );
		add_filter( 'woocommerce_product_supports', fn( $d, $f, $p ) => 'ajax_add_to_cart' === $f && $e( $p ) ? false : $d, 10, 3 );
		add_filter( 'woocommerce_product_add_to_cart_text', fn( $t, $p ) => $e( $p ) ? 'Alege cardul' : $t, 30, 2 );
		add_action( 'woocommerce_checkout_create_order_line_item', function ( $i, $k, $x ) { if ( ! empty( $x['mro_card'] ) ) { $i->add_meta_data( 'Pentru', $x['mro_card']['email'] ); $i->add_meta_data( '_mro_card', $x['mro_card'] ); } }, 10, 3 );
		$fa = function ( WC_Order $o ) use ( $e ) {
			$coduri = array();
			foreach ( $o->get_items() as $i ) {
				$c = $i->get_meta( '_mro_card' ); $p = $i->get_product(); if ( ! $c || ! $e( $p ) ) { continue; }
				for ( $n = 0; $n < $i->get_quantity(); $n++ ) {
					$cod = 'CADOU-' . strtoupper( implode( '-', str_split( substr( mro_nou_token(), 0, 12 ), 4 ) ) ); $v = (float) $p->get_regular_price( 'edit' );
					$k = new WC_Coupon(); $k->set_code( $cod ); $k->set_discount_type( 'fixed_cart' ); $k->set_amount( $v ); $k->set_date_expires( strtotime( '+' . max( 1, (int) mro_set( 'card-cadou', 'luni' ) ) . ' months' ) ); $k->set_description( 'Card cadou, comanda ' . $o->get_order_number() ); $k->update_meta_data( '_mro_sold', $v ); $k->save();
					$coduri[] = $cod;
					mro_in_limba( mro_limba_comenzii( $o ), fn() => mro_email( $c['email'], 'Ai primit un card cadou de la ' . $c['dela'], 'Ai primit un cadou', '<p>' . esc_html( $c['dela'] ) . ' ți-a trimis un card cadou de ' . esc_html( mro_lei( $v, $o->get_currency() ) ) . '.</p>' . ( $c['mesaj'] ? '<blockquote>' . nl2br( esc_html( $c['mesaj'] ) ) . '</blockquote>' : '' ) . '<p>Codul tău: <strong style="font-size:20px">' . esc_html( $cod ) . '</strong></p><p>Se scrie la „Cupon”, când comanzi. Ce nu folosești rămâne pe card. Valabil până la ' . esc_html( wp_date( 'j F Y', $k->get_date_expires()->getTimestamp() ) ) . '.</p>' . mro_buton_email( wc_get_page_permalink( 'shop' ), 'Vezi produsele' ) ) );
				}
			}
			if ( $coduri ) { $o->update_meta_data( '_mro_carduri', $coduri ); $o->save(); $o->add_order_note( 'Carduri cadou trimise: ' . implode( ', ', $coduri ) ); }
		};
		// Banca si pagina de dupa plata confirma uneori aceeasi plata in aceeasi clipa: cine ajunge al doilea nu mai face inca un rand de carduri.
		$emite = function ( $id ) use ( $fa ) {
			$gata = fn( $o ) => ! $o instanceof WC_Order || $o->get_meta( '_mro_carduri' ) || ! array_filter( $o->get_items(), fn( $i ) => $i->get_meta( '_mro_card' ) ); $z = "mro_carduri_$id"; if ( $gata( wc_get_order( $id ) ) || ! mro_zavor( $z, 120 ) ) { return; }
			try { mro_proaspat( (int) $id ); $o = wc_get_order( $id ); if ( ! $gata( $o ) ) { $fa( $o ); } } finally { mro_descuie( $z ); }
		};
		// Unele procesatoare schimba doar starea comenzii, fara „plata incheiata”. La ramburs, cardul pleaca abia dupa ce vin banii.
		add_action( 'woocommerce_payment_complete', $emite ); add_action( 'woocommerce_order_status_completed', $emite ); add_action( 'woocommerce_order_status_processing', fn( $id, $o ) => 'cod' === $o->get_payment_method() ? null : $emite( $id ), 10, 2 );
		$misca = function ( $o, int $semn ) {
			$x = wc_get_order( $o->get_id() ); if ( $x && $semn < 0 === (bool) $x->get_meta( '_mro_sold_scazut' ) ) { return; } // a facut-o deja alt proces, pentru aceeasi comanda
			foreach ( mro_card_folosite( $o ) as list( $c, $k ) ) {
				$s = round( (float) $k->get_meta( '_mro_sold' ) + $semn * mro_card_ia( $c ), 2 );
				if ( $s < -0.05 ) { $o->add_order_note( 'Cardul cadou ' . strtoupper( $c->get_code() ) . ' a fost folosit între timp și la altă comandă: din reducerea dată aici lipsesc ' . mro_lei( -$s, $o->get_currency() ) . '.' ); } $s = max( 0, $s );
				$k->update_meta_data( '_mro_sold', $s ); $k->set_amount( $s ); $k->save();
			}
			$o->update_meta_data( '_mro_sold_scazut', $semn < 0 ? 1 : '' ); $o->save();
		};
		$sold = fn( $o, int $semn ) => $semn < 0 === (bool) $o->get_meta( '_mro_sold_scazut' ) || ! mro_card_folosite( $o ) ? null : mro_card_pe_rand( $o, fn() => $misca( $o, $semn ) );
		// O comanda cu plata refuzata, trimisa din nou, se scade abia cand schimba starea: inca un refuz nu ar mai intoarce soldul.
		// Se scade inaintea celorlalte (puncte, abonari): o comanda oprita aici nu lasa nimic in urma.
		add_action( 'woocommerce_checkout_order_processed', function ( $id, $d, $o ) use ( $misca ) {
			if ( $o->has_status( 'failed' ) || $o->get_meta( '_mro_sold_scazut' ) || ! mro_card_folosite( $o ) ) { return; }
			$rau = mro_card_pe_rand( $o, function () use ( $o, $misca ) { $l = mro_card_lipsa( $o ); if ( ! $l ) { $misca( $o, -1 ); } return $l; } ); if ( ! $rau ) { return; }
			list( $c, $k ) = current( $rau ); $cod = strtoupper( $c->get_code() ); if ( WC()->cart ) { WC()->session->set( 'refresh_totals', true ); if ( (float) $k->get_meta( '_mro_sold' ) <= 0 ) { WC()->cart->remove_coupon( $c->get_code() ); } }
			mro_opreste_comanda( $o, "cardul cadou $cod fusese folosit cu o clipă înainte la altă comandă.", "Cardul cadou $cod a fost folosit între timp la altă comandă și nu mai acoperă reducerea de aici. Verifică totalul și trimite din nou comanda." );
		}, 2, 3 );
		foreach ( array( 'cancelled', 'refunded', 'failed', 'returnata' ) as $s ) { add_action( "woocommerce_order_status_$s", fn( $id, $o ) => $sold( $o, 1 ), 20, 2 ); }
		// O plata reluata dupa refuz sau venita dupa anulare: soldul s-a intors pe card, deci se scade din nou. Daca l-a cheltuit intre timp, plata nu mai porneste.
		foreach ( array( 'pending', 'on-hold', 'processing', 'expediata', 'completed' ) as $s ) { add_action( "woocommerce_order_status_$s", fn( $id, $o ) => $sold( $o, -1 ), 5, 2 ); }
		// Doua comenzi unite: soldul s-a scazut deja, iar semnul trece odata cu cuponul, ca anularea celei vechi sa nu intoarca banii pe card.
		add_action( 'mro_comenzi_unite', function ( $o, $x ) { if ( $x->get_meta( '_mro_sold_scazut' ) ) { $o->update_meta_data( '_mro_sold_scazut', 1 ); $o->save(); $x->delete_meta_data( '_mro_sold_scazut' ); $x->save(); } }, 10, 2 );
		add_action( 'woocommerce_before_pay_action', function ( $o ) {
			foreach ( $o->get_meta( '_mro_sold_scazut' ) ? array() : mro_card_lipsa( $o ) as list( $c ) ) {
				wc_add_notice( 'Cardul cadou ' . esc_html( strtoupper( $c->get_code() ) ) . ' a fost folosit între timp la altă comandă și nu mai acoperă reducerea de aici. Fă o comandă nouă, cu soldul rămas.', 'error' );
			}
		} );
		add_filter( 'woocommerce_hidden_order_itemmeta', fn( $l ) => array_merge( $l, array( '_mro_inapoi' ) ) );
		add_filter( 'woocommerce_coupon_is_valid', fn( $v, $k ) => '' !== $k->get_meta( '_mro_sold' ) && (float) $k->get_meta( '_mro_sold' ) <= 0 ? throw new Exception( 'Cardul cadou nu mai are sold.' ) : $v, 10, 2 );
	},
);
