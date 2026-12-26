<?php
/** Datele firmei, corectate direct in comanda din panou, langa adresa de facturare. WooCommerce le scrie in aceleasi campuri pe care le completeaza clientul. */
defined( 'ABSPATH' ) || exit;
if ( function_exists( 'mro_firma_campuri' ) ) { return; }

/**
 * Codul firmei, scris curat; gol daca nu e bun. „RO” ramane cum l-a scris omul: arata daca firma e platitoare de TVA. O firma din alta tara are alt fel de cod;
 * daca e valabil, se vede in VIES, inainte de factura.
 */
function mro_firma_cui( string $x, string $tara = 'RO' ): string {
	if ( 'RO' !== ( $tara ?: 'RO' ) ) { $x = strtoupper( trim( $x ) ); return preg_match( '/^[A-Z0-9][A-Z0-9 .\-*+]{4,18}$/', $x ) ? $x : ''; }
	$c = mro_cui_valid( $x ); return $c ? ( preg_match( '/^\s*RO/i', $x ) ? 'RO' : '' ) . $c : '';
}

/** Datele firmei de la ANAF, tinute minte o zi; gol daca nu o gaseste sau nu raspunde. */
function mro_firma_anaf( string $cui ): array {
	$r = get_transient( "mro_anaf2_$cui" ); if ( is_array( $r ) ) { return $r; }
	$h = wp_remote_post( 'https://webservicesp.anaf.ro/api/PlatitorTvaRest/v9/tva', array( 'timeout' => 6, 'headers' => array( 'Content-Type' => 'application/json' ), 'body' => wp_json_encode( array( array( 'cui' => (int) $cui, 'data' => wp_date( 'Y-m-d' ) ) ) ) ) );
	$x = ( is_wp_error( $h ) ? array() : (array) json_decode( wp_remote_retrieve_body( $h ), true ) )['found'][0] ?? array(); $g = $x['date_generale'] ?? null; if ( ! $g ) { return array(); } $s = $x['adresa_sediu_social'] ?? array();
	$r = array(
		'denumire' => $g['denumire'] ?? '', 'reg_com' => $g['nrRegCom'] ?? '', 'tva' => ! empty( $x['inregistrare_scop_Tva']['scpTVA'] ),
		'judet' => $s['scod_JudetAuto'] ?? '', 'oras' => trim( preg_replace( '/^(Mun\.|Orș\.|Orş\.|Com\.|Sat)\s*/u', '', (string) ( $s['sdenumire_Localitate'] ?? '' ) ) ),
		'strada' => trim( $s['sdenumire_Strada'] ?? '' ), 'numar' => trim( $s['snumar_Strada'] ?? '' ), 'cod' => $s['scod_Postal'] ?? '',
	);
	set_transient( "mro_anaf2_$cui", $r, DAY_IN_SECONDS ); return $r;
}

/** Aceleasi date, in campurile citite de pluginul oficial SmartBill. */
function mro_firma_smartbill( WC_Order $o, bool $pj, string $cui, string $reg ): void {
	$o->update_meta_data( 'smartbill_billing_type', $pj ? 'pj' : 'pf' );
	foreach ( array( 'smartbill_billing_cif' => $cui, 'smartbill_billing_nr_reg_com' => $reg ) as $k => $v ) { if ( $pj ) { $o->update_meta_data( $k, $v ); } else { $o->delete_meta_data( $k ); } }
}

function mro_firma_campuri( array $f, $o = null ): array {
	$pj = $o instanceof WC_Order && 'pj' === $o->get_meta( '_billing_tip' ); $anaf = mro_set( 'firma-checkout', 'anaf' ) ? '<button type="button" class="button" style="margin-top:6px" data-mro-anaf>Completează din ANAF</button> <span data-mro-anaf-spune role="status"></span>' : '';
	$n = array(
		'tip' => array( 'label' => 'Facturare pe', 'type' => 'select', 'options' => array( 'pf' => 'Persoană fizică', 'pj' => 'Firmă' ), 'value' => $pj ? 'pj' : 'pf', 'show' => false, 'class' => 'select short', 'wrapper_class' => 'form-field-wide' ),
		'cui' => array( 'label' => 'CUI', 'show' => $pj, 'description' => $anaf, 'wrapper_class' => 'form-field-wide' ),
	) + ( mro_set( 'firma-checkout', 'reg_com' ) || ( $o instanceof WC_Order && $o->get_meta( '_billing_reg_com' ) ) ? array( 'reg_com' => array( 'label' => 'Reg. Com.', 'show' => $pj, 'wrapper_class' => 'form-field-wide' ) ) : array() );
	$p = array_search( 'company', array_keys( $f ), true ); $p = false === $p ? 2 : $p; return array_slice( $f, 0, $p, true ) + $n + $f;
}

