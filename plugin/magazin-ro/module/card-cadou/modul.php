<?php
/** Card cadou: un produs obisnuit, bifat „Card cadou”. Dupa plata se face un cod cu soldul lui, trimis destinatarului. Soldul ramas se poate folosi mai tarziu. */
defined( 'ABSPATH' ) || exit;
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
		add_filter( 'woocommerce_add_cart_item_data', function ( $d, $id ) use ( $e ) { if ( $e( wc_get_product( $id ) ) ) { $d['mro_card'] = array( 'email' => sanitize_email( mro_cere( 'mro_card_email' ) ), 'dela' => mro_cere( 'mro_card_dela' ), 'mesaj' => sanitize_textarea_field( wp_unslash( $_REQUEST['mro_card_mesaj'] ?? '' ) ) ); } return $d; }, 10, 2 ); // phpcs:ignore
		add_filter( 'woocommerce_get_item_data', function ( $l, $x ) { if ( ! empty( $x['mro_card'] ) ) { $l[] = array( 'key' => 'Pentru', 'value' => $x['mro_card']['email'] ); } return $l; }, 10, 2 );
		add_filter( 'woocommerce_product_add_to_cart_url', fn( $u, $p ) => $e( $p ) ? $p->get_permalink() : $u, 10, 2 );
		add_filter( 'woocommerce_product_supports', fn( $d, $f, $p ) => 'ajax_add_to_cart' === $f && $e( $p ) ? false : $d, 10, 3 );
		add_filter( 'woocommerce_product_add_to_cart_text', fn( $t, $p ) => $e( $p ) ? 'Alege cardul' : $t, 30, 2 );
		add_action( 'woocommerce_checkout_create_order_line_item', function ( $i, $k, $x ) { if ( ! empty( $x['mro_card'] ) ) { $i->add_meta_data( 'Pentru', $x['mro_card']['email'] ); $i->add_meta_data( '_mro_card', $x['mro_card'] ); } }, 10, 3 );
		$emite = function ( $id ) use ( $e ) {
			$o = wc_get_order( $id ); if ( ! $o || $o->get_meta( '_mro_carduri' ) ) { return; }
			$coduri = array();
			foreach ( $o->get_items() as $i ) {
				$c = $i->get_meta( '_mro_card' ); $p = $i->get_product(); if ( ! $c || ! $e( $p ) ) { continue; }
				for ( $n = 0; $n < $i->get_quantity(); $n++ ) {
					$cod = 'CADOU-' . strtoupper( implode( '-', str_split( substr( mro_nou_token(), 0, 12 ), 4 ) ) ); $v = (float) $p->get_regular_price( 'edit' );
					$k = new WC_Coupon(); $k->set_code( $cod ); $k->set_discount_type( 'fixed_cart' ); $k->set_amount( $v ); $k->set_date_expires( strtotime( '+' . max( 1, (int) mro_set( 'card-cadou', 'luni' ) ) . ' months' ) ); $k->set_description( 'Card cadou, comanda ' . $o->get_order_number() ); $k->update_meta_data( '_mro_sold', $v ); $k->save();
					$coduri[] = $cod;
					mro_email( $c['email'], 'Ai primit un card cadou de la ' . $c['dela'], 'Ai primit un cadou', '<p>' . esc_html( $c['dela'] ) . ' ți-a trimis un card cadou de ' . wc_price( $v ) . '.</p>' . ( $c['mesaj'] ? '<blockquote>' . nl2br( esc_html( $c['mesaj'] ) ) . '</blockquote>' : '' ) . '<p>Codul tău: <strong style="font-size:20px">' . esc_html( $cod ) . '</strong></p><p>Se scrie la „Cupon”, când comanzi. Ce nu folosești rămâne pe card. Valabil până la ' . esc_html( wp_date( 'j F Y', $k->get_date_expires()->getTimestamp() ) ) . '.</p>' . mro_buton_email( wc_get_page_permalink( 'shop' ), 'Vezi produsele' ) );
				}
			}
			if ( $coduri ) { $o->update_meta_data( '_mro_carduri', $coduri ); $o->save(); $o->add_order_note( 'Carduri cadou trimise: ' . implode( ', ', $coduri ) ); }
		};
		// Unele procesatoare schimba doar starea comenzii, fara „plata incheiata”. La ramburs, cardul pleaca abia dupa ce vin banii.
		add_action( 'woocommerce_payment_complete', $emite ); add_action( 'woocommerce_order_status_completed', $emite ); add_action( 'woocommerce_order_status_processing', fn( $id, $o ) => 'cod' === $o->get_payment_method() ? null : $emite( $id ), 10, 2 );
		$sold = function ( $o, int $semn ) {
			if ( $semn < 0 === (bool) $o->get_meta( '_mro_sold_scazut' ) ) { return; }
			$f = false;
			foreach ( $o->get_items( 'coupon' ) as $c ) {
				$k = new WC_Coupon( $c->get_code() ); if ( ! $k->get_id() || '' === $k->get_meta( '_mro_sold' ) ) { continue; }
				$s = round( (float) $k->get_meta( '_mro_sold' ) + $semn * ( (float) $c->get_discount() + (float) $c->get_discount_tax() ), 2 ); $f = true;
				if ( $s < 0 ) { $o->add_order_note( 'Cardul cadou ' . strtoupper( $c->get_code() ) . ' a fost folosit între timp și la altă comandă: din reducerea dată aici lipsesc ' . wp_strip_all_tags( wc_price( -$s ) ) . '.' ); $s = 0; }
				$k->update_meta_data( '_mro_sold', $s ); $k->set_amount( $s ); $k->save();
			}
			if ( $f ) { $o->update_meta_data( '_mro_sold_scazut', $semn < 0 ? 1 : '' ); $o->save(); }
		};
		// O comanda cu plata refuzata, trimisa din nou, se scade abia cand schimba starea: inca un refuz nu ar mai intoarce soldul.
		add_action( 'woocommerce_checkout_order_processed', fn( $id, $d, $o ) => $o->has_status( 'failed' ) ? null : $sold( $o, -1 ), 20, 3 );
		foreach ( array( 'cancelled', 'refunded', 'failed', 'returnata' ) as $s ) { add_action( "woocommerce_order_status_$s", fn( $id, $o ) => $sold( $o, 1 ), 20, 2 ); }
		// O plata reluata dupa refuz sau venita dupa anulare: soldul s-a intors pe card, deci se scade din nou. Daca l-a cheltuit intre timp, plata nu mai porneste.
		foreach ( array( 'pending', 'on-hold', 'processing', 'expediata', 'completed' ) as $s ) { add_action( "woocommerce_order_status_$s", fn( $id, $o ) => $sold( $o, -1 ), 5, 2 ); }
		add_action( 'woocommerce_before_pay_action', function ( $o ) {
			foreach ( $o->get_meta( '_mro_sold_scazut' ) ? array() : $o->get_items( 'coupon' ) as $c ) {
				$k = new WC_Coupon( $c->get_code() ); if ( ! $k->get_id() || '' === $k->get_meta( '_mro_sold' ) || (float) $k->get_meta( '_mro_sold' ) + 0.005 >= (float) $c->get_discount() + (float) $c->get_discount_tax() ) { continue; }
				wc_add_notice( 'Cardul cadou ' . esc_html( strtoupper( $c->get_code() ) ) . ' a fost folosit între timp la altă comandă și nu mai acoperă reducerea de aici. Fă o comandă nouă, cu soldul rămas.', 'error' );
			}
		} );
		add_filter( 'woocommerce_coupon_is_valid', fn( $v, $k ) => '' !== $k->get_meta( '_mro_sold' ) && (float) $k->get_meta( '_mro_sold' ) <= 0 ? throw new Exception( 'Cardul cadou nu mai are sold.' ) : $v, 10, 2 );
	},
);
