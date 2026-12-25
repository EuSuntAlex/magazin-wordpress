<?php
/** Unde se vad facturile: caseta si actiunile din comanda, lista de comenzi, contul clientului. */
defined( 'ABSPATH' ) || exit;
if ( function_exists( 'mro_factura_link' ) ) { return; }

/** „FCT 101” sau „Storno FCT 102”, cu link daca il avem. */
function mro_factura_link( array $d, string $inainte = '' ): string {
	$t = esc_html( ( 'storno' === $d['fel'] ? 'Storno ' : $inainte ) . "{$d['serie']} {$d['numar']}" ); return $d['link'] ? '<a href="' . esc_url( $d['link'] ) . '" target="_blank" rel="noopener">' . $t . '</a>' : $t;
}
function mro_factura_net( WC_Order $o ): int { return mro_factura_bani( $o->get_total() ) - mro_factura_bani( $o->get_total_refunded() ); }
/** Comanda careia i se poate face factura acum. */
function mro_factura_se_poate( WC_Order $o ): bool { return ! mro_factura_activa( $o ) && mro_factura_net( $o ) > 0 && ! $o->has_status( array( 'cancelled', 'refunded', 'failed', 'refuzata', 'returnata', 'auto-draft', 'checkout-draft', 'trash' ) ); }

function mro_factura_caseta( WC_Order $o ): void {
	$docs = mro_factura_documente( $o ); $cand = as_next_scheduled_action( 'mro_factura', array( $o->get_id() ), 'magazin-ro' ); $probleme = array_filter( array( (string) $o->get_meta( '_mro_factura_problema' ), (string) $o->get_meta( '_mro_efactura_problema' ) ) ); $t = '';
	echo '<style>.mro-fct{margin:0}.mro-fct li{display:flex;justify-content:space-between;gap:12px;margin:0;padding:6px 0;border-top:1px solid #ececee}.mro-fct li:first-child{border:0}.mro-fct span{color:#50575e;text-align:right}#mro-factura .mro-atentie{color:#b32d2e}#mro-factura summary{cursor:pointer;color:#2271b1}</style>';
	if ( $docs ) { echo '<ul class="mro-fct">'; foreach ( $docs as $d ) { echo '<li><strong>' . mro_factura_link( $d ) . '</strong><span>' . esc_html( mro_factura_data( $d['data'] ) ) . '<br>' . esc_html( mro_factura_lei( $d['total'] ) ) . '</span></li>'; } echo '</ul>'; } // phpcs:ignore
	foreach ( $probleme as $p ) { echo '<p class="mro-atentie">' . esc_html( $p ) . '</p>'; }
	if ( ! mro_facturi_merg() ) { $t = 'Magazinul rulează pe calculatorul tău, deci nu trimite facturi.'; }
	elseif ( is_int( $cand ) && $o->get_meta( '_mro_factura_asteapta' ) ) { $t = ( $o->get_meta( '_mro_factura_incercari' ) ? 'Mai încerc singur' : ( mro_factura_activa( $o ) ? 'Stornoul pleacă singur' : 'Factura pleacă singură' ) ) . ' pe ' . wp_date( 'j M, H:i', max( $cand, time() + 30 ) ) . '.'; }
	elseif ( mro_factura_activa( $o ) ) { $r = (int) array_sum( mro_factura_rest( $docs ) ); $n = mro_factura_net( $o ); if ( ! $probleme && $r !== $n && ! $o->has_status( array( 'refuzata', 'returnata' ) ) ) { $t = 'Comanda e acum de ' . mro_factura_lei( $n ) . ', iar documentele dau ' . mro_factura_lei( $r ) . '. Dacă ai schimbat comanda după factură, alege din acțiuni „Stornează factura și fă alta”.'; } }
	elseif ( mro_factura_se_poate( $o ) && ! $probleme ) { $s = current( array_filter( mro_facturi_stari(), fn( $s ) => wc_is_order_status( "wc-$s" ) ) ); $t = $o->has_status( mro_facturi_stari() ) ? 'Nu are factură făcută de magazin. Alege din acțiuni „Emite factura acum” sau, dacă ai făcut-o deja, scrie-i numărul mai jos.' : 'Pleacă singură când comanda ajunge în „' . wc_get_order_status_name( $s ) . '”.'; }
	elseif ( ! $docs && ! $probleme ) { $t = 'Comanda nu are nevoie de factură.'; }
	if ( $t ) { echo '<p>' . esc_html( $t ) . '</p>'; }
	if ( mro_facturi_merg() && ( mro_factura_se_poate( $o ) || $o->get_meta( '_mro_factura_asteapta' ) ) ) { echo '<details><summary>' . ( mro_factura_activa( $o ) ? 'Ai făcut stornoul de mână? Leagă-l de comandă' : 'Ai făcut-o de mână? Leag-o de comandă' ) . '</summary><p><label for="mro-factura-leaga">Seria și numărul</label><input type="text" class="widefat" id="mro-factura-leaga" name="mro_factura_leaga" placeholder="FCT 123" autocomplete="off"></p><p class="description">Se verifică în ' . esc_html( mro_facturi_serviciu()::NUME ) . ' când salvezi comanda.</p></details>'; }
}

/** In coloana „Plată” a listei de comenzi: factura si ultimul ei storno. */
function mro_factura_coloana( WC_Order $o ): string {
	$l = mro_factura_ciclu( mro_factura_documente( $o ) ); $l = count( $l ) > 2 ? array( $l[0], end( $l ) ) : $l; return implode( '', array_map( fn( $d ) => '<br><small>' . mro_factura_link( $d ) . '</small>', $l ) ) . ( $o->get_meta( '_mro_factura_problema' ) || $o->get_meta( '_mro_efactura_problema' ) ? '<br><small class="mro-atentie">Problemă cu factura</small>' : '' );
}

/** Actiunile din comanda. Omul s-a uitat la avertizare si a ales ce face, deci ea dispare; daca nu merge, apare alta. */
function mro_factura_acum( WC_Order $o, array $semne ): void {
	foreach ( array( 'problema', 'de_vazut', 'incercari' ) as $k ) { $o->delete_meta_data( "_mro_factura_$k" ); } foreach ( $semne as $k ) { $o->update_meta_data( "_mro_factura_$k", 1 ); } $o->update_meta_data( '_mro_factura_asteapta', time() ); $o->save();
	$e = mro_factura_lucreaza( $o->get_id() ); $t = $e ? as_next_scheduled_action( 'mro_factura', array( $o->get_id() ), 'magazin-ro' ) : 0; if ( $e && class_exists( 'WC_Admin_Meta_Boxes' ) ) { WC_Admin_Meta_Boxes::add_error( $e->get_error_message() . ( is_int( $t ) ? ' Mai încerc singur pe ' . wp_date( 'j M, H:i', $t ) . '.' : '' ) ); }
}
function mro_factura_ascunde( WC_Order $o ): void {
	foreach ( array( '_mro_factura_problema', '_mro_factura_de_vazut', '_mro_factura_asteapta', '_mro_factura_incercari', '_mro_factura_ceruta', '_mro_factura_refa', '_mro_efactura', '_mro_efactura_problema' ) as $k ) { $o->delete_meta_data( $k ); } $o->save(); as_unschedule_all_actions( 'mro_factura', array( $o->get_id() ), 'magazin-ro' );
}
