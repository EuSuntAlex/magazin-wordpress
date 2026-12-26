<?php
/** Caseta „Livrare și plată” din comanda si salvarea ei. Preturile se recalculeaza la salvare: cele din pagina sunt doar de vazut. */
defined( 'ABSPATH' ) || exit;
if ( function_exists( 'mro_tel_optiuni' ) ) { return; }

/** Felurile de plata pornite: [id => nume]. */
function mro_tel_plati(): array { $r = array(); foreach ( WC()->payment_gateways()->payment_gateways() as $id => $g ) { if ( 'yes' === $g->enabled ) { $r[ $id ] = wp_strip_all_tags( $g->get_title() ); } } return (array) apply_filters( 'mro_plati_telefon', $r ); }

/** Curierul la care punctul de ridicare se alege dintr-o lista, daca livrarea asta e una la punct. */
function mro_tel_la_punct( string $livrare ): ?MRO_Curier { $k = mro_curier_ales( $livrare ); return $k && 'punct' === $k->fel( $livrare ) ? $k : null; }
/** Optiunile, cu preturi si total. $livrare, $plata si $punct sunt cele alese acum; null = inca nu s-a ales nimic. */
function mro_tel_optiuni( WC_Order $o, array $adresa, ?string $livrare, ?string $plata, ?string $punct = null ): string {
	$nou = $o->has_status( 'auto-draft' ); $are = (bool) $o->get_items( 'shipping' ); $plati = mro_tel_plati(); $plata = $plata ?? ( $o->get_payment_method() ?: ( $nou && isset( $plati['cod'] ) ? 'cod' : '' ) );
	$livrare = $livrare ?? mro_tel_a_noastra( $o ); $x = mro_tel_oferta( $o, $adresa, $livrare, $plata ); $l = $x['livrari']; if ( '' === $livrare && $nou && ! $are && $l ) { $livrare = (string) array_key_first( $l ); $x = mro_tel_oferta( $o, $adresa, $livrare, $plata ); } if ( $livrare && ! isset( $l[ $livrare ] ) ) { $livrare = ''; }
	if ( ! $o->get_items() ) { return '<p>Adaugă întâi produsele, în caseta de mai sus. Aici apar apoi livrările, cu prețul lor.</p>'; }
	$pret = fn( float $p ) => $p > 0 ? mro_lei( $p ) : 'gratuit'; $radio = fn( $n, $v, $ales, $t, $p = '' ) => '<label><input type="radio" name="mro_tel[' . $n . ']" value="' . esc_attr( $v ) . '"' . checked( $ales, true, false ) . '> <span>' . esc_html( $t ) . '</span>' . ( '' !== $p ? ' <b>' . esc_html( $p ) . '</b>' : '' ) . '</label>'; $vechi = 0; $nume = array();
	foreach ( $o->get_items( 'shipping' ) as $i ) { $vechi += (float) $i->get_total() + (float) $i->get_total_tax(); $nume[] = $i->get_name(); }
	$h = '<fieldset><legend>Livrarea</legend>'; foreach ( $l as $id => $r ) { $h .= $radio( 'livrare', $id, $livrare === (string) $id, $r->get_label(), $pret( mro_tel_pret( $r ) ) ); }
	if ( ! $x['livrat'] ) { $h .= '<p>Produsele nu au nevoie de livrare.</p>'; } elseif ( ! $are || '' === mro_tel_a_noastra( $o ) || '' === $livrare ) { $h .= $radio( 'livrare', '', '' === $livrare, $are ? 'Las-o cum e: ' . implode( ', ', $nume ) : 'Fără livrare', $are ? $pret( $vechi ) : '' ); }
	$k = mro_tel_la_punct( $livrare ); if ( $k ) { $pct = $k->optiuni_punct( $o, $adresa['state'] ) ?? array(); $era = mro_tel_punct( $k, $o ); $h .= '<p class="mro-tel__punct"><label>' . esc_html( $k->setare( 'nume_punct' ) ) . ': <select name="mro_tel[punct]"><option value="">' . ( $pct ? 'alege din listă' : 'nu e niciunul în județul acesta' ) . '</option>'; foreach ( $pct as $id => $t ) { $h .= '<option value="' . esc_attr( (string) $id ) . '"' . selected( $punct ?? $era, (string) $id, false ) . '>' . esc_html( $t ) . '</option>'; } $h .= '</select></label></p>'; }
	foreach ( $x['nu'] as $t ) { $h .= '<p class="mro-tel__nota">' . esc_html( $t ) . '</p>'; } if ( $x['livrat'] && ! $l ) { $h .= '<p class="mro-tel__nota">Nu livrăm la adresa asta. Verifică țara și județul.</p>'; }
	if ( $nou && '' === $adresa['city'] ) { $h .= '<p class="mro-tel__nota">Adresa clientului se scrie sus, la Facturare. <button type="button" class="button-link" data-adresa>Scrie-o acum</button></p>'; }
	$h .= '</fieldset><fieldset><legend>Plata</legend>'; $transport = isset( $l[ $livrare ] ) ? mro_tel_pret( $l[ $livrare ] ) : $vechi; $f = $x['taxa']; $tf = 0.0;
	if ( $f ) { $tf = (float) $f->amount + array_sum( $f->mro_tva ?? array() ); } elseif ( '' === $livrare ) { $tf = mro_tel_taxe( $o, true ); } $alte = mro_tel_taxe( $o, false ); $total = $x['produse'] + $transport + $tf + $alte;
	$loc = str_starts_with( $livrare, 'local_pickup' ) && function_exists( 'mro_ridicare_plata' ) && mro_activ( 'ridicare' );
	foreach ( $plati as $id => $t ) { if ( 'cod' === $id && $loc ) { $t = mro_ridicare_plata(); if ( ! $t ) { $h .= '<p class="mro-tel__nota">Rambursul e plata la curier. Ca să încasezi când vine clientul, pornește „Se poate plăti la ridicare” din Magazin > Funcții.</p>'; continue; } } if ( 'cod' === $id && function_exists( 'mro_ramburs_se_poate' ) && mro_activ( 'taxa-ramburs' ) && ! mro_ramburs_se_poate( $total ) ) { $h .= '<p class="mro-tel__nota">Rambursul se poate alege până la ' . esc_html( mro_lei( (float) mro_set( 'taxa-ramburs', 'maxim' ) ) ) . '.</p>'; continue; } $h .= $radio( 'plata', $id, $id === $plata, $t, 'cod' === $id && $x['ramburs'] ? '+' . mro_lei( $x['ramburs'] ) : '' ); }
	if ( $plata && ! isset( $plati[ $plata ] ) ) { $h .= $radio( 'plata', $plata, true, $o->get_payment_method_title() ?: $plata ); }
	$parti = array_filter( array( 'produse ' . mro_lei( $x['produse'] ), $transport > 0 ? 'livrare ' . mro_lei( $transport ) : ( $livrare ? 'livrare gratuită' : '' ), $tf > 0 ? 'taxa de ramburs ' . mro_lei( $tf ) : '', $alte > 0 ? 'alte taxe ' . mro_lei( $alte ) : '' ) );
	return $h . '</fieldset><p class="mro-tel__total"><strong>Total: ' . esc_html( mro_lei( round( $total, 2 ) ) ) . '</strong> <span>(' . esc_html( implode( ' + ', $parti ) ) . ')</span></p>';
}
/** Punctul scris acum in comanda, ca id din lista. */
function mro_tel_punct( MRO_Curier $k, WC_Order $o ): string { $p = $k->mete ? $o->get_meta( $k->mete[0] ) : ''; return is_array( $p ) ? (string) ( $p['id'] ?? '' ) : ''; }
/** Taxele din comanda: cea de ramburs sau celelalte (ambalaj, taxe scrise de mana), in lei cu TVA. */
function mro_tel_taxe( WC_Order $o, bool $ramburs ): float { $s = 0.0; foreach ( $o->get_items( 'fee' ) as $i ) { if ( $ramburs === ( 'Taxă ramburs' === $i->get_name() ) ) { $s += (float) $i->get_total() + (float) $i->get_total_tax(); } } return $s; }

