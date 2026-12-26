<?php
/** Verificarea de dinainte de lansare: aceeasi in terminal (wp magazin verifica), la export si in panou (Magazin > Verificare). */
defined( 'ABSPATH' ) || exit;

/** Pe calculatorul tau, nu pe gazduire. */
function mro_local(): bool { return (bool) apply_filters( 'mro_local', 'local' === wp_get_environment_type() ); }

/** Adresele de proba (.test) dintr-un text. */
function mro_adrese_proba( string $t ): array { return preg_match_all( '/[\w.+-]+@(?:[\w-]+\.)+test\b/i', $t, $m ) ? array_values( array_unique( array_map( 'strtolower', $m[0] ) ) ) : array(); }
/** Setarile in care a ramas o adresa de proba; valorile temporare si sarcinile programate dispar singure. */
function mro_sql_optiuni_proba( string $ce = 'option_name' ): string { global $wpdb; return "SELECT $ce FROM {$wpdb->options} WHERE option_value LIKE '%@%.test%' AND option_name NOT LIKE '%\\_transient\\_%' AND option_name <> 'cron'"; }
/** Toate adresele de proba din baza de date, pe locuri. Fara cozi de sarcini, sesiuni, jurnale si valori temporare: dispar singure. */
function mro_adrese_ramase(): array {
	global $wpdb; $r = array(); $nume = array( 'options' => 'Setări', 'users' => 'Conturi', 'usermeta' => 'Conturi', 'posts' => 'Pagini, produse și comenzi', 'postmeta' => 'Pagini, produse și comenzi', 'comments' => 'Recenzii și note de comandă', 'mro_abonati' => 'Abonați la newsletter', 'mro_cosuri' => 'Coșuri abandonate', 'mro_mesaje' => 'Mesaje din contact', 'mro_intrebari' => 'Întrebări despre produse', 'mro_oferte' => 'Cereri de ofertă', 'mro_campanii' => 'Contacte pentru campanii' );
	foreach ( $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix ) . '%' ) ) as $t ) {
		$n = substr( $t, strlen( $wpdb->prefix ) ); if ( preg_match( '/^(actionscheduler_|woocommerce_sessions|woocommerce_log|wc_admin_note|wc_customer_lookup|wc_rate_limits|mro_jurnal$)/', $n ) ) { continue; }
		foreach ( $wpdb->get_results( "SHOW COLUMNS FROM `$t`" ) as $c ) {
			if ( ! preg_match( '/char|text|json/i', $c->Type ) ) { continue; }
			if ( 'options' === $n && 'option_value' !== $c->Field ) { continue; }
			foreach ( $wpdb->get_results( 'options' === $n ? mro_sql_optiuni_proba( 'option_name AS k, option_value AS v' ) : "SELECT '' AS k, `{$c->Field}` AS v FROM `$t` WHERE `{$c->Field}` LIKE '%@%.test%' LIMIT 500" ) as $x ) { foreach ( mro_adrese_proba( (string) $x->v ) as $e ) { $r[ $nume[ $n ] ?? ( str_starts_with( $n, 'wc_order' ) ? 'Comenzi' : $n ) ][ $x->k . $e ] = $e . ( $x->k ? " ({$x->k})" : '' ); } } // phpcs:ignore
		}
	}
	return array_map( 'array_values', $r );
}

/** Un IBAN scris corect (cifra de control, ISO 13616). */
function mro_iban_valid( string $i ): bool {
	$i = strtoupper( preg_replace( '/\s+/', '', $i ) ); if ( ! preg_match( '/^[A-Z]{2}\d{2}[A-Z0-9]{11,30}$/', $i ) || ( str_starts_with( $i, 'RO' ) && 24 !== strlen( $i ) ) ) { return false; }
	$r = 0; foreach ( str_split( preg_replace_callback( '/[A-Z]/', fn( $m ) => (string) ( ord( $m[0] ) - 55 ), substr( $i, 4 ) . substr( $i, 0, 4 ) ) ) as $c ) { $r = ( $r * 10 + (int) $c ) % 97; } return 1 === $r;
}

