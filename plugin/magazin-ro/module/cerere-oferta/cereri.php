<?php
/** Cererile de oferta: produsele cerute, pretul pe care il da magazinul si drumul pana la comanda. */
defined( 'ABSPATH' ) || exit;
if ( function_exists( 'mro_oferta' ) ) { return; }

/** Produsul se vinde acum doar cu cerere de oferta? Un client cu preturi de firma cumpara direct ce are pret pentru el. */
function mro_oferta_ceruta( WC_Product $p ): bool {
	$tip = function_exists( 'mro_tip_acum' ) && mro_activ( 'preturi-firme' ) ? mro_tip_acum() : ''; $u = mro_set( 'cerere-oferta', 'unde' ); if ( 'toate' === $u || ( 'firme' === $u && ! $tip ) ) { return true; }
	$x = $p->is_type( 'variation' ) ? wc_get_product( $p->get_parent_id() ) : $p; return $x && ( 'yes' === $x->get_meta( '_mro_oferta' ) || ( '' === $x->get_price( 'edit' ) && ! $x->is_type( array( 'variable', 'grouped' ) ) && ( ! $tip || null === mro_pret_tip( $p, $tip ) ) ) );
}
/** Se poate cere oferta la el? Un produs cu variante poate ajunge si fara varianta aleasa: o pune magazinul, inainte sa trimita oferta. */
function mro_oferta_se_poate( $p ): bool { return $p instanceof WC_Product && $p->is_type( array( 'simple', 'variable', 'variation' ) ) && 'publish' === $p->get_status() && ( ! $p->get_parent_id() || 'publish' === get_post_status( $p->get_parent_id() ) ); }

/** Produsele alese de client, venite din browser: [ ['p' => id, 'q' => bucati], … ], doar cele care exista. */
function mro_oferta_alese( $x ): array {
	$x = is_string( $x ) ? json_decode( $x, true ) : $x; $r = array();
	foreach ( array_slice( is_array( $x ) ? $x : array(), 0, 60 ) as $y ) {
		$id = is_array( $y ) && is_numeric( $y['p'] ?? '' ) ? absint( $y['p'] ) : 0; if ( ! $id || ! mro_oferta_se_poate( wc_get_product( $id ) ) ) { continue; }
		$r[ $id ] = array( 'p' => $id, 'q' => min( 99999, ( $r[ $id ]['q'] ?? 0 ) + max( 1, is_numeric( $y['q'] ?? '' ) ? absint( $y['q'] ) : 1 ) ) );
	} return array_values( $r );
}
/** Liniile unei cereri: ['p' => id, 'q' => bucati, 'nume' => cum se numea, 'pret' => lei cu TVA pe bucata sau null]. */
function mro_oferta_linii( $x ): array { $x = is_string( $x ) ? json_decode( $x, true ) : $x; return array_values( array_map( fn( $l ) => array( 'p' => (int) $l['p'], 'q' => max( 1, (int) $l['q'] ), 'nume' => (string) ( $l['nume'] ?? '' ), 'pret' => isset( $l['pret'] ) ? (float) $l['pret'] : null ), array_filter( is_array( $x ) ? $x : array(), fn( $l ) => is_array( $l ) && isset( $l['p'], $l['q'] ) ) ) ); }
function mro_oferta_nume( array $l ): string { $p = wc_get_product( $l['p'] ); return $p ? $p->get_name() : $l['nume']; }
/** „12 × Lampă de masă - Cobalt, 24 × Vază Sferă”. */
function mro_oferta_rezumat( array $linii, string $intre = ', ' ): string { return implode( $intre, array_map( fn( $l ) => "{$l['q']} × " . mro_oferta_nume( $l ), $linii ) ); }

