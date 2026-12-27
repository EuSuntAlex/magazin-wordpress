<?php
/** O comanda de pe eMAG in panou: caseta ei, semnele din lista de comenzi, cautarea dupa numarul de acolo si ce mai e de facut. */
defined( 'ABSPATH' ) || exit;
if ( function_exists( 'mro_emag_caseta' ) ) { return; }

function mro_emag_caseta( WC_Order $o ): void {
	$n = strtok( $o->get_payment_method_title() ?: 'eMAG', ',' ); $e = (array) $o->get_meta( '_mro_emag' ); $st = array( 0 => 'anulată', 1 => 'nouă', 2 => 'în lucru', 3 => 'pregătită', 4 => 'finalizată', 5 => 'returnată' )[ $e['stare'] ?? -1 ] ?? ''; $rau = (string) $o->get_meta( '_mro_emag_problema' ); $ret = (array) ( $o->get_meta( '_mro_emag_retur' ) ?: array() ); $p = (array) ( $o->get_meta( '_mro_emag_punct' ) ?: array() ); $legat = function_exists( 'mro_emag_pornit' ) && mro_emag_pornit() && mro_emag_a_noastra( $o->get_id() );
	echo '<style>#mro-emag .inside>*{margin:0 0 10px}#mro-emag .inside>:last-child{margin-bottom:0}#mro-emag .rau{border-left:4px solid #b32d2e;padding:2px 0 2px 10px}#mro-emag .rau .button{margin-top:6px}#mro-emag .anuleaza{display:flex;flex-wrap:wrap;gap:6px;align-items:end}#mro-emag .anuleaza label span{display:block}</style>';
	echo '<p>Comanda <strong>' . esc_html( (string) $o->get_meta( '_mro_emag_id' ) ) . '</strong> de pe ' . esc_html( $n ) . ( $st ? ', acum ' . esc_html( $st ) . ' acolo' : '' ) . '. ' . esc_html( mro_emag_plata_text( $o, $e ) ) . ( $p ? ' Clientul o ridică de la ' . esc_html( $p[1] ) . '.' : '' ) . '</p>';
	if ( $rau ) { echo '<div class="rau">' . esc_html( $rau ) . '<br><button type="submit" class="button" name="mro_emag_ce" value="gata">Am rezolvat</button></div>'; } foreach ( $ret as $t ) { echo '<div class="rau"><strong>Retur cerut pe ' . esc_html( $n ) . '.</strong> ' . esc_html( $t ) . '</div>'; }
	if ( $legat && ( $o->has_status( array( 'pending', 'on-hold', 'processing' ) ) || $o->has_status( 'cancelled' ) && ! in_array( (int) ( $e['stare'] ?? 0 ), array( 0, 5 ), true ) ) && ! $o->get_meta( '_mro_awb' ) && ! mro_expediata( $o ) ) {
		echo '<div class="anuleaza"><label><span>Nu o poți trimite? Motivul ajunge și la client</span><select name="mro_emag_motiv"><option value="">Alege motivul</option>'; foreach ( mro_emag_motive( true ) as $k => $t ) { echo '<option value="' . (int) $k . '"' . selected( (int) $o->get_meta( '_mro_emag_motiv' ), $k, false ) . '>' . esc_html( mb_strtoupper( mb_substr( $t, 0, 1 ) ) . mb_substr( $t, 1 ) ) . '</option>'; } echo '</select></label><button type="submit" class="button" name="mro_emag_ce" value="anuleaza">Anulează comanda</button></div>';
	}
	echo '<p class="description">Produsele, prețurile și adresa se schimbă doar în contul de vânzător, iar ce se schimbă acolo ajunge singur aici. Tot acolo se rezolvă retururile: banii îi dă înapoi ' . esc_html( $n ) . '.' . ( $legat ? ' <button type="submit" class="button-link" name="mro_emag_ce" value="citeste">Citește comanda din nou</button>' : '' ) . '</p>';
}
/** „Se plătește la livrare, prin eMAG.” */
function mro_emag_plata_text( WC_Order $o, array $e ): string { $f = (string) $o->get_meta( '_mro_emag_plata' ); return 'ramburs' === $f ? ( empty( $e['platit'] ) ? 'Se plătește la livrare.' : 'Banii de la curier au ajuns la eMAG.' ) : ( empty( $e['platit'] ) ? 'Plata nu e confirmată încă.' : 'E plătită' . ( 'card' === $f ? ' cu cardul.' : ' prin transfer.' ) ); }

