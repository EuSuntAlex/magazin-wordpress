<?php
/**
 * Versiunile noi ale magazinului, in pagina de actualizari a WordPress. Arhivele stau pe o gazduire obisnuita, iar lista lor (versiuni.json) e semnata:
 * magazinul instaleaza doar ce poarta semnatura din sursa.json, nu ce s-a schimbat pe drum sau pe server. Listele le face bin/impacheteaza.sh.
 */
defined( 'ABSPATH' ) || exit;
require_once __DIR__ . '/amprenta.php';
if ( ! function_exists( 'mro_versiuni' ) ) {
	/** De unde vin versiunile si cheile publice acceptate. */
	function mro_versiuni_sursa(): array {
		static $f = null; $f ??= (array) json_decode( (string) file_get_contents( __DIR__ . '/sursa.json' ), true ) + array( 'adresa' => '', 'chei' => array() );
		return array( 'adresa' => untrailingslashit( trim( (string) mro_set( 'actualizari', 'adresa' ) ) ?: (string) $f['adresa'] ), 'chei' => (array) $f['chei'] );
	}
	/** Ultima lista de versiuni buna. $intreaba = o cere acum de la sursa, cel mult o data pe pagina; daca nu merge, ramane cea dinainte. */
	function mro_versiuni( bool $intreaba = false ): ?array {
		static $cerut = false; $v = (array) get_option( 'mro_versiuni', array() ); $de = mro_versiuni_sursa()['adresa']; if ( ( $v['de'] ?? '' ) !== $de ) { $v = array(); }
		if ( $intreaba && ! $cerut ) { $cerut = true; list( $d, $e ) = mro_versiuni_cere(); $v = array( 'de' => $de, 'cand' => time(), 'date' => $d ?? ( $v['date'] ?? null ), 'eroare' => $e ); update_option( 'mro_versiuni', $v, false ); }
		return $v['date'] ?? null;
	}
	/** De ce nu a mers ultima intrebare. Gol daca a mers. */
	function mro_versiuni_eroare(): string { return (string) ( ( (array) get_option( 'mro_versiuni', array() ) )['eroare'] ?? '' ); }
	function mro_versiuni_cere(): array {
		$s = mro_versiuni_sursa(); if ( ! $s['adresa'] || ! $s['chei'] ) { return array( null, 'Magazinul nu știe de unde vin versiunile noi.' ); } if ( ! str_starts_with( $s['adresa'], 'https://' ) && ! mro_local() ) { return array( null, 'Adresa versiunilor trebuie să înceapă cu https://.' ); }
		// Nu trimite adresa magazinului: WordPress o pune singur in antet, daca nu ii dai altul.
		$r = wp_safe_remote_get( $s['adresa'] . '/versiuni.json', array( 'timeout' => wp_doing_cron() ? 20 : 6, 'user-agent' => 'magazin-ro/' . MRO_VERSIUNE, 'limit_response_size' => MB_IN_BYTES ) );
		if ( is_wp_error( $r ) ) { return array( null, 'Adresa versiunilor nu răspunde: ' . $r->get_error_message() ); } $c = (int) wp_remote_retrieve_response_code( $r ); return 200 === $c ? mro_versiuni_desface( wp_remote_retrieve_body( $r ), $s['chei'] ) : array( null, "Adresa versiunilor a răspuns cu codul $c." );
	}
	function mro_act_dosar( string $ce ): string { return 'plugin' === $ce ? WP_PLUGIN_DIR . '/' . dirname( plugin_basename( MRO_FISIER ) ) : get_theme_root( 'magazin-baza' ) . '/magazin-baza'; }
	function mro_act_versiune( string $ce ): string { return 'plugin' === $ce ? MRO_VERSIUNE : (string) wp_get_theme( 'magazin-baza' )->get( 'Version' ); }

	/**
	 * Adresa arhivei, asa cum o vede WordPress: una care nu exista. Arhiva adevarata o descarca doar mro_act_descarca(), dupa verificari. Daca pluginul e oprit sau
	 * WooCommerce lipseste cand apasa cineva „Actualizeaza”, WordPress nu are ce instala singur, deci nu sterge ce e doar al magazinului.
	 */
	function mro_act_pachet( array $x ): string { return 'https://magazin-ro.invalid/' . $x['fisier']; }
	/** Raspunsul pentru WordPress. Pe calculatorul tau folderele sunt legate de sablon, deci nu e nimic de actualizat. */
	function mro_act_oferta( string $ce ) {
		if ( is_link( mro_act_dosar( $ce ) ) || ! is_dir( mro_act_dosar( $ce ) ) ) { return false; } $v = mro_versiuni( true ); if ( ! $v ) { return false; } $x = $v[ $ce ]; $slug = 'plugin' === $ce ? 'magazin-ro' : 'magazin-baza';
		return array( 'plugin' === $ce ? 'slug' : 'theme' => $slug, 'version' => $x['versiune'], 'url' => self_admin_url( "plugin-install.php?tab=plugin-information&plugin=$slug&section=changelog" ), 'package' => mro_act_pachet( $x ), 'requires' => (string) ( $x['wp'] ?? '' ), 'requires_php' => (string) ( $x['php'] ?? '' ), 'tested' => (string) ( $v['testat'] ?? '' ) );
	}
	/** Ce asteapta sa fie instalat, dupa ultima verificare a WordPress: plugin => versiune, tema => versiune. */
	function mro_act_de_facut(): array {
		$p = get_site_transient( 'update_plugins' )->response[ plugin_basename( MRO_FISIER ) ]->new_version ?? ''; $t = get_site_transient( 'update_themes' )->response['magazin-baza']['new_version'] ?? '';
		return array_filter( array( 'plugin' => $p, 'tema' => $t ), fn( $v, $k ) => $v && version_compare( $v, mro_act_versiune( $k ), '>' ), ARRAY_FILTER_USE_BOTH );
	}
	/** Noutatile versiunilor, cele noi intai, ca pagina de detalii a WordPress. */
	function mro_act_noutati(): string {
		$n = (array) ( mro_versiuni()['noutati'] ?? array() ); uksort( $n, fn( $a, $b ) => version_compare( (string) $b, (string) $a ) ); $h = '';
		foreach ( $n as $v => $l ) { $h .= '<h4>' . esc_html( $v ) . '</h4><ul>' . implode( '', array_map( fn( $x ) => '<li>' . esc_html( (string) $x ) . '</li>', (array) $l ) ) . '</ul>'; } return $h ?: '<p>Nu am găsit nimic despre versiunea nouă.</p>';
	}
	/** Ce afla omul inainte sa apese „Actualizează”: de ce nu merge sau cat de veche e ultima copie de siguranta. */
	function mro_act_inainte(): string {
		require_once __DIR__ . '/instalare.php'; $e = array(); foreach ( array_keys( mro_act_de_facut() ) as $ce ) { $nu = mro_act_opreste( $ce ); if ( $nu ) { $e[] = ( 'plugin' === $ce ? 'Pluginul: ' : 'Tema: ' ) . mb_strtolower( mb_substr( $nu, 0, 1 ) ) . mb_substr( $nu, 1 ); } } if ( $e ) { return 'Nu se poate instala încă. ' . implode( ' ', $e ); }
		$c = (int) get_option( 'mro_copie_buna', 0 ); return $c && $c > time() - 2 * DAY_IN_SECONDS ? 'Ultima copie de siguranță: ' . wp_date( 'j F, H:i', $c ) . '. Setările, comenzile și paginile rămân cum sunt.' : 'Fă întâi o copie de siguranță, din Setări > UpdraftPlus' . ( $c ? ': ultima e din ' . wp_date( 'j F', $c ) : '' ) . '. Setările, comenzile și paginile rămân cum sunt.';
	}
}
return array(
	'titlu' => 'Actualizări din panou', 'grup' => 'tehnic',
	'descriere' => 'Versiunile noi ale pluginului și ale temei apar în Panou control > Actualizări și se instalează de acolo. Setările, comenzile și paginile rămân. Se instalează doar ce e semnat de cine ți-a făcut magazinul. O funcție nouă vine oprită, până o pornești tu.',
	'setari' => array( 'adresa' => array( 'eticheta' => 'Adresa de unde vin versiunile', 'tip' => 'url', 'implicit' => '', 'ajutor' => 'Las-o goală dacă nu ți s-a dat alta: magazinul o știe pe cea a firmei care l-a făcut.' ) ),
	'porneste' => function () {
		add_filter( 'update_plugins_magazin-ro.invalid', fn( $u, $d, $f ) => plugin_basename( MRO_FISIER ) === $f ? mro_act_oferta( 'plugin' ) : $u, 10, 3 );
		add_filter( 'update_themes_magazin-ro.invalid', fn( $u, $d, $f ) => 'magazin-baza' === $f ? mro_act_oferta( 'tema' ) : $u, 10, 3 );
		require_once __DIR__ . '/instalare.php'; mro_act_porneste_instalarea();
		add_filter( 'plugins_api', function ( $r, $ce, $a ) {
			$k = array( 'magazin-ro' => 'plugin', 'magazin-baza' => 'tema' )[ $a->slug ?? '' ] ?? ''; if ( 'plugin_information' !== $ce || ! $k ) { return $r; } $v = mro_versiuni(); $x = $v[ $k ] ?? array();
			return (object) ( array( 'name' => 'plugin' === $k ? 'Magazin RO' : 'Tema Magazin Bază', 'slug' => $a->slug, 'version' => $x['versiune'] ?? mro_act_versiune( $k ), 'requires' => $x['wp'] ?? '', 'requires_php' => $x['php'] ?? '', 'tested' => $v['testat'] ?? '', 'last_updated' => $v['emis'] ?? '', 'external' => true, 'sections' => array( 'changelog' => mro_act_noutati() ) ) + ( 'plugin' === $k && $x ? array( 'download_link' => mro_act_pachet( $x ) ) : array() ) );
		}, 20, 3 );
		add_filter( 'mro_de_facut', function ( $l ) { $n = current_user_can( 'update_plugins' ) ? mro_act_de_facut() : array(); $l[] = array( count( $n ), 'actualizare a magazinului', 'actualizări ale magazinului', 'update-core.php', $n ? 'versiunea ' . reset( $n ) . ( 1 === count( $n ) ? ', ' . ( isset( $n['tema'] ) ? 'tema' : 'pluginul' ) : ', pluginul și tema' ) : '' ); return $l; } );
		// Pe pagina care tocmai instaleaza (action=do-plugin-upgrade), anuntul ar ramane deasupra reusitei.
		add_action( 'admin_notices', function () { if ( in_array( get_current_screen()->id ?? '', array( 'update-core', 'plugins', 'themes' ), true ) && ! str_starts_with( mro_cere( 'action' ), 'do-' ) && current_user_can( 'update_plugins' ) && ( $n = mro_act_de_facut() ) ) { echo '<div class="notice notice-info"><p><strong>Magazinul are o versiune nouă, ' . esc_html( reset( $n ) ) . '.</strong> ' . esc_html( mro_act_inainte() ) . '</p></div>'; } } );
		add_filter( 'mro_verificare', function ( $r ) {
			$s = mro_versiuni_sursa(); $v = (array) get_option( 'mro_versiuni', array() ); $e = array(); $legat = is_link( mro_act_dosar( 'plugin' ) ); $a = mro_act_versiune( 'plugin' ); $t = mro_act_versiune( 'tema' ); $n = mro_act_de_facut();
			if ( ! $s['adresa'] ) { $e[] = 'Magazinul nu știe de unde vin versiunile noi. Scrie adresa în Magazin > Funcții > Actualizări din panou.'; } elseif ( ! $s['chei'] ) { $e[] = 'Lipsește cheia cu care se verifică versiunile. O pune bin/exporta.sh, când pregătești magazinul.'; } elseif ( ! $legat && ( $v['eroare'] ?? '' ) ) { $e[] = $v['eroare']; }
			if ( wp_is_file_mod_allowed( 'mro_versiuni' ) ) { foreach ( $legat ? array() : array( 'plugin', 'tema' ) as $x ) { $e[] = mro_act_opreste( $x ); } } else { $e[] = 'Găzduirea nu lasă WordPress să schimbe fișiere (DISALLOW_FILE_MODS), deci nu se poate actualiza din panou.'; }
			if ( $n ) { $e[] = 'Versiunea ' . reset( $n ) . ' așteaptă în Panou control > Actualizări.'; }
			$r[] = mro_rand( 'Versiunea magazinului', $e, ( $a === $t ? "$a." : "Pluginul $a, tema $t." ) . ( ! empty( $v['cand'] ) && ! $legat ? ' Verificat pe ' . wp_date( 'j F, H:i', $v['cand'] ) . '.' : '' ), 'lansare', $n ? 'update-core.php' : 'admin.php?page=magazin-ro#modul-actualizari' ); return $r;
		} );
	},
);
