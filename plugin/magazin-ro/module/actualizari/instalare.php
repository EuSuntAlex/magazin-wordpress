<?php
/**
 * Instalarea unei versiuni noi. Inainte: folderul e cel cu care a venit magazinul, neschimbat. Arhiva: doar cea semnata, mai noua decat ce e instalat.
 * Dupa: ce a adaugat cineva doar in magazinul asta (un modul propriu, un sablon in tema) ramane, iar folderele de module sterse raman sterse.
 */
defined( 'ABSPATH' ) || exit;
if ( function_exists( 'mro_act_ce' ) ) { return; }

/** Actualizarea e a pluginului sau a temei noastre? */
function mro_act_ce( array $x ): string { return plugin_basename( MRO_FISIER ) === ( $x['plugin'] ?? '' ) ? 'plugin' : ( 'magazin-baza' === ( $x['theme'] ?? '' ) ? 'tema' : '' ); }

/** De ce nu se poate actualiza din panou. Gol inseamna ca se poate. */
function mro_act_opreste( string $ce ): string {
	$d = mro_act_dosar( $ce ); $p = 'plugin' === $ce; if ( is_link( $d ) ) { return 'Folderul e legat de șablonul de pe calculatorul tău, deci are deja ultima versiune.' ; }
	$de_mana = $p ? 'încarcă arhiva de mână, din Module > Adaugă modul > Încarcă modulul' : 'încarcă arhiva de mână, din Aspect > Teme > Adaugă o temă > Încarcă tema'; $x = mro_amprenta_dif( $d );
	if ( null === $x ) { return ( $p ? 'Pluginul' : 'Tema' ) . " a fost urcat" . ( $p ? '' : 'ă' ) . " fără lista fișierelor (amprenta.json), deci nu știu dacă a schimbat cineva ceva în folder. O singură dată, $de_mana."; }
	if ( ! $x['schimbate'] ) { return ''; } $n = count( $x['schimbate'] ); return ( 1 === $n ? 'Un fișier a fost schimbat' : mro_cate( $n, 'fișier', 'fișiere' ) . ' au fost schimbate' ) . ' doar în magazinul ăsta, iar actualizarea ar șterge schimbarea: ' . implode( ', ', array_slice( $x['schimbate'], 0, 5 ) ) . ( $n > 5 ? '…' : '' ) . ". Dacă nu mai e nevoie de ea, $de_mana.";
}

/** Descarca arhiva semnata. Lista se cere din nou acum, ca sa nu instalam ce era bun ieri. */
function mro_act_descarca( string $ce ) {
	$v = mro_versiuni( true ); $e = mro_versiuni_eroare(); if ( ! $v || $e ) { return new WP_Error( 'mro_act', $e ?: 'Nu am găsit versiunea nouă.' ); } $x = $v[ $ce ];
	if ( version_compare( $x['versiune'], mro_act_versiune( $ce ), '<=' ) ) { return new WP_Error( 'mro_act', 'Magazinul are deja versiunea ' . mro_act_versiune( $ce ) . '.' ); }
	$f = wp_tempnam( $x['fisier'] ); $r = wp_safe_remote_get( mro_versiuni_sursa()['adresa'] . '/' . $x['fisier'], array( 'timeout' => 300, 'stream' => true, 'filename' => $f, 'user-agent' => 'magazin-ro/' . MRO_VERSIUNE ) );
	$e = is_wp_error( $r ) ? 'Arhiva nu s-a descărcat: ' . $r->get_error_message() : ( 200 !== wp_remote_retrieve_response_code( $r ) ? 'Arhiva nu s-a descărcat: ' . $x['fisier'] . ' (codul ' . (int) wp_remote_retrieve_response_code( $r ) . ').' : ( hash_equals( $x['sha256'], (string) hash_file( 'sha256', $f ) ) ? '' : 'Arhiva descărcată nu e cea semnată. Nu am instalat nimic.' ) );
	if ( $e ) { wp_delete_file( $f ); return new WP_Error( 'mro_act', $e ); } return $f;
}