/** Ce anume a confirmat emailul de proba: daca se schimba serverul de email, expeditorul sau domeniul, confirmarea nu mai e buna. */
function mro_email_amprenta(): string { $s = get_option( 'mro_setari', array() )['smtp'] ?? array(); ksort( $s ); return md5( wp_json_encode( array( $s, get_option( 'woocommerce_email_from_address' ), wp_parse_url( home_url(), PHP_URL_HOST ) ) ) ); }
/** Emailurile ajung: cineva a apasat butonul din emailul de proba. */
function mro_email_confirmat(): bool { return mro_email_amprenta() === ( get_option( 'mro_email_ok', array() )['ce'] ?? '' ); }

function mro_email_proba( string $catre ) {
	if ( ! is_email( $catre ) ) { return new WP_Error( 'adresa', 'Adresa nu e scrisă corect.' ); }
	$j = wp_generate_password( 24, false ); update_option( 'mro_email_proba', array( 'semn' => wp_hash( $j ), 'ce' => mro_email_amprenta(), 'cand' => time() ), false );
	$g = null; $f = function ( $e ) use ( &$g ) { $g = $e; }; add_action( 'wp_mail_failed', $f );
	$ok = mro_email( $catre, 'Email de probă de la ' . get_bloginfo( 'name' ), 'Emailurile ajung', '<p>Dacă citești asta, magazinul poate trimite emailuri. Uită-te și dacă a ajuns în Inbox, nu în Spam.</p>' . mro_buton_email( add_query_arg( 'mro_email_ok', $j, home_url( '/' ) ), 'Am primit emailul' ) );
	remove_action( 'wp_mail_failed', $f ); return $ok ? true : ( $g ?? new WP_Error( 'email', 'Serverul nu a primit emailul.' ) );
}
add_action( 'init', function () {
	if ( ! isset( $_GET['mro_email_ok'] ) ) { return; } // phpcs:ignore
	$p = (array) get_option( 'mro_email_proba', array() ); $bun = ! empty( $p['semn'] ) && $p['cand'] > time() - DAY_IN_SECONDS && hash_equals( $p['semn'], wp_hash( mro_cere( 'mro_email_ok' ) ) );
	if ( $bun ) { update_option( 'mro_email_ok', array( 'ce' => $p['ce'], 'cand' => time() ), false ); }
	nocache_headers(); wp_die( $bun ? '<h1>Mulțumim!</h1><p>Emailurile magazinului ajung.</p>' : '<h1>Linkul a expirat</h1><p>Trimite alt email de probă din Magazin &gt; Verificare.</p>', 'Email de probă', array( 'response' => $bun ? 200 : 410, 'link_url' => home_url( '/' ), 'link_text' => 'Mergi la magazin' ) );
} );

/** Sarcina programata care a intarziat cel mai mult, in minute. */
function mro_cron_intarziere(): int { $t = array_key_first( _get_cron_array() ?: array() ); return $t ? max( 0, intdiv( time() - (int) $t, 60 ) ) : 0; }

/** Un rand din verificare. Fara probleme e „bine”; altfel are starea ceruta. */
function mro_rand( string $titlu, array $probleme, string $bine, string $stare = 'opreste', string $link = '', array $randuri = array() ): array { $probleme = array_filter( $probleme ); return array( 'stare' => $probleme ? $stare : 'bine', 'titlu' => $titlu, 'text' => $probleme ? implode( ' ', $probleme ) : $bine, 'link' => $link, 'randuri' => $randuri ); }

/** O valoare ramasa din fisierul de exemplu: „Firma Exemplu”, RO00000000, 0700 000 000. */
function mro_valoare_exemplu( string $v ): bool { return (bool) ( preg_match( '/\bexemplu\b/iu', $v ) || preg_match( '/^\D*0{5,}|0{6,}$/', preg_replace( '/[\s.\-\/+]/', '', $v ) ) ); }

/**
 * Lista de verificari. „opreste” = nu are voie sa plece spre client; „lansare” = de facut inainte sa se deschida magazinul; „bine”.
 * O functie isi poate adauga randul cu filtrul mro_verificare si mro_rand().
 */