function mro_tel_caseta( WC_Order $o ): void {
	$nou = $o->has_status( 'auto-draft' ); $e = mro_tel_easybox( (string) $o->get_meta( '_sameday_shipping_locker_id' ) ); $cont = get_option( 'woocommerce_samedaycourier_settings', array() ); $tara = WC()->countries->get_base_country();
	echo '<style>#mro-telefon fieldset{margin:0 0 14px;padding:0;border:0}#mro-telefon legend{font-weight:600;margin-bottom:4px;padding:0}#mro-telefon fieldset label{display:block;padding:4px 0}#mro-telefon label b{margin-left:6px;font-weight:600}#mro-telefon .mro-tel__nota,#mro-telefon .mro-tel__total span{color:#50575e}#mro-telefon [aria-busy=true]{opacity:.55}#mro-telefon .mro-tel__easybox{margin:0 0 14px;padding:10px 12px;border:1px solid #c3c4c7}#mro-telefon .mro-tel__easybox[data-lipsa]{border-color:#b32d2e}#mro-telefon .mro-tel__punct{margin:0 0 8px}#mro-telefon .mro-tel__punct select{max-width:100%}#mro-telefon [data-lipsa] select{border-color:#b32d2e}#mro-telefon .mro-tel__total{font-size:14px;margin:0 0 14px}@media(min-width:783px){#mro-telefon [data-optiuni]{display:grid;grid-template-columns:1fr 1fr;gap:0 28px}#mro-telefon .mro-tel__total{grid-column:1/-1}}@media(max-width:782px){#mro-telefon fieldset label{padding:9px 0}}</style>';
	echo '<div data-mro-tel data-comanda="' . (int) $o->get_id() . '" data-nou="' . (int) $nou . '" data-url="' . esc_url( WC_AJAX::get_endpoint( 'mro_telefon' ) ) . '" data-jeton="' . esc_attr( wp_create_nonce( 'mro' ) ) . '" data-utilizator="' . esc_attr( strtolower( (string) ( $cont['user'] ?? '' ) ) ) . '" data-tara="' . esc_attr( $tara ) . '"><div data-optiuni aria-live="polite">' . mro_tel_optiuni( $o, mro_tel_adresa( fn( $k ) => (string) $o->{"get_$k"}() ), null, null ) . '</div>'; // phpcs:ignore
	echo '<div class="mro-tel__easybox" data-easybox hidden><p style="margin-top:0"><strong>Easybox:</strong> <span data-nume>' . esc_html( $e ? "{$e['name']}, " . ( $e['address'] ?? '' ) : 'încă neales' ) . '</span></p><button type="button" class="button" data-harta>Alege pe hartă</button><input type="hidden" name="mro_tel[easybox]" value="' . esc_attr( $e ? wp_json_encode( $e, JSON_UNESCAPED_UNICODE ) : '' ) . '"></div><p class="mro-tel__nota" style="margin-bottom:0">' . ( $nou ? 'Prețurile sunt cele de pe site. Se pun în comandă când o salvezi.' : 'Se schimbă în comandă când o salvezi. Clientul nu primește email.' ) . '</p></div>'; // phpcs:ignore
	echo '<script>' . file_get_contents( __DIR__ . '/admin.js' ) . '</script>'; // phpcs:ignore
}

