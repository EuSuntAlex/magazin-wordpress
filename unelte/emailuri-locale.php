<?php
/** Doar pe local: emailurile nu pleaca, ci se salveaza ca fisiere in .local/emailuri. Instalatorul il pune in mu-plugins. */
if ( 'local' === wp_get_environment_type() ) {
	add_filter( 'pre_wp_mail', function ( $n, $a ) {
		$d = defined( 'MAGAZIN_EMAILURI' ) ? MAGAZIN_EMAILURI : WP_CONTENT_DIR . '/emailuri';
		if ( ! is_dir( $d ) ) { mkdir( $d, 0700, true ); }
		$catre = implode( ', ', (array) $a['to'] );
		// Cu microsecunde in nume: fisierele se aseaza in ordinea trimiterii, chiar daca doua pleaca in aceeasi secunda.
		file_put_contents( $d . '/' . ( new DateTimeImmutable( 'now', new DateTimeZone( 'UTC' ) ) )->format( 'Ymd-His-u' ) . '-' . substr( md5( uniqid( '', true ) ), 0, 3 ) . '-' . sanitize_file_name( $a['subject'] ) . '.html', "<!-- catre: $catre | subiect: {$a['subject']} -->\n" . $a['message'] );
		return true;
	}, 10, 2 );
}
