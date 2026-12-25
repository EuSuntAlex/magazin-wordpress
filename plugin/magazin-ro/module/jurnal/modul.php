<?php
/**
 * Jurnalul: cine a schimbat un pret, un stoc, o comanda sau o setare. Scrie doar ce face un om din magazin, din administrare sau prin API; clientii,
 * sarcinile automate si terminalul nu intra. Nu copiaza date personale: la o adresa schimbata spune care camp, iar nota unei comenzi o arata din comanda.
 */
defined( 'ABSPATH' ) || exit;
if ( ! function_exists( 'mro_jurnal' ) ) {
	/** Omul care lucreaza acum. Null pentru clienti, sarcini automate si terminal. */
	function mro_jurnal_om(): ?WP_User {
		// Sarcinile din coada WooCommerce pornesc uneori din pagina unui administrator, cu autentificarea lui; nu le face el.
		if ( ( defined( 'WP_CLI' ) && WP_CLI ) || wp_doing_cron() || did_action( 'action_scheduler_before_execute' ) || ! ( is_admin() || wp_is_serving_rest_request() ) ) { return null; }
		$u = wp_get_current_user(); return $u->exists() && array_filter( array( 'edit_shop_orders', 'edit_products', 'manage_options' ), fn( $d ) => $u->has_cap( $d ) ) ? $u : null;
	}
	/**
	 * Un rand nou. $fel: pret, cupon, produs, stoc, comanda, setare, cont, plugin. $obiect: ID-ul produsului, comenzii, cuponului sau contului. $nota: ID-ul unei
	 * note de comanda. O lucrare pe sute de produse deodata tace, cu filtrul mro_jurnal_tacut, si isi scrie la sfarsit randul ei. Randurile se strang si se scriu la sfarsitul paginii: acelasi lucru schimbat de doua ori ramane unul, iar ce a revenit la loc dispare.
	 */
	function mro_jurnal( string $fel, int $obiect, string $ce, string $vechi = '', string $nou = '', int $nota = 0 ): void {
		$om = mro_jurnal_om(); if ( ! $om || apply_filters( 'mro_jurnal_tacut', false ) ) { return; } $l = &mro_jurnal_randuri(); $k = "$fel|$obiect|$ce|$nota";
		if ( isset( $l[ $k ] ) ) { $l[ $k ]['nou'] = $nou; } else { $l[ $k ] = array( 'creat' => gmdate( 'Y-m-d H:i:s' ), 'fel' => $fel, 'obiect' => $obiect, 'om' => $om->ID, 'nume' => $om->display_name ?: $om->user_login, 'ce' => $ce, 'vechi' => $vechi, 'nou' => $nou, 'nota' => $nota ); }
		if ( ! has_action( 'shutdown', 'mro_jurnal_scrie' ) ) { add_action( 'shutdown', 'mro_jurnal_scrie', 5 ); } if ( count( $l ) >= 300 ) { mro_jurnal_scrie(); }
	}
	function &mro_jurnal_randuri(): array { static $l = array(); return $l; }
	function mro_jurnal_scrie(): void {
		global $wpdb; $l = &mro_jurnal_randuri(); $r = array_filter( $l, fn( $x ) => $x['vechi'] !== $x['nou'] || '' === $x['nou'] ); $l = array(); $t = fn( $x ) => mb_strimwidth( trim( preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( $x ), ENT_QUOTES, 'UTF-8' ) ) ), 0, 180, '…', 'UTF-8' );
		foreach ( $r as $x ) { $wpdb->insert( $wpdb->prefix . 'mro_jurnal', array( 'nume' => mb_substr( $x['nume'], 0, 100 ), 'ce' => $t( $x['ce'] ), 'vechi' => $t( $x['vechi'] ), 'nou' => $t( $x['nou'] ) ) + $x ); }
	}
	function mro_jurnal_zile(): int { return max( 1, (int) mro_set( 'jurnal', 'zile' ) ); }
}
return array(
	'titlu' => 'Jurnal', 'grup' => 'tehnic', 'descriere' => 'Cine a schimbat un preț, un stoc, o comandă sau o setare, când și din cât în cât. Îl vezi în Magazin > Jurnal, iar ultimele schimbări ale unui produs și pe pagina lui. Parolele și cheile apar doar ca „schimbate”.',
	'setari' => array( 'zile' => array( 'eticheta' => 'Câte zile se păstrează', 'tip' => 'numar', 'implicit' => 30, 'pas' => '1', 'ajutor' => 'Un jurnal cu ce fac angajații poate fi socotit monitorizare la locul de muncă: Legea 190/2018, art. 5, cere să îi anunți dinainte și să nu păstrezi datele mai mult de 30 de zile, decât cu un motiv justificat.' ) ),
	'activare' => function () {
		mro_tabel( 'jurnal', "id bigint(20) unsigned NOT NULL AUTO_INCREMENT,\ncreat datetime NOT NULL,\nfel varchar(10) NOT NULL,\nobiect bigint(20) unsigned NOT NULL DEFAULT 0,\nom bigint(20) unsigned NOT NULL DEFAULT 0,\nnume varchar(100) NOT NULL DEFAULT '',\nce varchar(190) NOT NULL DEFAULT '',\nvechi varchar(190) NOT NULL DEFAULT '',\nnou varchar(190) NOT NULL DEFAULT '',\nnota bigint(20) unsigned NOT NULL DEFAULT 0,\nPRIMARY KEY  (id),\nKEY creat (creat),\nKEY obiect (obiect),\nKEY om (om)" );
		mro_cron( 'mro_jurnal_curat', 'daily' );
	},
	'porneste' => function () {
		add_action( 'mro_jurnal_curat', function () { global $wpdb; $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->prefix}mro_jurnal WHERE creat < %s", gmdate( 'Y-m-d H:i:s', time() - mro_jurnal_zile() * DAY_IN_SECONDS ) ) ); } );
		require_once __DIR__ . '/surse.php'; mro_jurnal_porneste();
		if ( is_admin() ) { require_once __DIR__ . '/pagina.php'; mro_jurnal_porneste_pagina(); }
	},
);