/**
 * La salvare, inainte ca WooCommerce sa scrie adresa si starea: emailul catre client pleaca de acolo, deci livrarea si taxa trebuie sa fie deja in comanda.
 * Cand ceva lipseste, o comanda noua ramane in asteptarea platii, ca clientul sa nu primeasca un total gresit.
 */
function mro_tel_salveaza( int $id ): void {
	$x = isset( $_POST['mro_tel'] ) && is_array( $_POST['mro_tel'] ) ? wp_unslash( $_POST['mro_tel'] ) : array(); $o = $x ? wc_get_order( $id ) : null; if ( ! $o || ! mro_tel_se_poate( $o ) ) { return; } // phpcs:ignore
	$livrare = sanitize_text_field( $x['livrare'] ?? '' ); $plata = sanitize_key( $x['plata'] ?? '' ); $nou = $o->has_status( 'auto-draft' ); $era = mro_tel_a_noastra( $o ); $aceeasi = ! $plata || $plata === $o->get_payment_method();
	$opreste = function ( string $m ) use ( $nou ) { WC_Admin_Meta_Boxes::add_error( $m . ( $nou ? ' Am lăsat comanda „În așteptarea plății”, fără email către client.' : '' ) ); if ( $nou ) { $_POST['order_status'] = 'wc-pending'; } };
	if ( $plata && ! isset( mro_tel_plati()[ $plata ] ) && ! $aceeasi ) { $plata = ''; } if ( $plata ) { $_POST['_payment_method'] = $plata; }
	if ( '' === $livrare && $aceeasi ) { return; }
	// Adresa din formular intra acum in comanda: dupa ea se cauta zona, iar la easybox pluginul Sameday o tine minte pe cea de acasa.
	$camp = fn( $k ) => isset( $_POST[ "_$k" ] ) && is_scalar( $_POST[ "_$k" ] ) ? wc_clean( wp_unslash( $_POST[ "_$k" ] ) ) : (string) $o->{"get_$k"}(); $chei = MRO_ADRESA; // phpcs:ignore
	$acasa = $o->get_meta( '_sameday_shipping_locker_id' ) ? mro_tel_acasa( $o ) : array(); $alta = array_filter( $chei, fn( $k ) => $camp( "shipping_$k" ) !== (string) $o->{"get_shipping_$k"}() ); $la_easybox = str_ends_with( $livrare, ':LN' ); $p = array();
	foreach ( $chei as $k ) { $p[ "billing_$k" ] = $camp( "billing_$k" ); $p[ "shipping_$k" ] = $acasa && ! $alta && ! $la_easybox && isset( $acasa[ "_shipping_$k" ] ) ? $acasa[ "_shipping_$k" ] : $camp( "shipping_$k" ); }
	if ( '' === trim( $p['shipping_address_1'] . $p['shipping_city'] ) && ! str_starts_with( $livrare, 'local_pickup' ) ) { foreach ( $chei as $k ) { $p[ "shipping_$k" ] = $p[ "billing_$k" ]; } }
	$o->set_props( $p + array( 'billing_email' => $camp( 'billing_email' ) ) ); if ( $alta ) { $o->delete_meta_data( '_sameday_shipping_hd_address' ); }
	if ( $nou ) { $o->calculate_taxes(); } // Produsele s-au adaugat inainte de adresa: TVA-ul se ia dupa tara scrisa intre timp.
	$f = mro_tel_oferta( $o, mro_tel_adresa( fn( $k ) => (string) $o->{"get_$k"}() ), $livrare, $plata ?: $o->get_payment_method() ); $r = $f['livrari'][ $livrare ] ?? null; $e = $la_easybox ? mro_tel_easybox( (string) ( $x['easybox'] ?? '' ) ) : array();
	if ( $livrare && ! $r ) { $opreste( 'Livrarea aleasă nu merge la adresa asta sau la produsele astea, deci nu am schimbat nimic.' ); return; } if ( $la_easybox && ! $e ) { $opreste( 'Alege easybox-ul pe hartă, apoi salvează din nou.' ); return; }
	$cur = $r ? mro_tel_la_punct( $livrare ) : null; $pct = $cur ? sanitize_text_field( $x['punct'] ?? '' ) : ''; $era_pct = $cur ? mro_tel_punct( $cur, $o ) : ''; if ( $cur && ( '' === $pct || ! $cur->pune_punct( $o, $pct ) ) ) { $opreste( 'Alege din listă locul de unde ridică clientul coletul (' . $cur->setare( 'nume_punct' ) . '), apoi salvează din nou.' ); return; }
	if ( $r && ! str_starts_with( $livrare, 'local_pickup' ) && ( $lipsa = array_filter( array( 'numele' => '' === trim( $p['billing_first_name'] . $p['billing_last_name'] ), 'telefonul' => '' === $p['billing_phone'], 'adresa' => ! $la_easybox && ! $cur && '' === $p['shipping_address_1'], 'localitatea' => ! $la_easybox && ! $cur && '' === $p['shipping_city'] ) ) ) ) { $opreste( 'Curierul are nevoie și de ' . implode( ', ', array_keys( $lipsa ) ) . '.' ); if ( $nou ) { return; } }
	// Aceeasi livrare, dar cu pretul scris de mana chiar acum in randul ei: ramane cel scris.
	$manual = $r && ! $nou && '' === $era && $livrare === ( ( (array) $o->get_meta( '_mro_tel' ) )['livrare'] ?? '' ); $inainte = (float) $o->get_total(); $lockerul = mro_tel_easybox( (string) $o->get_meta( '_sameday_shipping_locker_id' ) )['lockerId'] ?? '';
	if ( $r && ! $manual ) {
		foreach ( array_keys( $o->get_items( 'shipping' ) ) as $i ) { $o->remove_item( $i ); } $s = new WC_Order_Item_Shipping(); $s->set_props( array( 'method_title' => $r->get_label(), 'method_id' => $r->get_method_id(), 'instance_id' => $r->get_instance_id(), 'total' => wc_format_decimal( $r->get_cost() ), 'taxes' => array( 'total' => $r->get_taxes() ) ) );
		foreach ( $r->get_meta_data() as $k => $v ) { $s->add_meta_data( $k, $v, true ); } $o->add_item( $s ); $o->update_meta_data( '_mro_tel', array( 'livrare' => $livrare, 'pret' => mro_tel_pret( $r ) ) );
	}
	foreach ( $o->get_items( 'fee' ) as $i => $t ) { if ( 'Taxă ramburs' === $t->get_name() ) { $o->remove_item( $i ); } }
	if ( $f['taxa'] ) { $t = new WC_Order_Item_Fee(); $t->set_props( array( 'name' => $f['taxa']->name, 'tax_class' => $f['taxa']->tax_class, 'tax_status' => $f['taxa']->taxable ? 'taxable' : 'none', 'amount' => $f['taxa']->amount, 'total' => $f['taxa']->amount, 'taxes' => array( 'total' => $f['taxa']->mro_tva ?? array() ) ) ); $o->add_item( $t ); }
	if ( ! $la_easybox && $r ) { $o->delete_meta_data( '_sameday_shipping_locker_id' ); } if ( $r ) { foreach ( mro_curieri_legati() as $y ) { if ( $y !== $cur ) { $y->uita_punct( $o ); } } } $o->save(); $o->update_taxes(); $o->calculate_totals( false );
	if ( $e ) {
		mro_tel_pune_easybox( $id, $e ); // La salvarea din panou, pluginul Sameday isi copiaza adresa easybox-ului peste cea de acasa. O punem la loc la sfarsit.
		$casa = $acasa && ! $alta ? $acasa : array( '_billing_email' => $camp( 'billing_email' ) ); if ( ! isset( $casa['_shipping_address_1'] ) ) { foreach ( $p as $k => $v ) { $casa[ "_$k" ] = (string) $v; } }
		add_action( 'woocommerce_process_shop_order_meta', function ( $n ) use ( $id, $casa ) { if ( $n === $id && ( $o = wc_get_order( $id ) ) ) { $o->update_meta_data( '_sameday_shipping_hd_address', wp_json_encode( $casa ) ); $o->save_meta_data(); } }, 85 );
	}
	$o = wc_get_order( $id );
	foreach ( $chei as $k ) { $_POST[ "_shipping_$k" ] = wp_slash( $o->{"get_shipping_$k"}() ); }
	if ( ( ! $manual && $livrare !== $era ) || ! $aceeasi || abs( $inainte - (float) $o->get_total() ) > 0.004 || ( $e && $e['lockerId'] !== $lockerul ) || $pct !== $era_pct ) {
		$o->add_order_note( 'Livrare și plată, calculate ca pe site: ' . implode( ', ', array_filter( array( $r && ! $manual ? $r->get_label() . ' ' . mro_lei( mro_tel_pret( $r ) ) : '', $e ? $e['name'] : '', $cur ? $cur->punct( $o ) : '', $f['taxa'] ? 'taxa de ramburs ' . mro_lei( $f['ramburs'] ) : $o->get_payment_method_title() ) ) ) . '. Total: ' . mro_lei( (float) $o->get_total() ) . '.', 0, true );
	}
	// O factura facuta deja are totalul vechi: se storneaza si se face alta, dupa ce WooCommerce termina de salvat.
	if ( abs( $inainte - (float) $o->get_total() ) > 0.004 && function_exists( 'mro_factura_activa' ) && mro_activ( 'facturi' ) && mro_facturi_merg() && mro_factura_activa( $o ) ) { add_action( 'woocommerce_process_shop_order_meta', fn( $n ) => $n === $id ? mro_factura_acum( wc_get_order( $id ), array( 'refa', 'ceruta' ) ) : null, 75 ); }
}

