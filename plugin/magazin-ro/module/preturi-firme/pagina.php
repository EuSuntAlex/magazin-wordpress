<?php
/** Magazin > Clienți firme: cererile de cont, clientii cu un tip si regulile lor. */
defined( 'ABSPATH' ) || exit;
if ( function_exists( 'mro_firme_pagina' ) ) { return; }

function mro_firme_url( string $x = '' ): string { return admin_url( "admin.php?page=mro-firme$x" ); }
function mro_firme_reguli_url(): string { return admin_url( 'admin.php?page=magazin-ro#modul-preturi-firme' ); }

/** Alegerea tipului. $gol e ce scrie cand nu are niciunul. */
function mro_tip_alege( string $nume, string $ales, string $gol, string $id = '' ): string {
	$h = '<select name="' . esc_attr( $nume ) . '"' . ( $id ? ' id="' . esc_attr( $id ) . '"' : ' aria-label="Tip de client"' ) . '><option value="">' . esc_html( $gol ) . '</option>';
	foreach ( mro_tipuri() as $s => $t ) { $h .= '<option value="' . esc_attr( $s ) . '"' . selected( $ales, $s, false ) . '>' . esc_html( $t['nume'] ) . '</option>'; }
	if ( $ales && ! isset( mro_tipuri()[ $ales ] ) ) { $h .= '<option value="' . esc_attr( $ales ) . '" selected>' . esc_html( $ales ) . ' (nu mai e în reguli)</option>'; } return "$h</select>";
}
/** Regulile unui tip, pe intelesul omului: „15% la tot magazinul, 20% la Vaze, fără reducere la Cărți”. */
function mro_tip_reguli_text( string $s ): string {
	$r = array(); foreach ( mro_tipuri()[ $s ]['reguli'] as list( $c, $p ) ) { $u = $c ? 'la ' . ( get_term( $c[0], 'product_cat' )->name ?? '' ) : 'la tot magazinul'; $r[] = $p > 0 ? str_replace( '.', ',', (string) $p ) . "% $u" : "fără reducere $u"; }
	return $r ? implode( ', ', $r ) : 'doar prețurile scrise pe produse';
}

