<?php
/**
 * Autentificarea in doi pasi, cu pluginul oficial Two Factor (din „integrari”). Fara modul, fiecare si-o porneste sau nu din profil; cu el, administratorii o au toti.
 * Se cere abia dupa ce cineva a confirmat emailul de proba (Magazin > Verificare): altfel codul ar putea sa nu ajunga si ai ramane pe dinafara.
 */
defined( 'ABSPATH' ) || exit;
if ( ! function_exists( 'mro_doi_pasi_pornit' ) ) {
	function mro_doi_pasi_oprit_de_tine(): bool { return defined( 'MRO_FARA_DOI_PASI' ) && MRO_FARA_DOI_PASI; }
	function mro_doi_pasi_pornit(): bool { return class_exists( 'Two_Factor_Core' ) && ! mro_doi_pasi_oprit_de_tine() && mro_email_confirmat() && ( ! mro_local() || ( defined( 'MRO_DOI_PASI_LOCAL' ) && MRO_DOI_PASI_LOCAL ) ); }
	function mro_doi_pasi_vizat( int $id ): bool { return user_can( $id, 'manage_options' ) || ( 'toti' === mro_set( 'doi-pasi', 'cui' ) && user_can( $id, 'manage_woocommerce' ) ); }
}
return array(
	'titlu' => 'Autentificare în doi pași', 'grup' => 'tehnic', 'descriere' => 'După parolă, administratorii scriu și un cod primit pe email sau luat din aplicația de pe telefon (o aleg în Profil). Folosește pluginul oficial Two Factor. Se pornește singură după ce confirmi emailul de probă din Magazin > Verificare.',
	'setari' => array( 'cui' => array( 'eticheta' => 'Cui i se cere codul', 'tip' => 'alege', 'optiuni' => array( 'admin' => 'Administratorilor site-ului', 'toti' => 'Și celor care se ocupă de comenzi' ), 'implicit' => 'admin', 'ajutor' => "Dacă rămâi pe dinafară, scrie în wp-config.php: define( 'MRO_FARA_DOI_PASI', true ); intră, repară emailul, apoi șterge rândul." ) ),
	'porneste' => function () {
		add_filter( 'mro_verificare', function ( $r ) {
			$e = array(); $a = get_users( array( 'role' => 'administrator' ) );
			if ( ! class_exists( 'Two_Factor_Core' ) ) { $e[] = 'Two Factor nu e instalat. Pune „two-factor” la integrari în fișierul clientului.'; } elseif ( mro_doi_pasi_oprit_de_tine() ) { $e[] = 'E oprită din wp-config.php (MRO_FARA_DOI_PASI).'; } elseif ( $f = array_filter( $a, fn( $u ) => ! Two_Factor_Core::is_user_using_two_factor( $u->ID ) ) ) { $e[] = mro_email_confirmat() && ! mro_local() ? 'Fără cod intră: ' . implode( ', ', array_column( $f, 'user_login' ) ) . '.' : 'Se pornește singură după ce confirmi emailul de probă' . ( mro_local() ? ', pe găzduire.' : '.' ); }
			$r[] = mro_rand( 'Autentificare în doi pași', $e, mro_cate( count( $a ), 'administrator intră', 'administratori intră' ) . ' cu parolă și cod.', 'lansare', mro_email_confirmat() ? 'users.php' : 'admin.php?page=mro-verificare' ); return $r;
		} );
		if ( ! class_exists( 'Two_Factor_Core' ) ) { return; }
		add_filter( 'two_factor_enabled_providers_for_user', fn( $p, $id ) => $p || ! mro_doi_pasi_pornit() || ! mro_doi_pasi_vizat( (int) $id ) ? $p : array( 'Two_Factor_Email' ), 20, 2 );
		add_filter( 'two_factor_is_required_for_user', fn( $c ) => $c && ! mro_doi_pasi_oprit_de_tine() );
		// In emailul cu codul, adresa celui care se autentifica, nu a celor de la Cloudflare.
		add_filter( 'two_factor_token_email_message', fn( $m ) => str_replace( (string) ( $_SERVER['REMOTE_ADDR'] ?? "\0" ), mro_ip(), $m ) ); // phpcs:ignore
		// Pluginul nu are traducere in romana; cand va avea, se foloseste a lui.
		$t = null; $ro = function ( $x, $o ) use ( &$t ) { $t ??= str_starts_with( determine_locale(), 'ro' ) ? require __DIR__ . '/texte.php' : array(); return $x === $o ? ( $t[ $o ] ?? $x ) : $x; };
		add_filter( 'gettext_two-factor', $ro, 10, 2 ); add_filter( 'gettext_with_context_two-factor', $ro, 10, 2 );
		add_filter( 'ngettext_two-factor', fn( $x, $unu, $multe, $n ) => str_starts_with( $x, '%s unused code' ) && str_starts_with( determine_locale(), 'ro' ) ? ( $n ? 'Mai ai ' . mro_cate( (int) $n, 'cod nefolosit', 'coduri nefolosite' ) . '. Fiecare merge o singură dată.' : 'Nu ai niciun cod de rezervă.' ) : $x, 10, 4 );
		// Metoda de proba a pluginului, vizibila cand WP_DEBUG e pornit, lasa pe oricine sa treaca de pasul al doilea.
		add_filter( 'two_factor_providers', function ( $p ) { unset( $p['Two_Factor_Dummy'] ); return $p; }, 99 );
	},
);