/** O cerere dupa numarul ei, cu liniile desfacute. $din_nou o citeste iar din baza. */
function mro_oferta( int $id, bool $din_nou = false ): ?object {
	static $l = array(); global $wpdb;
	if ( $din_nou || ! array_key_exists( $id, $l ) ) { $r = $id ? $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}mro_oferte WHERE id = %d", $id ) ) : null; if ( $r ) { $r->linii = mro_oferta_linii( $r->linii ); } $l[ $id ] = $r; }
	return $l[ $id ];
}
function mro_oferta_scrie( int $id, array $x ): ?object {
	global $wpdb; if ( isset( $x['linii'] ) ) { $x['rezumat'] = mro_oferta_rezumat( $x['linii'] ); $x += array( 'produs' => $x['linii'][0]['p'] ?? 0, 'cantitate' => $x['linii'][0]['q'] ?? 0 ); $x['linii'] = wp_json_encode( $x['linii'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ); }
	$id ? $wpdb->update( $wpdb->prefix . 'mro_oferte', $x, array( 'id' => $id ) ) : $wpdb->insert( $wpdb->prefix . 'mro_oferte', $x ); return mro_oferta( $id ?: (int) $wpdb->insert_id, true );
}
/** Leaga oferta de comanda ei, o singura data: fals cand tocmai a fost comandata prin alta parte. $in_locul e comanda care se poate inlocui, cea neplatita a aceluiasi client. */
function mro_oferta_ia( int $id, int $comanda, int $in_locul = 0 ): bool {
	global $wpdb; $n = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->prefix}mro_oferte SET stare = 'comanda', comanda = %d WHERE id = %d AND ( stare <> 'comanda' OR comanda = %d )", $comanda, $id, $in_locul ) ); mro_oferta( $id, true ); return (bool) $n;
}

/** Starile, cum le vede magazinul. „expirata” se socoteste din termen, „veche” e o cerere de dinainte ca magazinul sa raspunda din panou. */
function mro_oferta_stari(): array { return array( 'noua' => 'De răspuns', 'trimisa' => 'Ofertă trimisă', 'expirata' => 'A expirat', 'comanda' => 'Comandată', 'inchisa' => 'Închisă', 'veche' => 'Primită' ); }
function mro_oferta_stare( object $r ): string { return 'trimisa' === $r->stare && $r->pana && $r->pana < wp_date( 'Y-m-d' ) ? 'expirata' : ( $r->stare ?: 'veche' ); }
function mro_oferta_pana( object $r ): string { return $r->pana ? wp_date( 'j F Y', strtotime( "$r->pana 12:00:00 UTC" ) ) : ''; }

/** Cotele de TVA ale unui produs, la adresa magazinului. */
function mro_oferta_cote( ?WC_Product $p ): array { return $p && wc_tax_enabled() && $p->is_taxable() ? WC_Tax::get_base_tax_rates( $p->get_tax_class( 'unfiltered' ) ) : array(); }
/** Un pret cu TVA, fara el. Cotele se aduna: in Romania e una singura. */
function mro_oferta_net( float $pret, array $cote ): float { return $pret / ( 1 + array_sum( array_column( $cote, 'rate' ) ) / 100 ); }
/** Cat costa o linie: [cu TVA, fara TVA]. */
function mro_oferta_linie_suma( array $l ): array { $s = round( (float) $l['pret'] * $l['q'], 2 ); return array( $s, mro_imparte_tva( $s, mro_oferta_cote( wc_get_product( $l['p'] ) ?: null ) )[0] ); }
/** Toata oferta: [produse cu TVA, produse fara TVA, transport cu TVA sau null cand se calculeaza ca de obicei]. */
function mro_oferta_suma( object $r ): array { $x = array_map( 'mro_oferta_linie_suma', $r->linii ); return array( array_sum( array_column( $x, 0 ) ), array_sum( array_column( $x, 1 ) ), null === $r->transport ? null : (float) $r->transport ); }
/** Pretul de la care porneste oferta: cel de acum din magazin sau, daca e mai mic, cel al tipului de client. Null daca produsul nu are pret. */
function mro_oferta_pret_acum( WC_Product $p, int $client = 0 ): ?float {
	if ( $p->is_type( 'variable' ) ) { return null; } $GLOBALS['mro_oferta_pret'] = true; $x = mro_ca_vitrina( fn() => '' === $p->get_price() ? null : (float) wc_get_price_including_tax( $p ) ); unset( $GLOBALS['mro_oferta_pret'] );
	$t = $client && function_exists( 'mro_pret_tip' ) && mro_activ( 'preturi-firme' ) ? mro_tip_client( $client ) : ''; $y = $t ? mro_pret_tip( $p, $t ) : null; return null === $y ? ( $x ?: null ) : ( $x ? min( $x, $y ) : $y );
}

function mro_oferta_semn( object $r ): string { return $r->id . '-' . mro_semneaza( "oferta|$r->id" ); }
function mro_oferta_url( object $r ): string { $u = mro_pagina_url( 'cerere-oferta' ); return $u ? add_query_arg( 'oferta', mro_oferta_semn( $r ), $u ) : ''; }
function mro_oferta_din_link( string $x ): ?object { return preg_match( '/^(\d+)-([a-f0-9]{24})$/', $x, $m ) && hash_equals( mro_semneaza( "oferta|$m[1]" ), $m[2] ) ? mro_oferta( (int) $m[1] ) : null; }