function mro_firme_pagina(): void {
	$tip = mro_tipuri(); $cer = mro_firme_cereri(); $cauta = mro_cere( 'cauta' ); $pag = max( 1, absint( mro_cere( 'pag' ) ) ); mro_panou_stil( '.mro-p .firma-cerere{border-top:1px solid #ececee;padding:14px 0}.mro-p .firma-cerere:first-of-type{border:0;padding-top:0}.mro-p .firma-cerere p{margin:0 0 6px}.mro-p td{vertical-align:middle}@media(max-width:782px){.mro-p .stivuit select{margin:4px 0;width:100%;max-width:none}.mro-p .jos .button,.mro-p .jos select,.mro-p .jos input[type=text]{min-height:40px}}' );
	$q = new WP_User_Query( array( 'meta_key' => '_mro_tip_client', 'meta_compare' => 'EXISTS', 'number' => 50, 'paged' => $pag, 'orderby' => 'display_name', 'search' => $cauta ? "*$cauta*" : '', 'search_columns' => array( 'user_email', 'user_login', 'display_name' ) ) ); $l = $q->get_results(); $tot = $q->get_total(); // phpcs:ignore ?>
<div class="wrap mro-p"><h1 class="wp-heading-inline">Clienți firme</h1><hr class="wp-header-end">
	<?php mro_panou_mesaj();
	if ( $cer ) { echo '<div class="cutie"><h2>Cereri de cont</h2>'; foreach ( $cer as $w ) { $c = mro_cont_firma( $w->ID ); $n = trim( "$w->first_name $w->last_name" ) ?: $w->display_name;
		mro_panou_forma( "mro-firma-$w->ID", 'mro_firma_raspunde', array( 'client' => $w->ID ) );
		echo '<div class="firma-cerere"><p><strong>' . esc_html( $c['firma'] ?? '' ) . '</strong>, CUI ' . esc_html( $c['cui'] ?? '' ) . ( isset( $c['anaf'] ) ? '<br>' . ( $c['anaf'] ? 'La ANAF: ' . esc_html( $c['anaf'] ) : '<span class="rosu">ANAF nu a găsit firma sau nu a răspuns.</span>' ) : '' ) . '</p><p>' . esc_html( $n ) . ', <a href="mailto:' . esc_attr( $w->user_email ) . '">' . esc_html( $w->user_email ) . '</a>' . ( ! empty( $c['telefon'] ) ? ', ' . esc_html( $c['telefon'] ) : '' ) . '. Cerută pe ' . esc_html( wp_date( 'j F Y', (int) ( $c['creat'] ?? time() ) ) ) . '.</p>' . ( ! empty( $c['mesaj'] ) ? '<p>„' . nl2br( esc_html( $c['mesaj'] ) ) . '”</p>' : '' );
		if ( $tip ) { echo '<p class="jos"><label for="mro-ft-' . (int) $w->ID . '">Îi dau prețurile pentru</label> ' . mro_tip_alege( 'tip', count( $tip ) > 1 ? '' : (string) array_key_first( $tip ), 'alege', "mro-ft-$w->ID" ) . ' <button class="button button-primary" name="ce" value="da">Acceptă</button></p><p class="jos"><label class="screen-reader-text" for="mro-fm-' . (int) $w->ID . '">De ce nu, pentru client</label><input type="text" id="mro-fm-' . (int) $w->ID . '" name="motiv" maxlength="300" style="width:min(100%,420px)" placeholder="De ce nu (îi ajunge clientului, opțional)"> <button class="button" name="ce" value="nu">Refuză</button></p>'; } // phpcs:ignore
		echo '</div></form>'; } echo '</div>'; } ?>
	<div class="cutie"><h2>Tipuri și reduceri</h2><?php
	if ( ! $tip ) { echo '<p>Încă nu ai scris niciun tip de client. Începe cu unul, de exemplu <code>Revânzători | toate | 15</code>.</p>'; } else { echo '<ul style="list-style:disc;padding-left:1.4em">'; foreach ( $tip as $s => $t ) { echo '<li><strong>' . esc_html( $t['nume'] ) . ':</strong> ' . esc_html( mro_tip_reguli_text( $s ) ) . '.' . ( $t['gresite'] ? ' <span class="rosu">Nu înțeleg: „' . esc_html( implode( '”, „', $t['gresite'] ) ) . '”. Verifică numele categoriei și procentul.</span>' : '' ) . '</li>'; } echo '</ul><p>Un produs poate avea și un preț al lui pentru fiecare tip: îl scrii pe produs, în Generale.</p>'; } ?>
		<p><a class="button" href="<?php echo esc_url( mro_firme_reguli_url() ); ?>">Schimbă regulile</a></p></div>
	<div class="cutie"><h2>Clienți cu prețurile lor</h2>
	<?php if ( $tot > 10 || '' !== $cauta ) : ?><form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="jos" style="margin:0 0 12px"><input type="hidden" name="page" value="mro-firme"><label class="screen-reader-text" for="mro-fc">Caută un client</label><input type="search" id="mro-fc" name="cauta" value="<?php echo esc_attr( $cauta ); ?>" placeholder="Nume sau email"><button class="button">Caută</button></form><?php endif;
	if ( ! $l ) { echo '<p>' . ( '' !== $cauta ? 'Nu am găsit niciun client.' : 'Niciun client până acum. Îl adaugi mai jos sau îi accepți cererea.' ) . '</p>'; } else { mro_panou_forma( 'mro-firme-lista', 'mro_firme_salveaza' ); ?>
		<div class="derulat"><table class="widefat striped stivuit"><thead><tr><th scope="col">Client</th><th scope="col">Firmă</th><th scope="col">Comenzi</th><th scope="col">Tip de client</th></tr></thead><tbody>
		<?php foreach ( $l as $w ) { $f = (string) get_user_meta( $w->ID, 'billing_company', true ); $cui = (string) get_user_meta( $w->ID, 'billing_cui', true ); echo '<tr><td><a href="' . esc_url( get_edit_user_link( $w->ID ) ) . '"><strong>' . esc_html( trim( "$w->first_name $w->last_name" ) ?: $w->display_name ) . '</strong></a><br>' . esc_html( $w->user_email ) . '</td><td>' . esc_html( $f . ( $cui ? ", CUI $cui" : '' ) ) . '</td><td data-e="Comenzi:">' . (int) wc_get_customer_order_count( $w->ID ) . '</td><td>' . mro_tip_alege( "tip[$w->ID]", (string) get_user_meta( $w->ID, '_mro_tip_client', true ), 'prețul din magazin' ) . '</td></tr>'; } // phpcs:ignore ?>
		</tbody></table></div><p class="jos"><button class="button button-primary">Salvează</button></p></form>
		<?php if ( $tot > 50 ) { echo '<div class="tablenav"><div class="tablenav-pages">' . paginate_links( array( 'base' => add_query_arg( 'pag', '%#%' ), 'format' => '', 'current' => $pag, 'total' => (int) ceil( $tot / 50 ) ) ) . '</div></div>'; } } // phpcs:ignore ?></div>
	<?php if ( $tip ) { mro_panou_forma( 'mro-firme-adauga', 'mro_firme_adauga' ); ?><div class="cutie"><h2>Adaugă un client</h2><p>Trebuie să aibă deja cont în magazin.</p>
		<p class="camp"><label for="mro-fa-e">Emailul contului</label><input type="text" inputmode="email" id="mro-fa-e" name="email" autocomplete="off" required></p><p class="camp"><label for="mro-fa-t">Tip de client</label><?php echo mro_tip_alege( 'tip', count( $tip ) > 1 ? '' : (string) array_key_first( $tip ), 'alege', 'mro-fa-t' ); // phpcs:ignore ?></p><p class="jos"><button class="button">Adaugă</button></p></div></form><?php } ?>
</div>
	<?php
}

function mro_firme_porneste_pagina(): void {
	add_action( 'admin_menu', fn() => add_submenu_page( 'magazin-ro', 'Clienți firme', 'Clienți firme', 'manage_woocommerce', 'mro-firme', 'mro_firme_pagina' ), 15 ); $bun = fn( string $t ) => isset( mro_tipuri()[ $t ] ) ? $t : '';
	mro_panou_actiune( 'mro_firma_raspunde', function () use ( $bun ) {
		$u = absint( mro_cere( 'client' ) ); $c = mro_cont_firma( $u ); $t = $bun( mro_cere( 'tip' ) ); if ( ! $c || ! get_user_meta( $u, '_mro_cont_firma_nou', true ) ) { return mro_firme_url(); } $da = 'da' === mro_cere( 'ce' );
		if ( $da && ! $t ) { mro_panou_spune( "Alege tipul de client pentru {$c['firma']}, apoi apasă „Acceptă”." ); return mro_firme_url(); }
		mro_cont_firma_raspunde( $u, $da ? $t : '', mro_cere( 'motiv' ) ); mro_panou_spune( $da ? "{$c['firma']} vede de acum prețurile pentru " . mro_tip_nume( $t ) . '. Clientul a primit un email.' : "Am refuzat cererea de la {$c['firma']}. Clientul a primit un email.", true ); return mro_firme_url();
	} );
	mro_panou_actiune( 'mro_firme_salveaza', function () use ( $bun ) {
		$n = 0; foreach ( (array) wp_unslash( $_POST['tip'] ?? array() ) as $u => $t ) { $u = absint( $u ); $t = is_string( $t ) ? sanitize_title( $t ) : ''; $era = (string) get_user_meta( $u, '_mro_tip_client', true ); if ( $u && $era && $t !== $era && ( '' === $t || $bun( $t ) ) ) { mro_tip_pune( $u, $t ); $n++; } } // phpcs:ignore
		mro_panou_spune( $n ? 'Am schimbat ' . mro_cate( $n, 'client', 'clienți' ) . '.' : 'Nu era nimic de schimbat.', true ); return mro_firme_url();
	} );
	mro_panou_actiune( 'mro_firme_adauga', function () use ( $bun ) {
		$e = sanitize_email( mro_cere( 'email' ) ); $w = $e ? get_user_by( 'email', $e ) : null; $t = $bun( mro_cere( 'tip' ) ); if ( ! $w ) { mro_panou_spune( 'Niciun cont nu are adresa asta. Clientul își face întâi cont, din „Contul meu”.' ); return mro_firme_url(); } if ( ! $t ) { mro_panou_spune( 'Alege și tipul de client.' ); return mro_firme_url(); }
		mro_tip_pune( $w->ID, $t ); delete_user_meta( $w->ID, '_mro_cont_firma_nou' ); mro_panou_spune( "$w->user_email vede de acum prețurile pentru " . mro_tip_nume( $t ) . '. Nu i-am trimis email.', true ); return mro_firme_url();
	} );
}
