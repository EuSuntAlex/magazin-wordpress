<?php
/** Ce date personale tin functiile magazinului: le pune in copia ceruta de client si le sterge la cererea lui. Comenzile, recenziile si profilul le trateaza WooCommerce si WordPress. */
defined( 'ABSPATH' ) || exit;

/** Tabel => [nume, coloana dupa care gasim clientul, ce se goleste (gol = randul se sterge), coloanele din copia ceruta de client, cu numele lor]. */
function mro_gdpr_locuri(): array {
	global $wpdb; $l = array(
		'abonati'   => array( 'Abonarea la noutăți', 'email' ),
		'cosuri'    => array( 'Coșuri neterminate', 'email' ),
		'mesaje'    => array( 'Mesaje din formularul de contact', 'email' ),
		'oferte'    => array( 'Cereri de ofertă', 'email' ),
		'puncte'    => array( 'Puncte de fidelitate', 'client' ),
		'refuzuri'  => array( 'Colete refuzate', 'email', array(), array( 'scris' => 'Telefon', 'email' => 'Email', 'comanda' => 'Comanda', 'cand' => 'Data' ) ),
		// Intrebarea si raspunsul raman pe pagina produsului, fara numele celui care a intrebat.
		'intrebari' => array( 'Întrebări despre produse', 'email', array( 'nume' => 'Client', 'email' => '' ) ),
	);
	return array_filter( apply_filters( 'mro_gdpr_locuri', $l ), fn( $t ) => $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix . "mro_$t" ) ) ) === $wpdb->prefix . "mro_$t", ARRAY_FILTER_USE_KEY );
}

function mro_gdpr_exporta( string $email ): array {
	global $wpdb; $u = get_user_by( 'email', $email ); $d = array(); $col = array();
	foreach ( mro_module() as $m ) { if ( ! empty( $m['lista'] ) ) { $col[ $m['lista']['tabel'] ] = $m['lista']['coloane']; } }
	$pune = function ( string $grup, string $nume, string $id, array $r ) use ( &$d ) { $d[] = array( 'group_id' => "mro-$grup", 'group_label' => $nume, 'item_id' => "mro-$grup-$id", 'data' => $r ); };
	foreach ( mro_gdpr_locuri() as $t => $x ) {
		$cine = 'client' === $x[1] ? ( $u ? $u->ID : 0 ) : $email; if ( ! $cine ) { continue; }
		foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}mro_$t WHERE `{$x[1]}`=%s", $cine ), ARRAY_A ) as $r ) { // phpcs:ignore
			$v = array(); foreach ( $x[3] ?? $col[ $t ] ?? array_combine( array_keys( $r ), array_keys( $r ) ) as $k => $e ) { if ( '' !== (string) ( $r[ $k ] ?? '' ) ) { $v[] = array( 'name' => $e, 'value' => esc_html( 'produs' === $k ? get_the_title( (int) $r[ $k ] ) : $r[ $k ] ) ); } }
			$pune( $t, $x[0], (string) $r['id'], $v );
		}
	}
	if ( $u ) {
		$f = array_filter( array_map( 'get_the_title', (array) get_user_meta( $u->ID, '_mro_favorite', true ) ?: array() ) );
		if ( $f ) { $pune( 'favorite', 'Favorite', (string) $u->ID, array( array( 'name' => 'Produse', 'value' => esc_html( implode( ', ', $f ) ) ) ) ); }
		$f = array(); foreach ( array( 'billing_cui' => 'CUI', 'billing_reg_com' => 'Nr. Registrul Comerțului' ) as $k => $e ) { $v = (string) get_user_meta( $u->ID, $k, true ); if ( '' !== $v ) { $f[] = array( 'name' => $e, 'value' => esc_html( $v ) ); } }
		if ( $f ) { $pune( 'firma', 'Date de firmă', (string) $u->ID, $f ); }
	}
	return array( 'data' => $d, 'done' => true );
}

function mro_gdpr_sterge( string $email ): array {
	global $wpdb; $u = get_user_by( 'email', $email ); $n = 0;
	foreach ( mro_gdpr_locuri() as $t => $x ) {
		$cine = 'client' === $x[1] ? ( $u ? $u->ID : 0 ) : $email; if ( ! $cine ) { continue; }
		$n += (int) ( empty( $x[2] ) ? $wpdb->delete( "{$wpdb->prefix}mro_$t", array( $x[1] => $cine ) ) : $wpdb->update( "{$wpdb->prefix}mro_$t", $x[2], array( $x[1] => $cine ) ) );
	}
	$p = (array) get_option( 'mro_emailuri_picate', array() ); $r = array_values( array_filter( $p, fn( $x ) => ! str_contains( strtolower( $x['catre'] ?? '' ), strtolower( $email ) ) ) ); if ( count( $r ) < count( $p ) ) { update_option( 'mro_emailuri_picate', $r, false ); ++$n; }
	return array( 'items_removed' => $n > 0, 'items_retained' => false, 'messages' => array(), 'done' => true );
}

