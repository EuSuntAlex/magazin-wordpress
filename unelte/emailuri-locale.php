<?php
/** Doar pe local: emailurile nu pleaca, ci se salveaza ca fisiere in .local/emailuri, iar sablonul nu se poate sterge din panou. Instalatorul il pune in mu-plugins. */
if ( 'local' === wp_get_environment_type() ) {
	add_filter( 'pre_wp_mail', function ( $n, $a ) {
		$d = defined( 'MAGAZIN_EMAILURI' ) ? MAGAZIN_EMAILURI : WP_CONTENT_DIR . '/emailuri';
		if ( ! is_dir( $d ) ) { mkdir( $d, 0700, true ); }
		$catre = implode( ', ', (array) $a['to'] );
		// Cu microsecunde in nume: fisierele se aseaza in ordinea trimiterii, chiar daca doua pleaca in aceeasi secunda.
		file_put_contents( $d . '/' . ( new DateTimeImmutable( 'now', new DateTimeZone( 'UTC' ) ) )->format( 'Ymd-His-u' ) . '-' . substr( md5( uniqid( '', true ) ), 0, 3 ) . '-' . sanitize_file_name( $a['subject'] ) . '.html', "<!-- catre: $catre | subiect: {$a['subject']} -->\n" . $a['message'] );
		return true;
	}, 10, 2 );

	// Pluginul si tema sunt legate de sablon, nu copiate: „Șterge” sau o arhiva urcata peste ele ar sterge fisierele sablonului.
	$legat = fn( $d ) => is_link( $d ) ? wp_die( 'Folderul e legat de șablonul de pe calculatorul tău, deci s-ar șterge chiar fișierele șablonului.', 'Nu șterg', array( 'response' => 403, 'back_link' => true ) ) : null;
	add_action( 'delete_plugin', fn( $f ) => $legat( WP_PLUGIN_DIR . '/' . strtok( $f, '/' ) ) ); add_action( 'delete_theme', fn( $t ) => $legat( get_theme_root( $t ) . "/$t" ) );
	add_filter( 'upgrader_source_selection', fn( $s ) => is_string( $s ) && ( is_link( WP_PLUGIN_DIR . '/' . basename( $s ) ) || is_link( get_theme_root() . '/' . basename( $s ) ) ) ? new WP_Error( 'legat', 'Folderul e legat de șablonul de pe calculatorul tău, deci are deja ultima versiune.' ) : $s, 5 );
}
