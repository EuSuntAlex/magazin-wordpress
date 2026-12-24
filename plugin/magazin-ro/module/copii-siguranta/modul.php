<?php
/**
 * Copii de siguranta zilnice. Le face UpdraftPlus (plugin separat, din „integrari”); modulul le programeaza din fisierul clientului si anunta cand se opresc.
 * Restaurarea: pe gazduire din Setari > UpdraftPlus; pe calculatorul tau cu bin/restaureaza.sh.
 */
defined( 'ABSPATH' ) || exit;
if ( ! function_exists( 'mro_copii_e' ) ) {
	function mro_copii_e(): bool { return class_exists( 'UpdraftPlus' ); }
	/** Urmatoarea pornire, la ora aleasa, dupa ceasul magazinului. */
	function mro_copii_cand(): int { $t = new DateTime( sprintf( 'today %02d:00', min( 23, max( 0, (int) mro_set( 'copii-siguranta', 'ora' ) ) ) ), wp_timezone() ); if ( $t->getTimestamp() <= time() ) { $t->modify( '+1 day' ); } return $t->getTimestamp(); }
	/** Programeaza copia zilnica. Se rescrie doar cand se schimba setarile de aici: ce alegi tu apoi in UpdraftPlus ramane. */
	function mro_copii_programeaza(): void {
		if ( ! mro_copii_e() ) { return; }
		$n = max( 1, (int) mro_set( 'copii-siguranta', 'pastreaza' ) ); $urma = array( 'ce' => (int) mro_set( 'copii-siguranta', 'ora' ) . '/' . $n ); $pus = (array) get_option( 'mro_copii_pus', array() );
		if ( ( $pus['ce'] ?? '' ) === $urma['ce'] ) { return; }
		foreach ( array( 'updraft_interval' => 'daily', 'updraft_interval_database' => 'daily', 'updraft_retain' => $n, 'updraft_retain_db' => $n, 'updraft_include_plugins' => 1, 'updraft_include_themes' => 1, 'updraft_include_uploads' => 1, 'updraft_include_others' => 1 ) as $k => $v ) { update_option( $k, $v ); }
		// La aceeasi ora si cu acelasi ritm, UpdraftPlus face fisierele si baza de date intr-o singura copie.
		foreach ( array( 'updraft_backup', 'updraft_backup_database' ) as $h ) { wp_clear_scheduled_hook( $h ); wp_schedule_event( mro_copii_cand(), 'daily', $h ); }
		update_option( 'mro_copii_pus', $urma + array( 'cand' => time() ), false );
	}
	/** Cate zile intregi au trecut fara o copie reusita, inclusiv trimiterea ei in afara gazduirii. */
	function mro_copii_zile(): int { $de = max( (int) get_option( 'mro_copie_buna', 0 ), (int) ( ( (array) get_option( 'mro_copii_pus', array() ) )['cand'] ?? 0 ) ); return $de ? intdiv( time() - $de, DAY_IN_SECONDS ) : 0; }
	/** Unde se duc copiile in afara gazduirii (Google Drive, Dropbox…). */
	function mro_copii_loc(): array { return array_values( array_filter( (array) get_option( 'updraft_service', array() ), fn( $s ) => $s && 'none' !== $s ) ); }
}
return array(
	'titlu' => 'Copii de siguranță', 'grup' => 'tehnic', 'descriere' => 'În fiecare noapte, o copie completă a magazinului, cu pluginul UpdraftPlus. Dacă trec mai mult de două zile fără o copie bună, apare în „De făcut azi”. Leagă Google Drive sau Dropbox din Setări > UpdraftPlus, ca o copie să rămână și în afara găzduirii.',
	'setari' => array( 'ora' => array( 'eticheta' => 'Ora la care pornește (0–23)', 'tip' => 'numar', 'implicit' => 3, 'pas' => 1 ), 'pastreaza' => array( 'eticheta' => 'Câte copii se păstrează', 'tip' => 'numar', 'implicit' => 14, 'pas' => 1 ) ),
	'activare' => 'mro_copii_programeaza',
	'porneste' => function () {
		if ( ! defined( 'UPDRAFTPLUS_NOADS_B' ) ) { define( 'UPDRAFTPLUS_NOADS_B', true ); } add_filter( 'site_option_updraftplus_start_onboarding', '__return_false' ); // fara reclamele si fereastra lui de bun venit
		// Pe calculatorul tau, vizitele nu pornesc copii: s-ar aduna sute de MB. La cerere merg, din „Backup Now” sau cu bin/wp.sh cron event run updraft_backup.
		add_filter( 'updraftplus_boot_backup', fn( $da, $f, $b ) => $da && ! ( ( is_bool( $f ) || is_bool( $b ) ) && mro_local() && ! defined( 'WP_CLI' ) ), 10, 3 );
		// Filtrul merge doar cand totul s-a terminat fara erori, inclusiv trimiterea in Google Drive sau Dropbox.
		add_filter( 'updraftplus_backup_complete', function ( $d ) { update_option( 'mro_copie_buna', time(), false ); return $d; } );
		add_filter( 'mro_de_facut', function ( $l ) { $z = mro_copii_e() && ! mro_local() ? mro_copii_zile() : 0; $l[] = array( $z >= 2 ? $z : 0, 'zi fără copie de siguranță', 'zile fără copie de siguranță', current_user_can( 'manage_options' ) ? 'options-general.php?page=updraftplus' : 'admin.php?page=magazin-ro#modul-copii-siguranta', current_user_can( 'manage_options' ) ? '' : 'Anunță-l pe cel care îți administrează site-ul.' ); return $l; } );
		add_filter( 'mro_verificare', function ( $r ) {
			if ( ! mro_copii_e() ) { $r[] = mro_rand( 'Copii de siguranță', array( 'UpdraftPlus nu e instalat. Pune „updraftplus” la integrari în fișierul clientului.' ), '', 'lansare', 'plugins.php' ); return $r; }
			$u = wp_next_scheduled( 'updraft_backup' ); $b = (int) get_option( 'mro_copie_buna', 0 ); $e = array();
			if ( ! $u ) { $e[] = 'Nu e programată nicio copie.'; } if ( ! mro_copii_loc() ) { $e[] = 'Copiile rămân doar pe găzduire: dacă aceasta cade, se pierd și ele. Leagă Google Drive sau Dropbox.'; }
			if ( ! mro_local() ) { if ( ! $b ) { $e[] = 'Încă nu s-a făcut nicio copie. Pornește una acum, cu „Backup Now”.'; } elseif ( mro_copii_zile() >= 2 ) { $e[] = 'Ultima copie bună e din ' . wp_date( 'j F', $b ) . '.'; } }
			$r[] = mro_rand( 'Copii de siguranță', $e, 'Zilnic, la ' . wp_date( 'H:i', (int) $u ) . ( $b ? ', ultima pe ' . wp_date( 'j F, H:i', $b ) : '' ) . '; și în ' . implode( ', ', mro_copii_loc() ) . '.', 'lansare', 'options-general.php?page=updraftplus' ); return $r;
		} );
	},
);