function mro_verificare(): array {
	global $wpdb; $r = array(); $local = mro_local(); $f = array(); foreach ( array( 'denumire', 'cui', 'reg_com', 'sediu', 'telefon', 'email', 'banca' ) as $k ) { $f[ $k ] = trim( (string) mro_set( 'date-firma', $k ) ); }
	$pune = function ( ...$x ) use ( &$r ) { $r[] = mro_rand( ...$x ); };
	$magazin = fn( $m ) => "admin.php?page=magazin-ro#modul-$m"; $wc = fn( $t ) => "admin.php?page=wc-settings&tab=$t";

	$l = mro_adrese_ramase(); $pune( 'Adrese de probă', $l ? array( 'Au rămas adrese inventate (.test). Pune adresa reală la magazin.email și firma.email în fișierul clientului și aplică-l, apoi șterge definitiv comenzile, conturile și înscrierile de probă.' ) : array(), 'Niciuna.', 'opreste', '', array_map( fn( $u, $x ) => "$u: " . implode( ', ', array_slice( $x, 0, 8 ) ) . ( count( $x ) > 8 ? ' și încă ' . ( count( $x ) - 8 ) : '' ), array_keys( $l ), $l ) );

	$e = array(); $a = (string) get_option( 'woocommerce_email_from_address' ); if ( ! is_email( $a ) ) { $e[] = 'Lipsește adresa de pe care pleacă emailurile (magazin.email).'; } $n = WC()->mailer()->get_emails()['WC_Email_New_Order'] ?? null; if ( $n && ( ! $n->is_enabled() || ! $n->get_recipient() ) ) { $e[] = 'Nimeni nu primește email la o comandă nouă.'; }
	$pune( 'Cine primește comenzile', $e, $n ? $n->get_recipient() . '.' : $a, 'opreste', $wc( 'email' ) );

	$e = array(); $nume = array( 'denumire' => 'denumirea', 'cui' => 'CUI-ul', 'reg_com' => 'numărul de la Registrul Comerțului', 'sediu' => 'sediul', 'telefon' => 'telefonul', 'email' => 'emailul' ); $lipsa = array_keys( array_filter( array_intersect_key( $f, $nume ), fn( $v ) => '' === $v ) ); if ( $lipsa ) { $e[] = 'Lipsește ' . implode( ', ', array_map( fn( $k ) => $nume[ $k ], $lipsa ) ) . '.'; }
	$altele = $f; if ( mro_activ( 'whatsapp' ) ) { $altele['whatsapp'] = (string) mro_set( 'whatsapp', 'numar' ); } if ( mro_activ( 'siguranta-produs' ) ) { $altele['producator'] = (string) mro_set( 'siguranta-produs', 'producator' ); $altele['producator_adresa'] = (string) mro_set( 'siguranta-produs', 'producator_adresa' ); }
	$proba = array_unique( array_filter( $altele, fn( $v ) => $v && mro_valoare_exemplu( $v ) ) ); if ( $proba ) { $e[] = 'Date de exemplu, nu ale firmei: ' . implode( ', ', $proba ) . '.'; } elseif ( $f['cui'] && ! mro_cui_valid( $f['cui'] ) ) { $e[] = "CUI-ul {$f['cui']} nu e scris corect."; }
	$pune( 'Datele firmei', $e, "{$f['denumire']}, {$f['cui']}.", 'opreste', $magazin( 'date-firma' ) );

	$e = array(); $tva = 'yes' === get_option( 'woocommerce_calc_taxes' ); $cuRo = (bool) preg_match( '/^\s*RO/i', $f['cui'] ); $cota = fn( $c ) => array_values( array_map( fn( $x ) => (float) $x->tax_rate, array_filter( WC_Tax::get_rates_for_tax_class( $c ), fn( $x ) => 'RO' === $x->tax_rate_country ) ) ); $c = $cota( '' ); $cr = in_array( 'cota-redusa', WC_Tax::get_tax_class_slugs(), true ) ? $cota( 'cota-redusa' ) : array();
	if ( $tva && ! $c ) { $e[] = 'Firma e plătitoare de TVA, dar nu există nicio cotă pentru România.'; } if ( $tva && $c && array( 21.0 ) !== $c ) { $e[] = 'Cota standard e ' . implode( ' și ', $c ) . '%, nu 21%.'; } if ( $tva && $cr && array( 11.0 ) !== $cr ) { $e[] = 'Cota redusă e ' . implode( ' și ', $cr ) . '%, nu 11%.'; }
	if ( $f['cui'] && $tva !== $cuRo ) { $e[] = $tva ? 'Magazinul calculează TVA, dar CUI-ul e scris fără RO. Care e corect?' : 'CUI-ul are RO în față, deci firma e plătitoare de TVA, dar magazinul nu calculează TVA.'; }
	if ( $tva && ( 'incl' !== get_option( 'woocommerce_tax_display_shop' ) || 'incl' !== get_option( 'woocommerce_tax_display_cart' ) ) ) { $e[] = 'Prețurile se văd fără TVA. O persoană fizică trebuie să vadă prețul final.'; }
	$pune( 'TVA', $e, $tva ? implode( ' și ', array_map( fn( $x ) => "$x%", array_merge( $c, $cr ) ) ) . ', în prețul afișat.' : 'Firma nu e plătitoare de TVA.', 'opreste', $wc( 'tax' ) );

	$e = array(); $p = array_filter( WC()->payment_gateways()->payment_gateways(), fn( $g ) => 'yes' === $g->enabled ); if ( ! $p ) { $e[] = 'Nicio metodă de plată pornită: nimeni nu poate comanda.'; }
	if ( isset( $p['bacs'] ) ) { $i = array_filter( array_column( (array) get_option( 'woocommerce_bacs_accounts', array() ), 'iban' ) ); if ( ! $i ) { $e[] = 'Transferul bancar e pornit, dar lipsește IBAN-ul.'; } foreach ( $i as $x ) { if ( ! mro_iban_valid( $x ) ) { $e[] = "IBAN-ul $x nu e scris corect: banii nu ar ajunge."; } } }
	$pune( 'Plăți', $e, implode( ', ', array_map( fn( $g ) => wp_strip_all_tags( $g->get_title() ), $p ) ) . '.', 'opreste', $wc( 'checkout' ) );
	$t = array_filter( $p, fn( $g ) => array_filter( array( 'testmode', 'test_mode', 'sandbox', 'is_testing' ), fn( $k ) => in_array( $g->settings[ $k ] ?? '', array( 'yes', '1', 1, true ), true ) ) || in_array( $g->settings['environment'] ?? '', array( 'yes', 'test', 'sandbox' ), true ) ); if ( $t ) { $pune( 'Plata în mod de test', array( implode( ', ', array_map( fn( $g ) => $g->get_method_title(), $t ) ) . ': banii nu se încasează. Treci pe modul real.' ), '', 'lansare', $wc( 'checkout' ) ); }

	$met = array(); foreach ( WC_Shipping_Zones::get_zones() as $z ) { foreach ( $z['shipping_methods'] as $m ) { if ( 'yes' === $m->enabled ) { $met[ $m->id ] = mro_curier_ales( (string) $m->id )?->numele( (string) $m->id ) ?: ( $m->get_title() ?: $m->get_method_title() ); } } } $pune( 'Livrare', array_diff_key( $met, array( 'free_shipping' => 1 ) ) ? array() : array( 'Nicio metodă de livrare cu preț: coșurile mici nu se pot comanda.' ), implode( ', ', $met ) . '.', 'opreste', $wc( 'shipping' ) );
	if ( isset( $met['samedaycourier'] ) ) { $s = (array) get_option( 'woocommerce_samedaycourier_settings', array() ); $pune( 'Contul Sameday', array_filter( array( empty( $s['user'] ) || empty( $s['password'] ) ? 'Lipsesc utilizatorul și parola: fără ele nu se fac AWB-uri și nu se aleg lockere.' : '', ! empty( $s['is_testing'] ) && 'no' !== $s['is_testing'] ? 'E în mod de test: AWB-urile nu sunt reale.' : '' ) ), 'Completat.', 'lansare', $wc( 'shipping' ) . '&section=samedaycourier' ); }

	$pag = get_option( 'mro_pagini', array() ); $lipsa = array_filter( array( 'termeni-si-conditii', 'confidentialitate', 'cookies', 'livrare', 'retur-si-rambursare', 'garantia-legala' ), fn( $k ) => 'publish' !== get_post_status( (int) ( $pag[ $k ] ?? 0 ) ) || ! (int) ( $pag[ $k ] ?? 0 ) ); $pune( 'Paginile cerute de lege', $lipsa ? array( 'Lipsesc sau nu sunt publicate: ' . implode( ', ', $lipsa ) . '.' ) : array(), 'Sunt publicate.', 'opreste', 'edit.php?post_type=page' );
	$d = array_filter( (array) get_option( 'mro_demo', array() ), 'get_post_status' ); $pune( 'Produse demo', $d ? array( 'Au rămas ' . mro_cate( count( $d ), 'element', 'elemente' ) . ' (produse, variante, poze). Șterge-le din terminal: bin/wp.sh magazin demo_sterge' ) : array(), 'Niciunul.', 'opreste', 'edit.php?post_type=product' );
	if ( function_exists( 'mro_siguranta_lipsa' ) && mro_activ( 'siguranta-produs' ) ) { $q = get_posts( array( 'post_type' => 'product', 'post_status' => 'publish', 'fields' => 'ids', 'numberposts' => -1 ) + ( mro_set( 'siguranta-produs', 'producator' ) && mro_set( 'siguranta-produs', 'producator_adresa' ) && mro_set( 'siguranta-produs', 'producator_contact' ) ? array( 'meta_key' => '_mro_producator', 'meta_compare' => '!=', 'meta_value' => '' ) : array() ) ); $x = array_filter( $q, fn( $i ) => mro_siguranta_lipsa( wc_get_product( $i ) ) ); $pune( 'Producătorul pe produse', $x ? array( mro_cate( count( $x ), 'produs nu are', 'produse nu au' ) . ' producătorul cu adresă și contact, cerut de Regulamentul (UE) 2023/988.' ) : array(), 'Completat.', 'lansare', $magazin( 'siguranta-produs' ), array_map( 'get_the_title', array_slice( $x, 0, 5 ) ) ); }
	if ( $local && ( $n = array_sum( array_map( 'wc_orders_count', array_map( fn( $s ) => substr( $s, 3 ), array_keys( wc_get_order_statuses() ) ) ) ) ) ) { $pune( 'Comenzi făcute aici', array( mro_cate( $n, 'comandă pleacă', 'comenzi pleacă' ) . ' spre client odată cu magazinul. Dacă sunt de probă, șterge-le definitiv.' ), '', 'lansare', 'admin.php?page=wc-orders' ); }

	$smtp = mro_activ( 'smtp' ) && mro_set( 'smtp', 'server' ); $e = array(); if ( ! $smtp ) { $e[] = 'Serverul de email (SMTP) nu e completat, deci mesajele ajung ușor în spam.'; } elseif ( mro_set( 'smtp', 'utilizator' ) && ! defined( 'MRO_SMTP_PAROLA' ) ) { $e[] = 'Lipsește parola de email din wp-config.php: define( \'MRO_SMTP_PAROLA\', \'…\' );'; } if ( ! mro_email_confirmat() ) { $e[] = 'Nimeni nu a confirmat un email de probă' . ( $local ? '; se face pe găzduire.' : ': trimite unul din Magazin > Verificare și apasă butonul din el.' ); }
	$pune( 'Emailuri (SMTP)', mro_email_confirmat() ? array() : $e, 'Emailul de probă a ajuns' . ( $smtp ? '.' : ', fără SMTP.' ), 'lansare', $magazin( 'smtp' ) );
	$pune( 'Google', get_option( 'blog_public' ) ? array() : array( 'Motoarele de căutare sunt oprite. La lansare, debifează în Setări > Citire sau pune "indexare": true în fișierul clientului.' ), 'Magazinul se poate indexa.', 'lansare', 'options-reading.php' );
	$i = mro_cron_intarziere(); $real = defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON; $pune( 'Sarcini programate (cron)', $real && $i < 45 ? array() : array( ( $real ? "Nu mai rulează: cea mai veche așteaptă de $i minute." : 'Rulează doar când intră cineva pe site, deci noaptea copiile și emailurile întârzie.' ) . ( $local ? ' Pe găzduire, pagina asta îți dă linia exactă pentru cron.' : ' Pune în wp-config.php: define( \'DISABLE_WP_CRON\', true ); și pe găzduire, la 5 minute:' ) ), 'Rulează din cronul găzduirii.', 'lansare', '', $local || ( $real && $i < 45 ) ? array() : array( "curl -s '" . site_url( 'wp-cron.php?doing_wp_cron' ) . "' >/dev/null" ) );
	if ( ! $local ) { $pune( 'Conexiune sigură (HTTPS)', str_starts_with( home_url(), 'https://' ) && str_starts_with( site_url(), 'https://' ) ? array() : array( 'Adresa magazinului nu începe cu https://.' ), 'Pornită.', 'lansare', 'options-general.php' ); if ( WP_DEBUG && WP_DEBUG_DISPLAY ) { $pune( 'Erori la vedere', array( 'Vizitatorii văd mesajele de eroare. Scoate WP_DEBUG din wp-config.php.' ), '', 'lansare' ); } }
	return apply_filters( 'mro_verificare', $r );
}