/** Scrie easybox-ul in comanda prin pluginul Sameday, exact ca la o comanda de pe site: datele lui, adresa de livrare si copia celei de acasa. */
function mro_tel_pune_easybox( int $id, array $e ): void {
	$n = '\SamedayCourier\Shipping\\'; $pune = "{$n}Infrastructure\\Woo\\Services\\WooLockerOrderDataHandler"; $cauta = "{$n}Infrastructure\\Woo\\Services\\CarrierServiceFromShippingLineResolver"; $aplica = "{$n}Infrastructure\\Wordpress\\Services\\OrderShippingChangesServiceProvider"; $cerere = "{$n}Domain\\DTOs\\Requests\\OrderShippingChangesRequestDto";
	try { if ( ! class_exists( $pune ) || ! class_exists( $aplica ) ) { return; } ( new $pune() )->add( $id, wp_json_encode( $e, JSON_UNESCAPED_UNICODE ) ); $l = wc_get_order( $id )->get_items( 'shipping' ); $s = ( new $cauta() )->resolve( $l ); if ( $s ) { ( new $aplica() )->apply( new $cerere( $id, $s, $l ) ); } }
	catch ( Throwable $x ) { WC_Admin_Meta_Boxes::add_error( 'Easybox-ul nu s-a putut scrie în comandă: ' . $x->getMessage() ); }
}