/** Ultimul pas: contul. WordPress goleste datele din el, dar il lasa in picioare. Un cont care poate administra magazinul nu se sterge de aici. */
function mro_gdpr_sterge_contul( string $email ): array {
	$u = get_user_by( 'email', $email ); $r = array( 'items_removed' => false, 'items_retained' => false, 'messages' => array(), 'done' => true );
	if ( ! $u ) { return $r; }
	if ( array_diff( (array) $u->roles, array( 'customer', 'subscriber' ) ) ) { return array( 'items_retained' => true, 'messages' => array( 'Contul poate administra magazinul, deci nu l-am șters. Îl poate șterge cine administrează site-ul, din Utilizatori.' ) ) + $r; }
	require_once ABSPATH . 'wp-admin/includes/user.php';
	return array( 'items_removed' => wp_delete_user( $u->ID ), 'messages' => array( 'Am șters contul din magazin. Comenzile au rămas, pentru facturi și garanție.' ) ) + $r;
}

/** Cererile confirmate de client si inca nerezolvate, cu termenul de o luna din GDPR, art. 12 alin. (3). */
function mro_gdpr_cereri( bool $toate = false ): array {
	$l = array();
	foreach ( get_posts( array( 'post_type' => 'user_request', 'post_status' => $toate ? array( 'request-pending', 'request-confirmed', 'request-completed', 'request-failed' ) : 'request-confirmed', 'post_name__in' => array( 'export_personal_data', 'remove_personal_data' ), 'numberposts' => 200, 'orderby' => 'ID', 'order' => $toate ? 'DESC' : 'ASC' ) ) as $p ) {
		$cand = (int) strtotime( $p->post_date_gmt . ' UTC' );
		$l[] = array( 'id' => $p->ID, 'email' => $p->post_title, 'ce' => $p->post_name, 'stare' => $p->post_status, 'cand' => $cand, 'termen' => (int) strtotime( '+1 month', $cand ) );
	}
	return $l;
}

function mro_gdpr_pagina(): void {
	$l = mro_gdpr_cereri( true ); $s = array( 'request-pending' => 'Neconfirmată de client', 'request-confirmed' => 'De rezolvat', 'request-completed' => 'Rezolvată', 'request-failed' => 'Expirată sau eșuată' );
	echo '<div class="wrap"><h1>Cereri GDPR</h1><p style="max-width:78ch">Clientul cere din contul lui o copie a datelor sau ștergerea contului și confirmă pe email. Ai <strong>o lună</strong> să răspunzi, de la data cererii.</p>
	<ul style="list-style:disc;padding-left:1.4em;max-width:78ch"><li><strong>Copie a datelor:</strong> apasă „Rezolvă”, apoi „Trimite legătura de export”. Clientul primește un link din care descarcă arhiva.</li><li><strong>Ștergere:</strong> apasă „Rezolvă”, apoi „Șterge datele cu caracter personal”. Dispar contul, abonarea, mesajele, coșurile, punctele' . ( function_exists( 'mro_pers_gdpr_sterge' ) && mro_activ( 'personalizare' ) ? ', istoricul coletelor refuzate și pozele trimise pentru produse personalizate' : ' și istoricul coletelor refuzate' ) . '. Comenzile rămân, pentru facturi și garanție. Nu se poate reface.' . ( function_exists( 'mro_refuz_url' ) && mro_activ( 'colete-refuzate' ) ? ' Dacă i-ai oprit tu rambursul, permite-l din nou în <a href="' . esc_url( mro_refuz_url() ) . '">Colete refuzate</a>: numărul scris de tine nu are email, deci nu se șterge odată cu restul.' : '' ) . '</li></ul>';
	if ( ! $l ) { echo '<p>Nicio cerere până acum.</p></div>'; return; }
	echo '<table class="widefat striped" style="max-width:1080px"><thead><tr><th>Client</th><th>Ce cere</th><th>Primită</th><th>Stare</th><th>Termen</th><th></th></tr></thead><tbody>';
	foreach ( $l as $x ) {
		$de = 'request-confirmed' === $x['stare']; $e = 'remove_personal_data' === $x['ce']; $tarziu = $de && $x['termen'] < time();
		echo '<tr><td>' . esc_html( $x['email'] ) . '</td><td>' . ( $e ? 'Ștergerea contului' : 'O copie a datelor' ) . '</td><td>' . esc_html( wp_date( 'j F Y', $x['cand'] ) ) . '</td><td>' . esc_html( $s[ $x['stare'] ] ?? $x['stare'] ) . '</td><td>' . ( $de ? ( $tarziu ? '<strong style="color:#b32d2e">' : '' ) . esc_html( wp_date( 'j F Y', $x['termen'] ) ) . ( $tarziu ? ', depășit</strong>' : '' ) : '–' ) . '</td><td>' . ( $de ? '<a class="button button-primary" href="' . esc_url( admin_url( ( $e ? 'erase' : 'export' ) . '-personal-data.php?s=' . rawurlencode( $x['email'] ) ) ) . '">Rezolvă</a>' : '' ) . '</td></tr>'; // phpcs:ignore
	}
	echo '</tbody></table></div>';
}
