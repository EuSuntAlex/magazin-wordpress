<?php
/** Magazin > Campanii: daca merge legatura cu serviciul, cati au ajuns acolo, cine a fost refuzat si de ce, cum se trimite o campanie, cum scoti pe cineva. */
defined( 'ABSPATH' ) || exit;
if ( function_exists( 'mro_camp_pagina' ) ) { return; }

function mro_camp_url(): string { return admin_url( 'admin.php?page=mro-campanii' ); }
/** Cifrele paginii: email, sms, asteapta, refuzati. */
function mro_camp_cifre(): array { global $wpdb; $r = mro_camp_are_tabel( 'mro_campanii' ) ? $wpdb->get_row( "SELECT SUM(are_email) AS email, SUM(are_sms) AS sms, SUM(de_trimis>0) AS asteapta, SUM(eroare<>'') AS refuzati FROM " . mro_camp_tabel(), ARRAY_A ) : array(); return array_map( 'intval', (array) $r + array( 'email' => 0, 'sms' => 0, 'asteapta' => 0, 'refuzati' => 0 ) ); } // phpcs:ignore
/** Adresa scurta pusa la sfarsitul SMS-urilor. */
function mro_camp_stop_url(): string { return (string) preg_replace( '~^https?://(www\.)?|/$~', '', mro_pagina_url( 'stop' ) ); }

