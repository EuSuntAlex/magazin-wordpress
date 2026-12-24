<?php
/** Amprenta magazinului: tot ce trebuie sa fie la fel inainte de copie si dupa restaurare. O linie pentru fiecare tabel, grup de setari si folder. */
global $wpdb; $r = array();
foreach ( $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix ) . '%' ) ) as $t ) {
	$n = substr( $t, strlen( $wpdb->prefix ) ); if ( preg_match( '/^(actionscheduler_|woocommerce_sessions|woocommerce_log|wc_rate_limits|wc_admin_note)/', $n ) ) { continue; }
	// Valorile temporare, orarul si ce isi noteaza UpdraftPlus despre copia insasi se schimba singure.
	$x = $wpdb->get_results( 'options' === $n ? "SELECT option_name, option_value FROM `$t` WHERE option_name NOT LIKE '%\\_transient\\_%' AND option_name NOT LIKE '%updraft%' AND option_name NOT REGEXP '^(cron|mro_cop|rewrite_rules|action_scheduler|wc_blocks|woocommerce_marketplace|recovery_)'" : "SELECT * FROM `$t`", ARRAY_N ); // phpcs:ignore
	$l = array_map( fn( $y ) => md5( implode( "\x1f", array_map( 'strval', $y ) ) ), $x ); sort( $l ); $r[] = sprintf( 'tabel %s: %d randuri, %s', $n, count( $l ), md5( implode( $l ) ) );
}
foreach ( array( 'uploads', 'plugins', 'themes', 'languages' ) as $d ) {
	$l = array(); foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( WP_CONTENT_DIR . "/$d", FilesystemIterator::SKIP_DOTS | FilesystemIterator::FOLLOW_SYMLINKS ) ) as $f ) { $c = substr( $f->getPathname(), strlen( WP_CONTENT_DIR ) ); if ( ! preg_match( '#/wc-logs/|/\.DS_Store$#', $c ) ) { $l[] = $c . md5_file( $f->getPathname() ); } }
	sort( $l ); $r[] = sprintf( 'folder %s: %d fisiere, %s', $d, count( $l ), md5( implode( $l ) ) );
}
echo implode( "\n", $r ), "\n";