/** Cererea trimisa de client: un produs, de pe pagina lui, sau toata lista stransa. */
function mro_oferta_primeste() {
	if ( mro_cere( 'site_web' ) ) { return array( 'mesaj' => 'Mulțumim!' ); }
	$l = mro_oferta_alese( isset( $_POST['linii'] ) ? wp_unslash( $_POST['linii'] ) : array( array( 'p' => absint( mro_cere( 'varianta' ) ) ?: absint( mro_cere( 'produs' ) ), 'q' => absint( mro_cere( 'cantitate' ) ) ) ) ); // phpcs:ignore
	if ( ! $l ) { return new WP_Error( 'gol', 'Alege cel puțin un produs.' ); } $e = sanitize_email( mro_cere( 'email' ) ); if ( ! mro_cere( 'nume' ) || ! is_email( $e ) ) { return new WP_Error( 'camp', 'Completează numele și emailul.' ); }
	$cui = strtoupper( str_replace( ' ', '', mro_cere( 'cui' ) ) ); if ( $cui ) { $c = mro_cui_valid( $cui ); if ( ! $c && ! preg_match( '/^(?!RO)[A-Z]{2}[A-Z0-9]{4,16}$/', $cui ) ) { return new WP_Error( 'cui', 'CUI-ul nu este corect. Verifică cifrele.' ); } $cui = $c ? ( str_starts_with( $cui, 'RO' ) ? 'RO' : '' ) . $c : $cui; }
	if ( mro_prea_des( 'oferta', 8, HOUR_IN_SECONDS ) ) { return new WP_Error( 'des', 'Prea multe cereri. Încearcă peste o oră.' ); }
	foreach ( $l as &$x ) { $x += array( 'nume' => wc_get_product( $x['p'] )->get_name( 'edit' ), 'pret' => null ); } unset( $x );
	$r = mro_oferta_scrie( 0, array( 'linii' => $l, 'stare' => 'noua', 'nume' => mb_substr( mro_cere( 'nume' ), 0, 100 ), 'email' => $e, 'telefon' => mb_substr( mro_cere( 'telefon' ), 0, 40 ), 'firma' => mb_substr( mro_cere( 'firma' ), 0, 120 ), 'cui' => $cui, 'mesaj' => mb_substr( sanitize_textarea_field( wp_unslash( $_POST['mesaj'] ?? '' ) ), 0, 2000 ), 'nota' => '', 'limba' => mro_limba(), 'client' => get_current_user_id(), 'creat' => current_time( 'mysql', true ) ) ); // phpcs:ignore
	if ( ! $r ) { return new WP_Error( 'baza', 'Cererea nu s-a salvat. Încearcă din nou.' ); }
	$n = count( $l ) - 1; $t = mro_oferta_nume( $l[0] ) . ( $n ? ' și încă ' . ( 1 === $n ? 'un produs' : mro_cate( $n, 'produs', 'produse' ) ) : '' );
	mro_email( get_option( 'admin_email' ), "Cerere de ofertă: $t", 'Cerere de ofertă', '<ul><li>' . implode( '</li><li>', array_map( 'esc_html', explode( "\n", mro_oferta_rezumat( $r->linii, "\n" ) ) ) ) . '</li></ul><p>' . implode( '<br>', array_map( 'esc_html', array_filter( array( $r->nume, $r->firma . ( $r->cui ? ( $r->firma ? ', ' : '' ) . "CUI $r->cui" : '' ), $r->email, $r->telefon ) ) ) ) . '</p>' . ( $r->mesaj ? '<p>' . nl2br( esc_html( $r->mesaj ) ) . '</p>' : '' ) . mro_buton_email( mro_oferta_panou( (int) $r->id ), 'Răspunde cu o ofertă' ), array( "Reply-To: $e" ) );
	return array( 'mesaj' => 'Am primit cererea. Îți trimitem oferta pe email.' );
}
function mro_oferta_panou( int $id = 0 ): string { return admin_url( 'admin.php?page=mro-oferte' . ( $id ? "&id=$id" : '' ) ); }