/** Butoanele casetei. Pleaca odata cu salvarea comenzii, dupa ce WooCommerce si-a scris campurile. */
function mro_emag_din_caseta( $id ): void {
	$ce = mro_cere( 'mro_emag_ce' ); $o = in_array( $ce, array( 'gata', 'anuleaza', 'citeste' ), true ) ? wc_get_order( $id ) : null; if ( ! $o instanceof WC_Order || ! mro_e_emag( $o ) ) { return; }
	$rau = ''; $fa = function () use ( $ce, $o, &$rau ) {
		if ( 'gata' === $ce ) { $o->delete_meta_data( '_mro_emag_problema' ); $o->save(); return; } if ( ! mro_emag_pornit() || ! mro_emag_a_noastra( $o->get_id() ) ) { return; }
		if ( 'anuleaza' === $ce ) { $rau = mro_emag_anuleaza( $o, absint( mro_cere( 'mro_emag_motiv' ) ) ); return; } $x = mro_emag_comanda_lor( (int) $o->get_meta( '_mro_emag_id' ) ); if ( $x ) { mro_emag_aplica( $o, mro_emag_forma( $x ) ); } else { $rau = 'Comanda nu mai e în contul de vânzător.'; }
	};
	try { $e = MRO_Emag::incearca( "comanda $id, din caseta ei", $fa ); if ( '' !== $e ) { $rau = "S-a oprit la o eroare din magazin: $e. Mai încearcă o dată."; } } catch ( MRO_Curier_Eroare $e ) { $rau = $e->getMessage(); } if ( '' !== $rau ) { WC_Admin_Meta_Boxes::add_error( $rau ); }
}

function mro_emag_porneste_caseta(): void {
	add_action( 'add_meta_boxes', function ( $e, $x ) { $o = $x instanceof WC_Order ? $x : ( $x instanceof WP_Post && 'shop_order' === $x->post_type ? wc_get_order( $x->ID ) : null ); if ( $o && mro_e_emag( $o ) ) { $t = str_replace( '%', '%%', (string) $o->get_payment_method_title() ); add_filter( 'gettext_woocommerce', fn( $r, $x ) => 'Payment via %s' === $x && $t ? "Plată prin $t" : $r, 10, 2 ); add_meta_box( 'mro-emag', strtok( $o->get_payment_method_title() ?: 'eMAG', ',' ), fn() => mro_emag_caseta( $o ), $e, 'normal', 'high' ); } }, 39, 2 );
	add_action( 'woocommerce_process_shop_order_meta', 'mro_emag_din_caseta', 70 ); add_filter( 'woocommerce_hidden_order_itemmeta', fn( $l ) => array_merge( $l, array( '_mro_emag_linie', '_mro_emag_cod', '_mro_sgr', '_mro_sgr_pret' ) ) );
	add_filter( 'woocommerce_admin_order_buyer_name', fn( $t, $o ) => mro_e_emag( $o ) ? "$t (" . strtok( $o->get_payment_method_title() ?: 'eMAG', ',' ) . ')' : $t, 10, 2 );
	foreach ( array( 'woocommerce_order_table_search_query_meta_keys', 'woocommerce_shop_order_search_fields' ) as $f ) { add_filter( $f, fn( $l ) => array_merge( $l, array( '_mro_emag_id' ) ) ); }
	add_filter( 'mro_lista_sub_stare', fn( $t, $o ) => $t || ! mro_e_emag( $o ) ? $t : ( $o->get_meta( '_mro_emag_problema' ) ? 'De verificat' : ( $o->get_meta( '_mro_emag_retur' ) ? 'Retur cerut pe eMAG' : $t ) ), 10, 2 );
	add_filter( 'mro_liste_comenzi', fn( $l ) => $l + array( 'emag' => array( 'de pe eMAG, de verificat', '_mro_emag_problema' ), 'emag-toate' => array( 'de pe eMAG', '_mro_emag_id' ), 'emag-retur' => array( 'cu un retur cerut pe eMAG', '_mro_emag_retur' ) ) );
	add_filter( 'mro_de_facut', fn( $l ) => array_merge( $l, array( array( mro_numara_comenzi( '_mro_emag_problema' ), 'comandă de pe eMAG de verificat', 'comenzi de pe eMAG de verificat', 'admin.php?page=wc-orders&mro_lista=emag' ), array( mro_numara_comenzi( '_mro_emag_retur' ), 'retur cerut pe eMAG, de rezolvat în contul de vânzător', 'retururi cerute pe eMAG, de rezolvat în contul de vânzător', 'admin.php?page=wc-orders&mro_lista=emag-retur' ) ) ) );
	add_filter( 'mro_pregatire_note', fn( $l, $o ) => mro_e_emag( $o ) ? array_merge( $l, array( 'Comandă de pe ' . strtok( $o->get_payment_method_title() ?: 'eMAG', ',' ) . ', numărul ' . $o->get_meta( '_mro_emag_id' ) . '.' ) ) : $l, 10, 2 );
	add_filter( 'mro_factura_articol', function ( $a, $i, $initial ) { $c = ( $initial ?? $i ) instanceof WC_Order_Item_Product ? (string) ( $initial ?? $i )->get_meta( '_mro_emag_cod' ) : ''; return '' === $c ? $a : array( 'cod' => $c ) + $a; }, 10, 3 );
	// Numele dulapului ales sta si pe randul livrarii. Dupa stergere, ce mai vine de pe eMAG nu mai scrie datele la loc.
	mro_curier_sterge_datele( array( '_mro_emag_punct' ) ); add_action( 'woocommerce_privacy_remove_order_personal_data', function ( $o ) { if ( $o instanceof WC_Order && mro_e_emag( $o ) ) { foreach ( $o->get_shipping_methods() as $i ) { $i->set_method_title( 'mro_emag_punct' === $i->get_method_id() ? 'Livrare la un punct de ridicare' : 'Livrare prin curier' ); $i->save(); } } } );
}

