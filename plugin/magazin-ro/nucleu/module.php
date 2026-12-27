<?php
/** Registrul de module: fiecare folder din module/ are un modul.php care intoarce descrierea lui. */
defined( 'ABSPATH' ) || exit;

function mro_grupuri(): array {
	return array(
		'legal'     => 'Legal și date firmă',
		'comanda'   => 'Coș, comandă și livrare',
		'produs'    => 'Pagina de produs și catalog',
		'vanzare'   => 'Vânzare și fidelizare',
		'marketing' => 'Marketing și SEO',
		'tehnic'    => 'Tehnic și administrare',
	);
}

function mro_module(): array {
	static $m = null;
	if ( null === $m ) {
		$m = array();
		foreach ( glob( MRO_DIR . 'module/*/modul.php' ) ?: array() as $f ) {
			$slug       = basename( dirname( $f ) );
			$m[ $slug ] = (array) ( include $f ) + array( 'titlu' => $slug, 'descriere' => '', 'grup' => 'tehnic', 'implicit' => true, 'setari' => array(), 'porneste' => null, 'activare' => null );
		}
	}
	return $m;
}

function mro_activ( string $slug ): bool {
	$m = mro_module();
	if ( ! isset( $m[ $slug ] ) ) {
		return false; // folderul a fost sters
	}
	$o = get_option( 'mro_module', array() );
	return (bool) ( $o[ $slug ] ?? $m[ $slug ]['implicit'] );
}

/**
 * O functie venita cu o versiune noua ramane oprita pana o porneste cineva: un magazin in care se comanda nu isi schimba singur paginile. Cele cerute de lege
 * pornesc. Un folder adaugat de mana, fara versiune noua, porneste dupa „implicit”, ca pana acum.
 */
function mro_module_noi_opreste(): void {
	$are = array_keys( mro_module() ); $stiute = get_option( 'mro_module_stiute' ); $noi = is_array( $stiute ) ? array_diff( $are, $stiute ) : $are; if ( ! $noi ) { return; }
	if ( is_array( $stiute ) && MRO_VERSIUNE !== get_option( 'mro_versiune' ) && ! mro_local() ) {
		$o = (array) get_option( 'mro_module', array() ); foreach ( $noi as $s ) { if ( 'legal' !== mro_module()[ $s ]['grup'] && ! isset( $o[ $s ] ) ) { $o[ $s ] = 0; } }
		update_option( 'mro_module', $o ); update_option( 'mro_module_noi', array_values( array_unique( array_merge( (array) get_option( 'mro_module_noi', array() ), $noi ) ) ), false );
	}
	update_option( 'mro_module_stiute', array_values( array_unique( array_merge( is_array( $stiute ) ? $stiute : array(), $are ) ) ) );
	if ( is_array( $stiute ) ) { set_transient( 'mro_reactiveaza', 1, HOUR_IN_SECONDS ); } // un folder pus de mana, fara versiune noua, isi face si el tabelele si paginile
}

function mro_porneste_modulele(): void {
	mro_module_noi_opreste();
	foreach ( mro_module() as $slug => $d ) {
		if ( is_callable( $d['porneste'] ) && mro_activ( $slug ) ) {
			( $d['porneste'] )();
		}
	}
	do_action( 'mro_module_pornite' );
}

/** Porneste sau opreste un modul. Datele lui raman in baza de date, ca sa il poti reporni. */
function mro_comuta( string $slug, bool $activ ): bool {
	if ( ! isset( mro_module()[ $slug ] ) ) {
		return false;
	}
	$o          = get_option( 'mro_module', array() );
	$o[ $slug ] = (int) $activ;
	update_option( 'mro_module', $o );
	set_transient( 'mro_reactiveaza', 1, HOUR_IN_SECONDS );
	return true;
}

/** Tabele, pagini si reguli de adrese pentru modulele active. Se poate rula de oricate ori. */
function mro_activari(): void {
	foreach ( mro_module() as $slug => $d ) {
		if ( is_callable( $d['activare'] ) && mro_activ( $slug ) ) {
			( $d['activare'] )();
		}
	}
	flush_rewrite_rules();
}
add_action( 'wp_loaded', function () {
	// Dupa ce pluginul e inlocuit cu unul mai nou, tabelele si paginile noi se fac singure.
	if ( MRO_VERSIUNE !== get_option( 'mro_versiune' ) ) {
		update_option( 'mro_versiune', MRO_VERSIUNE );
		set_transient( 'mro_reactiveaza', 1, HOUR_IN_SECONDS );
	}
	if ( get_transient( 'mro_reactiveaza' ) && class_exists( 'WooCommerce' ) ) {
		delete_transient( 'mro_reactiveaza' );
		mro_activari();
	}
}, 99 );

function mro_tabel( string $nume, string $coloane ): void {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	dbDelta( "CREATE TABLE {$wpdb->prefix}mro_$nume (\n$coloane\n) {$wpdb->get_charset_collate()};" );
}

/** Pagina creata o singura data; ID-ul ramane in optiuni, deci clientul o poate redenumi. */
function mro_pagina( string $cheie, string $titlu, string $continut ): int {
	$p  = get_option( 'mro_pagini', array() );
	$id = (int) ( $p[ $cheie ] ?? 0 );
	if ( $id && in_array( get_post_status( $id ), array( 'publish', 'draft', 'private' ), true ) ) {
		return $id;
	}
	$id          = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => $titlu, 'post_name' => $cheie, 'post_content' => $continut, 'comment_status' => 'closed' ) );
	$p[ $cheie ] = (int) $id;
	update_option( 'mro_pagini', $p );
	return (int) $id;
}

function mro_pagina_url( string $cheie ): string {
	$id = (int) ( get_option( 'mro_pagini', array() )[ $cheie ] ?? 0 );
	return $id ? (string) get_permalink( $id ) : '';
}

function mro_cron( string $carlig, string $ritm ): void {
	if ( ! wp_next_scheduled( $carlig ) ) {
		wp_schedule_event( time() + 300, $ritm, $carlig );
	}
}
add_filter( 'cron_schedules', function ( $r ) {
	$r['mro_15min'] = array( 'interval' => 900, 'display' => 'La 15 minute' );
	return $r;
} );

// Un modul oprit sau sters nu lasa in pagini codul scurt nescris, de tipul [newsletter].
add_action( 'init', function () {
	foreach ( array( 'firma', 'firma_bloc', 'buton_retragere', 'formular_retragere', 'garantie_legala', 'plata_livrare', 'preturi_livrare', 'durata_livrare', 'ridicare_personala', 'setari_cookies', 'favorite', 'vazute_recent', 'newsletter', 'contact', 'urmarire_comanda', 'urmarire_link', 'termen_transfer', 'plata_card', 'cookies_plata', 'cookie_moneda', 'colete_refuzate', 'schimb_produs', 'personalizare', 'cont_firma', 'cerere_oferta', 'campanii', 'stop_mesaje', 'rate', 'rate_date', 'emag' ) as $s ) {
		if ( ! shortcode_exists( $s ) ) {
			add_shortcode( $s, '__return_empty_string' );
		}
	}
}, 99 );