/** Emailul cu oferta, in limba clientului. */
function mro_oferta_trimite_email( object $r ): bool {
	return mro_in_limba( $r->limba ?: 'ro', function () use ( $r ) {
		list( $t, $net, $tr ) = mro_oferta_suma( $r ); $h = '<p>Uite prețurile pentru ce ne-ai cerut.</p><table cellspacing="0" cellpadding="6" style="width:100%;border-collapse:collapse">';
		foreach ( $r->linii as $l ) { list( $s ) = mro_oferta_linie_suma( $l ); $h .= '<tr><td style="border-bottom:1px solid #e5e5e5;text-align:left">' . esc_html( "{$l['q']} × " . mro_oferta_nume( $l ) ) . '</td><td style="border-bottom:1px solid #e5e5e5;text-align:right;white-space:nowrap">' . wc_price( $s ) . '</td></tr>'; }
		$rand = fn( string $n, string $v ) => '<tr><td style="text-align:left">' . $n . '</td><td style="text-align:right;white-space:nowrap">' . $v . '</td></tr>';
		$h .= $rand( 'Produse', wc_price( $t ) ) . ( $net < $t - 0.004 ? $rand( 'Fără TVA', wc_price( $net ) ) : '' ) . $rand( 'Transport', null === $tr ? 'Se calculează la comandă' : ( $tr > 0 ? wc_price( $tr ) : 'Gratuit' ) ) . '</table>';
		return mro_email( $r->email, 'Oferta ta', 'Oferta ta', $h . ( $r->nota ? '<p class="notranslate">' . nl2br( esc_html( $r->nota ) ) . '</p>' : '' ) . '<p>E valabilă până pe ' . esc_html( mro_oferta_pana( $r ) ) . '. O accepți din pagina ei, apoi alegi livrarea și plata, ca la orice comandă.</p>' . mro_buton_email( mro_oferta_url( $r ), 'Vezi oferta' ) . '<p>Ai o întrebare? Răspunde la acest email.</p>', array( 'Reply-To: ' . get_option( 'admin_email' ) ) );
	} );
}

/** Comanda facuta de magazin din oferta, cand clientul o accepta la telefon sau pe email. Livrarea se poate schimba din comanda. Da null cand clientul a comandat-o din site chiar atunci. */
function mro_oferta_comanda( object $r ): ?WC_Order {
	$o = wc_create_order( array( 'customer_id' => (int) $r->client, 'status' => 'pending', 'created_via' => 'oferta' ) ); $k = $r->client ? new WC_Customer( (int) $r->client ) : null; $a = $k && $k->get_billing_city() ? $k->get_billing() : array(); $n = explode( ' ', trim( $r->nume ), 2 );
	$b = array_filter( $a ) + array_filter( array( 'first_name' => $n[0], 'last_name' => $n[1] ?? '', 'phone' => $r->telefon, 'country' => WC()->countries->get_base_country() ) ); $b['email'] = $r->email; if ( $r->firma ) { $b['company'] = $r->firma; } $o->set_address( $b, 'billing' ); if ( $a ) { $o->set_address( array_filter( $k->get_shipping_city() ? $k->get_shipping() : $a ), 'shipping' ); }
	if ( $r->firma && $r->cui && function_exists( 'mro_firma_smartbill' ) ) { $o->update_meta_data( '_billing_tip', 'pj' ); $o->update_meta_data( '_billing_cui', $r->cui ); mro_firma_smartbill( $o, true, $r->cui, '' ); }
	foreach ( $r->linii as $l ) { $p = wc_get_product( $l['p'] ); if ( ! $p ) { continue; } $s = mro_oferta_linie_suma( $l )[1]; $i = $o->get_item( $o->add_product( $p, $l['q'], array( 'subtotal' => $s, 'total' => $s ) ) ); $i->update_meta_data( '_mro_oferta', (int) $r->id ); $i->save(); }
	if ( null !== $r->transport ) { $k = $o->get_items_tax_classes(); $s = new WC_Order_Item_Shipping(); $s->set_method_title( 'Transport' ); $s->set_total( mro_imparte_tva( (float) $r->transport, $k ? WC_Tax::get_base_tax_rates( in_array( '', $k, true ) ? '' : (string) reset( $k ) ) : array() )[0] ); $o->add_item( $s ); }
	$o->update_meta_data( '_mro_oferta_nr', (int) $r->id ); if ( $r->limba && 'ro' !== $r->limba ) { $o->update_meta_data( '_mro_limba', $r->limba ); } $o->calculate_totals(); $o->save(); $o->add_order_note( "Din oferta #$r->id. " . ( $r->nota ? "Mesajul către client: $r->nota" : '' ) );
	if ( ! mro_oferta_ia( (int) $r->id, $o->get_id() ) ) { $o->delete( true ); return null; } return $o;
}
