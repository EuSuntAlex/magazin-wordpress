<?php
/** Ce se face cu FAN Courier din panou: formularul de AWB din comanda, FANbox-ul ales sau schimbat de tine, etichetele, AWB-uri pentru mai multe comenzi si chemarea curierului. */
defined( 'ABSPATH' ) || exit;
if ( function_exists( 'mro_fan_caseta' ) ) { return; }

/** In „Expediere”: formularul sau, dupa ce exista AWB-ul, eticheta si stergerea. Campurile pleaca odata cu salvarea comenzii. */
function mro_fan_caseta( MRO_Fan $f, WC_Order $o ): void {
	$n = $f->awb( $o ); $d = $o->get_meta( '_mro_fan' );
	if ( '' !== $n ) {
		echo '<p class="mro-exp">AWB FAN <strong>' . esc_html( $n ) . '</strong>' . ( is_array( $d ) && $d['cost'] > 0 ? ', costă ' . esc_html( mro_lei( (float) $d['cost'] ) ) . ' cu TVA' : '' ) . '<br><a class="button" target="_blank" rel="noopener" href="' . esc_url( mro_fan_eticheta_url( array( $o->get_id() ) ) ) . '">Printează eticheta</a>' . ( is_array( $d ) ? ' <button type="submit" class="button-link mro-exp__sterge" name="mro_fan_ce" value="sterge">Șterge AWB-ul</button>' : '' ) . '</p>'; return;
	}
	$x = $f->propune( $o ); $punct = $f->la_punct( $o ); $c = fn( $k, $t, $u = '', $w = '70px' ) => '<label>' . esc_html( $t ) . ' <span><input type="text" inputmode="decimal" name="mro_fan[' . $k . ']" value="' . esc_attr( str_replace( '.', ',', (string) $x[ $k ] ) ) . '" style="width:' . $w . '" autocomplete="off">' . ( $u ? " $u" : '' ) . '</span></label>'; $loc = (array) ( $o->get_meta( '_mro_fan_localitati' ) ?: array() );
	echo '<div class="mro-exp mro-exp--forma">';
	if ( $punct ) { $p = (array) $o->get_meta( '_mro_fanbox' ); echo '<label class="lat">FANbox' . ( empty( $p['id'] ) ? ' (clientul nu a ales)' : '' ) . '<span><input type="hidden" name="mro_fan[era]" value="' . esc_attr( $p['id'] ?? '' ) . '"><select name="mro_fan[fanbox]"><option value="">Alege</option>'; foreach ( $f->optiuni_punct( $o, $o->get_shipping_state() ?: $o->get_billing_state() ) as $id => $t ) { echo '<option value="' . esc_attr( (string) $id ) . '"' . selected( (string) ( $p['id'] ?? '' ), (string) $id, false ) . '>' . esc_html( $t ) . '</option>'; } echo '</select></span></label>'; }
	if ( $loc && ! $punct ) { echo '<label class="lat">Localitatea, cum o scrie FAN<span><select name="mro_fan[localitate]">'; foreach ( $loc as $t ) { echo '<option>' . esc_html( (string) $t ) . '</option>'; } echo '</select></span></label>'; }
	echo ( $punct ? '' : $c( 'colete', 'Colete' ) ) . $c( 'kg', 'Greutate', 'kg' ) . $c( 'lung', 'Lungime', 'cm' ) . $c( 'lat', 'Lățime', 'cm' ) . $c( 'inalt', 'Înălțime', 'cm' ) . $c( 'ramburs', 'De încasat', 'lei', '90px' ) . $c( 'asigurat', 'Asigurat la', 'lei', '90px' ); // phpcs:ignore
	echo '<label class="lat">Conținut<span><input type="text" name="mro_fan[continut]" value="' . esc_attr( $x['continut'] ) . '"></span></label><label class="lat">Observații pentru curier<span><input type="text" name="mro_fan[nota]" value="' . esc_attr( $x['nota'] ) . '"></span></label>';
	if ( ! $punct ) { echo '<label class="lat bifa"><input type="checkbox" name="mro_fan[deschide]" value="1"' . checked( (bool) $x['deschide'], true, false ) . '> Clientul poate deschide coletul înainte să plătească</label>'; }
	echo '<p>' . ( $x['ghicit'] ? 'Produsele nu au dimensiuni, deci am pus cutia obișnuită din setări. ' : '' ) . '<button type="submit" class="button button-primary" name="mro_fan_ce" value="fa">Generează AWB</button></p></div>';
}
/** Fara wp_nonce_url: aceea da adresa pregatita pentru HTML, iar aici se foloseste si la redirectionare. */
function mro_fan_eticheta_url( array $ids ): string { return add_query_arg( array( 'action' => 'mro_fan_eticheta', 'ids' => implode( ',', array_map( 'absint', $ids ) ), '_wpnonce' => wp_create_nonce( 'mro_fan_eticheta' ) ), admin_url( 'admin-post.php' ) ); }