function mro_camp_pagina(): void {
	global $wpdb; $n = mro_camp_nume(); $l = mro_camp_lipsa(); $c = get_option( 'mro_campanii_cont' ); $c = is_array( $c ) ? $c : array(); $s = mro_camp_stare(); $x = mro_camp_cifre(); $sms = mro_camp_sms(); $setari = '<a href="' . esc_url( admin_url( 'admin.php?page=magazin-ro#modul-campanii' ) ) . '">Schimbă setările</a>'; $brevo = 'brevo' === mro_set( 'campanii', 'serviciu' ); $gresiti = $x['refuzati'] ? $wpdb->get_results( 'SELECT email, telefon, eroare FROM ' . mro_camp_tabel() . " WHERE eroare<>'' ORDER BY id DESC LIMIT 100" ) : array(); // phpcs:ignore
	mro_panou_stil( '.mro-p .cifre{display:flex;flex-wrap:wrap;gap:12px 40px;margin:0 0 14px}.mro-p .cifre dt{color:#50575e}.mro-p .cifre dd{margin:0;font-size:1.7em;line-height:1.3;font-variant-numeric:tabular-nums}.mro-p .pasi{max-width:78ch;margin-left:1.4em}.mro-p .pasi li{margin-bottom:6px}' ); ?>
<div class="wrap mro-p"><h1 class="wp-heading-inline">Campanii</h1><hr class="wp-header-end">
	<?php mro_panou_mesaj(); ?>
	<div class="cutie"><h2><?php echo esc_html( $n ? "Legătura cu $n" : 'Legătura cu serviciul' ); ?></h2>
	<?php if ( $l ) { echo '<p class="rosu">' . esc_html( $l ) . "</p><p>$setari</p>"; } else {
		if ( ! mro_camp_merge() ) { echo '<p>Pe calculatorul tău nu pleacă nimic, ca să nu umbli la contactele adevărate ale magazinului.</p>'; } elseif ( $s['problema'] ) { echo '<p class="rosu">' . esc_html( $s['problema'] ) . '</p><p>Nu s-a pierdut nimeni: ce nu a plecat așteaptă aici.</p>'; }
		echo '<p>' . ( $c ? 'Abonații intră în lista <strong>' . esc_html( $c['nume'] ) . '</strong>' . ( $c['cont'] ? ', în contul „' . esc_html( $c['cont'] ) . '”' : '' ) . '.' : 'Lista se face la prima trimitere.' ) . ( $s['cand'] ? ' Ultima trimitere: ' . esc_html( wp_date( 'j F, H:i', $s['cand'] ) ) . '.' : '' ) . " $setari</p>"; // phpcs:ignore
		echo '<dl class="cifre"><div><dt>Primesc emailuri</dt><dd>' . (int) $x['email'] . '</dd></div>' . ( $sms || $x['sms'] ? '<div><dt>Primesc SMS-uri</dt><dd>' . (int) $x['sms'] . '</dd></div>' : '' ) . '<div><dt>Așteaptă să plece</dt><dd>' . (int) $x['asteapta'] . '</dd></div></dl>';
		mro_panou_forma( 'mro-camp-acum', 'mro_camp_acum' ); echo '<p class="jos"><button class="button button-primary"' . disabled( mro_camp_merge(), false, false ) . '>Verifică și trimite acum</button></p></form>';
	} ?></div>
	<?php if ( $gresiti ) : ?><div class="cutie"><h2><?php echo esc_html( 'De verificat: ' . mro_cate( $x['refuzati'], 'contact', 'contacte' ) ); ?></h2>
		<div class="derulat"><table class="widefat striped stivuit"><thead><tr><th scope="col">Email</th><th scope="col">Telefon</th><th scope="col">Ce spune <?php echo esc_html( $n ); ?></th></tr></thead><tbody><?php foreach ( $gresiti as $r ) { echo '<tr><td><strong>' . esc_html( $r->email ) . '</strong></td><td data-e="Telefon:">' . esc_html( mro_camp_telefon_scris( $r->telefon ) ) . '</td><td>' . esc_html( $r->eroare ) . '</td></tr>'; } ?></tbody></table></div>
		<?php mro_panou_forma( 'mro-camp-iar', 'mro_camp_iar' ); ?><p class="jos"><button class="button">Mai încearcă o dată cu ei</button></p></form></div><?php endif; ?>
	<?php if ( ! $l ) : $lista = '<strong>' . esc_html( $c['nume'] ?? mro_set( 'campanii', 'lista' ) ) . '</strong>'; ?><div class="cutie"><h2>Cum trimiți o campanie</h2><ol class="pasi">
		<?php if ( $brevo ) { ?><li>Intră în <a href="https://app.brevo.com/" target="_blank" rel="noopener">contul tău Brevo</a>, la Campaigns, și începe o campanie nouă, pe email<?php echo $sms ? ' sau pe SMS' : ''; ?>.</li><li>La destinatari alege lista <?php echo $lista; // phpcs:ignore ?>. Cine nu a dat acordul e blocat acolo, deci nu primește mesajul.</li>
		<?php if ( $sms ) { ?><li>La sfârșitul fiecărui SMS scrie: <code>Stop: <?php echo esc_html( mro_camp_stop_url() ); ?></code>. Pe pagina aceea, clientul își scrie numărul și nu mai primește nimic.</li><li>SMS-urile se plătesc separat, în contul Brevo.</li><?php } } else { ?><li>Deschide <a href="<?php echo esc_url( admin_url( 'admin.php?page=mailpoet-newsletters' ) ); ?>">MailPoet</a> și fă un email nou.</li><li>La destinatari alege lista <?php echo $lista; // phpcs:ignore ?>.</li><?php } ?>
		<li>Trimite-ți întâi ție un mesaj de probă și deschide-l pe telefon.</li></ol></div><?php endif; ?>
	<?php mro_panou_forma( 'mro-camp-scoate', 'mro_camp_scoate' ); ?><div class="cutie"><h2>Cineva nu mai vrea mesaje</h2><p>Dacă un client te roagă la telefon sau pe email, scoate-l de aici: nu mai primește nici emailuri, nici SMS-uri cu oferte. Mesajele despre comenzi vin în continuare.</p>
		<p class="camp"><label for="mro-camp-cine">Emailul sau telefonul</label><input type="text" id="mro-camp-cine" name="cine" autocomplete="off" required></p><p class="jos"><button class="button">Scoate din liste</button></p></div></form>
</div>
	<?php
}

/** Leaga din nou contul, ia dezabonarile de acolo si trimite ce asteapta. Intoarce [a mers, mesajul]. */
function mro_camp_acum(): array {
	$c = mro_camp_cont( true ); if ( is_wp_error( $c ) ) { mro_camp_stare( $c->get_error_message() ); return array( false, $c->get_error_message() ); }
	mro_camp_citeste(); mro_camp_trimite(); $s = mro_camp_stare(); if ( $s['problema'] ) { return array( false, $s['problema'] ); } $x = mro_camp_cifre();
	return array( true, 'Legătura cu ' . mro_camp_nume() . ' merge. ' . ( $x['asteapta'] ? 'Mai așteaptă ' . mro_cate( $x['asteapta'], 'contact', 'contacte' ) . ': pleacă singuri, în câteva minute.' : 'Toți abonații sunt în lista „' . $c['nume'] . '”.' ) );
}

function mro_camp_porneste_pagina(): void {
	add_action( 'admin_menu', fn() => add_submenu_page( 'magazin-ro', 'Campanii', 'Campanii', 'manage_woocommerce', 'mro-campanii', 'mro_camp_pagina' ), 15 );
	mro_panou_actiune( 'mro_camp_acum', function () { if ( mro_camp_merge() ) { list( $bine, $t ) = mro_camp_acum(); mro_panou_spune( $t, $bine ); } return mro_camp_url(); } );
	mro_panou_actiune( 'mro_camp_iar', function () { global $wpdb; $n = (int) $wpdb->query( 'UPDATE ' . mro_camp_tabel() . " SET eroare='', de_trimis=de_trimis+1 WHERE eroare<>''" ); mro_camp_programeaza(); mro_panou_spune( 'Îi mai trimitem o dată: ' . mro_cate( $n, 'contact', 'contacte' ) . '. Rezultatul apare aici în câteva minute.', true ); return mro_camp_url(); } ); // phpcs:ignore
	mro_panou_actiune( 'mro_camp_scoate', function () {
		$c = trim( mro_cere( 'cine' ) ); $e = str_contains( $c, '@' ) ? strtolower( sanitize_email( $c ) ) : mro_camp_telefon( $c ); if ( ! $e ) { mro_panou_spune( 'Scrie o adresă de email sau un număr de mobil, de exemplu 0722 123 456.' ); return mro_camp_url(); }
		$n = mro_camp_scoate( $e ); if ( $n && function_exists( 'mro_jurnal' ) ) { mro_jurnal( 'setare', 0, 'Campanii: am scos din liste un client, la cererea lui' ); } mro_panou_spune( $n ? 'Gata, nu mai primește oferte.' : 'Nu e în nicio listă, deci nu primește oferte de la tine.', true ); return mro_camp_url();
	} );
}