/** Inainte ca WooCommerce sa salveze adresa: un CUI gresit nu intra in comanda, iar o comanda trecuta pe persoana fizica nu pastreaza firma. */
function mro_firma_salveaza( int $id ): void {
	$o = isset( $_POST['_billing_tip'] ) ? wc_get_order( $id ) : null; if ( ! $o ) { return; } // phpcs:ignore
	$scris = fn( $k ) => isset( $_POST[ "_billing_$k" ] ) && is_scalar( $_POST[ "_billing_$k" ] ) ? trim( wc_clean( wp_unslash( $_POST[ "_billing_$k" ] ) ) ) : ''; $era = array( 'tip' => 'pj' === $o->get_meta( '_billing_tip' ) ? 'pj' : 'pf', 'cui' => (string) $o->get_meta( '_billing_cui' ), 'reg_com' => (string) $o->get_meta( '_billing_reg_com' ), 'company' => $o->get_billing_company() ); // phpcs:ignore
	$n = array( 'tip' => 'pj' === $scris( 'tip' ) ? 'pj' : 'pf', 'cui' => $scris( 'cui' ), 'reg_com' => isset( $_POST['_billing_reg_com'] ) ? $scris( 'reg_com' ) : $era['reg_com'], 'company' => $scris( 'company' ) ); // phpcs:ignore
	if ( 'pj' === $n['tip'] ) {
		$bun = mro_firma_cui( $n['cui'], $scris( 'country' ) ); $m = ! $bun ? "CUI-ul „{$n['cui']}” nu este corect." : ( '' === $n['company'] ? 'Lipsește denumirea firmei.' : '' );
		if ( $m ) { WC_Admin_Meta_Boxes::add_error( "$m Datele de facturare au rămas cum erau." ); $n = $era; } else { $n['cui'] = $bun; }
	} elseif ( 'pj' === $era['tip'] ) { $n = array( 'tip' => 'pf', 'cui' => '', 'reg_com' => '', 'company' => '' ); } else { return; } // o firma scrisa pe o comanda fara CUI ramane cum e
	foreach ( $n as $k => $v ) { $_POST[ "_billing_$k" ] = wp_slash( $v ); } if ( $n === $era ) { return; }
	mro_firma_smartbill( $o, 'pj' === $n['tip'], $n['cui'], $n['reg_com'] ); $o->save();
	if ( ! $o->has_status( 'auto-draft' ) ) { $o->add_order_note( 'Date de facturare: ' . ( 'pj' === $n['tip'] ? "{$n['company']}, CUI {$n['cui']}" . ( $n['reg_com'] ? ", {$n['reg_com']}" : '' ) : 'persoană fizică' ) . ( $era['cui'] ? ". Înainte: {$era['company']}, CUI {$era['cui']}" : '' ) . '.', 0, true ); }
	// Factura facuta deja nu se schimba singura: storno si factura noua sunt acte, le hotaraste omul.
	if ( function_exists( 'mro_factura_activa' ) && mro_activ( 'facturi' ) && ( $d = mro_factura_activa( $o ) ) ) {
		add_action( 'woocommerce_process_shop_order_meta', function ( $x ) use ( $id, $d ) { if ( $x === $id && function_exists( 'mro_factura_problema' ) && mro_activ( 'facturi' ) ) { mro_factura_problema( wc_get_order( $id ), "Ai schimbat datele de facturare după ce a plecat factura {$d['serie']} {$d['numar']}. Ca să fie pe datele noi, alege la Acțiuni „Stornează factura și fă alta”.", true ); } }, 72 );
	}
}

/** Campurile firmei se vad doar la „Firma”; butonul le completeaza din ANAF. */
function mro_firma_script(): void {
	if ( ! in_array( get_current_screen()->id ?? '', array( 'woocommerce_page_wc-orders', 'shop_order' ), true ) ) { return; } $u = esc_url_raw( WC_AJAX::get_endpoint( 'mro_cui' ) );
	echo '<script>(function($){const t=document.getElementById("_billing_tip");if(!t||!$)return;const e=k=>document.getElementById("_billing_"+k),a=()=>["cui","reg_com","company"].forEach(k=>{const p=e(k)&&e(k).closest("p");if(p)p.style.display=t.value==="pj"||(k==="company"&&e(k).value)?"":"none"});$(t).on("change",a);a();const b=document.querySelector("[data-mro-anaf]"),s=document.querySelector("[data-mro-anaf-spune]");if(!b)return;b.addEventListener("click",async()=>{s.textContent="Caut firma la ANAF…";try{const d=new FormData();d.append("cui",e("cui").value);d.append("jeton",' . wp_json_encode( wp_create_nonce( 'mro' ) ) . ');const r=await(await fetch(' . wp_json_encode( $u ) . ',{method:"POST",body:d,credentials:"same-origin"})).json();if(!r.success)throw new Error(r.data&&r.data.mesaj||"ANAF nu a răspuns.");const f=r.data,pune=(k,v)=>{if(e(k)&&v){e(k).value=v;$(e(k)).trigger("change")}};pune("company",f.denumire);pune("reg_com",f.reg_com);if(!e("address_1").value&&!e("city").value){pune("state",f.judet);pune("city",f.oras);pune("address_1",(f.strada+" "+f.numar).trim());pune("postcode",f.cod)}s.textContent=f.denumire+(f.tva?", plătitor de TVA":", neplătitor de TVA")}catch(x){s.textContent=x.message}})})(window.jQuery)</script>'; // phpcs:ignore
}