/** Muta in versiunea noua ce e doar al magazinului astuia. $sursa e folderul dezarhivat, inainte sa ia locul celui vechi. */
function mro_act_pastreaza( string $ce, string $sursa ) {
	global $wp_filesystem; $vechi = mro_act_dosar( $ce ); $sursa = trailingslashit( $sursa ); $de = trailingslashit( $wp_filesystem->find_folder( $vechi ) ?: $vechi ); $x = mro_amprenta_dif( $vechi );
	$modul = fn( string $c ) => preg_match( '#^module/([^/]+)/#', $c, $m ) ? $m[1] : ''; $nou = json_decode( (string) $wp_filesystem->get_contents( $sursa . 'amprenta.json' ), true );
	// Fara lista de fisiere pastram macar folderele pe care arhiva noua nu le are.
	if ( null === $x ) { $x = array( 'module' => array(), 'in_plus' => array_values( array_filter( array_keys( mro_amprenta( $vechi ) ), fn( $c ) => str_contains( $c, '/' ) && ! $wp_filesystem->is_dir( $sursa . dirname( $c ) ) ) ) ); $oficiale = array(); } else { $oficiale = array_unique( array_filter( array_map( $modul, array_keys( mro_amprenta_veche( $vechi )['fisiere'] ) ) ) ); }
	foreach ( $x['module'] as $m ) { if ( $wp_filesystem->is_dir( $sursa . "module/$m" ) ) { $wp_filesystem->delete( $sursa . "module/$m", true ); } }
	// Modulul propriu al magazinului are acelasi nume cu unul nou de la noi? Ramane al lui: cu el a mers magazinul pana acum.
	foreach ( array_unique( array_filter( array_map( $modul, $x['in_plus'] ) ) ) as $m ) {
		if ( in_array( $m, $oficiale, true ) || ! $wp_filesystem->is_dir( $sursa . "module/$m" ) ) { continue; } $wp_filesystem->delete( $sursa . "module/$m", true );
		if ( isset( $nou['fisiere'] ) ) { $nou['fisiere'] = array_filter( $nou['fisiere'], fn( $c ) => $modul( $c ) !== $m, ARRAY_FILTER_USE_KEY ); $wp_filesystem->put_contents( $sursa . 'amprenta.json', wp_json_encode( $nou, JSON_UNESCAPED_SLASHES ), FS_CHMOD_FILE ); }
	}
	foreach ( $x['in_plus'] as $c ) {
		$in = $sursa . $c; $d = $sursa; foreach ( array_slice( explode( '/', $c ), 0, -1 ) as $p ) { $d .= "$p/"; if ( ! $wp_filesystem->is_dir( $d ) && ! $wp_filesystem->mkdir( $d, FS_CHMOD_DIR ) ) { return new WP_Error( 'mro_act', "Nu am putut păstra $c, deci nu am schimbat nimic." ); } }
		// In afara modulelor, restul pluginului se bazeaza pe fisierul oficial; al magazinului ramane langa el.
		if ( $wp_filesystem->exists( $in ) ) { $in .= '.vechi'; } if ( ! $wp_filesystem->copy( $de . $c, $in, true, FS_CHMOD_FILE ) ) { return new WP_Error( 'mro_act', "Nu am putut păstra $c, deci nu am schimbat nimic." ); }
	}
	return $sursa;
}

function mro_act_porneste_instalarea(): void {
	add_filter( 'upgrader_pre_download', function ( $r, $pachet, $u, $x = array() ) { $ce = mro_act_ce( (array) $x ); if ( ! $ce || is_wp_error( $r ) ) { return $r; } $nu = mro_act_opreste( $ce ); return $nu ? new WP_Error( 'mro_act', $nu ) : mro_act_descarca( $ce ); }, 99, 4 );
	// O actualizare intrerupta lasa in upgrade-temp-backup o copie a folderului, uneori pe jumatate stearsa. Daca instalarea de acum pica inainte sa isi faca ea copia,
	// WordPress o pune pe cea veche peste folderul bun. Aici folderul e deja verificat, deci copia ramasa nu mai foloseste nimanui.
	add_filter( 'upgrader_pre_install', function ( $r, $x = array() ) {
		global $wp_filesystem; $ce = mro_act_ce( (array) $x ); if ( ! $ce ) { return $r; } $v = $wp_filesystem->wp_content_dir() . 'upgrade-temp-backup/' . ( 'plugin' === $ce ? 'plugins/' : 'themes/' ) . basename( mro_act_dosar( $ce ) );
		if ( $wp_filesystem->is_dir( $v ) && is_dir( mro_act_dosar( $ce ) ) ) { $wp_filesystem->delete( $v, true ); } return $r;
	}, 5, 2 );
	add_filter( 'upgrader_source_selection', function ( $sursa, $langa, $u, $x = array() ) {
		if ( is_wp_error( $sursa ) ) { return $sursa; } $ce = mro_act_ce( (array) $x ); $n = basename( $sursa );
		// O arhiva urcata de mana nu spune ce e: o recunoastem dupa folder.
		if ( ! $ce ) { $ce = 'magazin-ro' === $n && is_file( trailingslashit( $sursa ) . 'magazin-ro.php' ) ? 'plugin' : ( 'magazin-baza' === $n && is_file( trailingslashit( $sursa ) . 'style.css' ) ? 'tema' : '' ); }
		if ( ! $ce || ! is_dir( mro_act_dosar( $ce ) ) ) { return $sursa; } return is_link( mro_act_dosar( $ce ) ) ? new WP_Error( 'mro_act', mro_act_opreste( $ce ) ) : mro_act_pastreaza( $ce, $sursa );
	}, 20, 4 );
	// Fara JavaScript, WordPress opreste pluginul cat il inlocuieste si il reporneste din pagina urmatoare. Daca instalarea pica, magazinul ar ramane fara el.
	add_filter( 'upgrader_install_package_result', function ( $r, $x = array() ) {
		if ( 'plugin' === mro_act_ce( (array) $x ) ) { add_action( 'shutdown', function () { $p = plugin_basename( MRO_FISIER ); $a = (array) get_option( 'active_plugins', array() ); if ( ! in_array( $p, $a, true ) && is_file( WP_PLUGIN_DIR . "/$p" ) ) { $a[] = $p; sort( $a ); update_option( 'active_plugins', $a ); } }, 20 ); } return $r;
	}, 99, 2 );
}