function mro_fan_panou( MRO_Fan $f ): void {
	add_action( 'woocommerce_process_shop_order_meta', function ( $id ) use ( $f ) {
		$x = array(); foreach ( (array) wp_unslash( $_POST['mro_fan'] ?? array() ) as $k => $v ) { $x[ sanitize_key( $k ) ] = sanitize_text_field( (string) $v ); } $ce = mro_cere( 'mro_fan_ce' ); $alt = ( $x['fanbox'] ?? '' ) !== ( $x['era'] ?? '' ); // phpcs:ignore
		$o = $alt || in_array( $ce, array( 'fa', 'sterge' ), true ) ? wc_get_order( $id ) : null; if ( ! $o || $f !== mro_curier_al( $o ) && 'fan' !== $o->get_meta( '_mro_curier' ) ) { return; } $era = $f->awb( $o );
		if ( $alt && '' !== $x['fanbox'] && $f->pune_punct( $o, $x['fanbox'] ) ) { $o->save(); $o->add_order_note( 'Alt FANbox, ales din comandă: ' . $f->punct( $o ), 0, true ); } if ( '' === $ce ) { return; }
		if ( 'sterge' === $ce ) { $err = $f->sterge_awb( $o ); } else {
			foreach ( array( 'colete', 'kg', 'lung', 'lat', 'inalt', 'ramburs', 'asigurat' ) as $k ) { if ( isset( $x[ $k ] ) ) { $x[ $k ] = max( 0, (float) mro_numar( $x[ $k ], ',' ) ); } } foreach ( array( 'lung', 'lat', 'inalt' ) as $k ) { if ( isset( $x[ $k ] ) ) { $x[ $k ] = (int) ceil( $x[ $k ] ); } } if ( isset( $x['colete'] ) ) { $x['colete'] = (int) $x['colete']; } $x['deschide'] = empty( $x['deschide'] ) ? 0 : 1;
			$err = $f->fa_awb( $o, $x );
		}
		if ( '' !== $err ) { WC_Admin_Meta_Boxes::add_error( $err ); return; } $o = wc_get_order( $id ); $n = $f->awb( $o ); if ( $n !== $era ) { $o->add_order_note( '' !== $n ? "AWB FAN făcut: $n" : "AWB FAN șters: $era" ); }
	}, 70 );
	add_action( 'admin_post_mro_fan_eticheta', function () use ( $f ) {
		check_admin_referer( 'mro_fan_eticheta' ); if ( ! current_user_can( 'edit_shop_orders' ) ) { wp_die( 'Nu ai acces.', '', array( 'response' => 403 ) ); }
		$l = array_filter( array_map( fn( $id ) => ( $o = wc_get_order( absint( $id ) ) ) ? $f->awb( $o ) : '', explode( ',', mro_cere( 'ids' ) ) ), 'strlen' ); if ( ! $l ) { wp_die( 'Niciuna dintre comenzile alese nu are AWB FAN.' ); }
		try { $pdf = $f->eticheta( array_unique( $l ) ); } catch ( MRO_Curier_Eroare $e ) { wp_die( esc_html( $e->getMessage() ) ); } nocache_headers(); header( 'Content-Type: application/pdf' ); header( 'Content-Disposition: inline; filename="etichete-fan.pdf"' ); header( 'Content-Length: ' . strlen( $pdf ) ); echo $pdf; exit; // phpcs:ignore
	} );
	foreach ( array( 'woocommerce_page_wc-orders', 'edit-shop_order' ) as $e ) {
		add_filter( "bulk_actions-$e", fn( $a ) => $f->cont() ? $a + array( 'mro_fan_fa' => 'FAN Courier: generează AWB-urile', 'mro_fan_eticheta' => 'FAN Courier: printează etichetele', 'mro_fan_cheama' => 'FAN Courier: cheamă curierul' ) : $a );
		add_filter( "handle_bulk_actions-$e", function ( $u, $ce, $ids ) use ( $f ) {
			if ( 'mro_fan_eticheta' === $ce ) { return mro_fan_eticheta_url( (array) $ids ); } if ( ! in_array( $ce, array( 'mro_fan_fa', 'mro_fan_cheama' ), true ) ) { return $u; } $l = array_filter( array_map( 'wc_get_order', array_map( 'absint', (array) $ids ) ), fn( $o ) => $o instanceof WC_Order );
			if ( 'mro_fan_cheama' === $ce ) { mro_panou_spune( ...$f->cheama( $l ) ); return $u; } $n = 0; $rele = array(); $sarite = 0;
			foreach ( $l as $o ) { if ( $f !== mro_curier_al( $o ) || ! $o->has_status( 'processing' ) || $o->get_meta( '_mro_awb' ) ) { ++$sarite; continue; } $err = $f->fa_awb( $o ); if ( '' === $err ) { ++$n; $o = wc_get_order( $o->get_id() ); $o->add_order_note( 'AWB FAN făcut: ' . $f->awb( $o ) ); } else { $rele[] = '#' . $o->get_order_number() . ": $err"; if ( count( $rele ) > 9 ) { break; } } }
			mro_panou_spune( 'AWB-uri făcute: ' . $n . '.' . ( $sarite ? ' Sărite: ' . mro_cate( $sarite, 'comandă', 'comenzi' ) . ' care nu pleacă cu FAN, au deja AWB sau nu sunt „În procesare”.' : '' ) . ( $rele ? "\n" . implode( "\n", $rele ) : '' ), ! $rele ); return $u;
		}, 10, 3 );
	}
	add_action( 'admin_notices', function () { if ( in_array( get_current_screen()->id ?? '', array( 'woocommerce_page_wc-orders', 'edit-shop_order' ), true ) ) { mro_panou_mesaj(); } } );
}