/** In lista de produse: pune sau scoate de pe eMAG mai multe deodata. */
function mro_emag_porneste_lista(): void {
	add_filter( 'bulk_actions-edit-product', fn( $a ) => $a + array( 'mro_emag_pune' => 'Pune pe eMAG', 'mro_emag_scoate' => 'Scoate de pe eMAG' ) );
	add_filter( 'handle_bulk_actions-edit-product', function ( $u, $ce, $ids ) {
		if ( ! in_array( $ce, array( 'mro_emag_pune', 'mro_emag_scoate' ), true ) || ! current_user_can( 'edit_products' ) ) { return $u; } $n = 0; $nu = array(); $pune = 'mro_emag_pune' === $ce;
		foreach ( array_map( 'absint', (array) $ids ) as $id ) { $p = wc_get_product( $id ); if ( ! $p ) { continue; } $t = $pune ? mro_emag_de_ce_nu( $p ) : ''; if ( '' !== $t ) { $nu[] = $p->get_name() . ": $t"; continue; } $p->update_meta_data( '_mro_emag', $pune ? 'da' : 'nu' ); $p->save(); ++$n; }
		mro_panou_spune( ( $pune ? ( mro_emag_pornit() ? 'Pleacă spre eMAG: ' : 'Alese pentru eMAG: ' ) : 'Scoase de pe eMAG: ' ) . mro_cate( $n, 'produs', 'produse' ) . '.' . ( $pune ? ( mro_emag_pornit() ? ' Vezi în Magazin > eMAG dacă le mai lipsește ceva.' : ' Pornește sincronizarea din Magazin > eMAG, ca să ajungă acolo.' ) : '' ) . ( $nu ? "\n" . implode( "\n", array_slice( $nu, 0, 10 ) ) : '' ), ! $nu ); return $u;
	}, 10, 3 );
	add_action( 'admin_notices', function () { if ( 'edit-product' === ( get_current_screen()->id ?? '' ) ) { mro_panou_mesaj(); } } );
}
