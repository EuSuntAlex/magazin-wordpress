<?php
/** Magazin > Traduceri: cat e tradus, lista textelor cu un camp langa fiecare, drumul prin Excel, plus caseta din produs si din pagina. */
defined( 'ABSPATH' ) || exit;
if ( function_exists( 'mro_limbi_pagina' ) ) { return; }

function mro_limbi_url( array $x = array() ): string { return add_query_arg( array( 'page' => 'mro-traduceri' ) + array_filter( $x, fn( $v ) => '' !== (string) $v ), admin_url( 'admin.php' ) ); }
/** Limba aleasa in pagina: cea ceruta, altfel prima pornita. */
function mro_limbi_aleasa(): string { $l = mro_cere( 'limba' ); return isset( mro_limbi_active()[ $l ] ) ? $l : (string) array_key_first( mro_limbi_active() ); }
/** WordPress si WooCommerce au textele lor in limba asta? Engleza e limba lor de baza. */
function mro_limbi_are_wp( string $l ): bool { $c = mro_limbi_locale( $l ); return 'en_US' === $c || ( in_array( $c, get_available_languages(), true ) && (bool) glob( WP_LANG_DIR . "/plugins/woocommerce-$c.*" ) ); }

function mro_limbi_pagina(): void {
	mro_limbi_inventar(); $l = mro_limbi_aleasa(); $n = mb_strtolower( mro_limbi_toate()[ $l ][1] ); $s = mro_limbi_socoteala( $l ); $tot = array_sum( array_column( $s, 0 ) ); $gata = array_sum( array_column( $s, 1 ) );
	$f = array( 'fel' => isset( $s[ mro_cere( 'fel' ) ] ) ? mro_cere( 'fel' ) : '', 'obiect' => absint( mro_cere( 'obiect' ) ), 'cauta' => mro_cere( 'cauta' ), 'toate' => (int) (bool) mro_cere( 'toate' ) );
	mro_panou_stil( '.mro-p .bara{height:8px;background:#dcdcde;border-radius:8px;overflow:hidden;min-width:90px}.mro-p .bara i{display:block;height:100%;background:#1a7f37}.mro-p .feluri{border:0;max-width:640px}.mro-p .feluri td{vertical-align:middle;padding:7px 10px 7px 0}.mro-p .feluri .nr{white-space:nowrap}.mro-p .texte td{vertical-align:top;width:50%;white-space:pre-line}.mro-p .texte textarea{width:100%;resize:vertical}.mro-p .texte small{display:block;color:#50575e;margin-bottom:3px}@media(max-width:782px){.mro-p .texte td{width:auto}}' ); ?>
<div class="wrap mro-p"><h1 class="wp-heading-inline">Traduceri</h1><hr class="wp-header-end">
	<?php mro_panou_mesaj();
	if ( count( mro_limbi_active() ) > 1 ) { echo '<nav class="nav-tab-wrapper" aria-label="Limba">'; foreach ( mro_limbi_active() as $k => $x ) { echo '<a class="nav-tab' . ( $k === $l ? ' nav-tab-active" aria-current="page' : '' ) . '" href="' . esc_url( mro_limbi_url( array( 'limba' => $k ) ) ) . '">' . esc_html( $x[1] ) . '</a>'; } echo '</nav>'; }
	if ( ! mro_limbi_are_wp( $l ) ) { mro_panou_forma( 'mro-t-wp', 'mro_limbi_wp', array( 'limba' => $l ) ); echo '<div class="notice notice-warning inline"><p>WordPress și WooCommerce nu au încă textele lor în ' . esc_html( $n ) . ', deci o parte din coș și din contul clientului ar apărea în engleză. <button class="button">Descarcă-le</button></p></div></form>'; } ?>
	<div class="cutie"><h2><?php echo esc_html( $gata === $tot ? 'Totul e tradus în ' . $n : "Traduse în $n: $gata din " . mro_cate( $tot, 'text', 'texte' ) ); ?></h2>
		<p>Ce nu e tradus apare în română, deci nimic nu lipsește din pagină. Când schimbi un text în română, traducerea lui veche nu mai apare și îl găsești din nou aici.</p>
		<table class="feluri"><tbody><?php foreach ( $s as $k => list( $a, $b ) ) { echo '<tr><td>' . esc_html( mro_limbi_feluri()[ $k ] ) . '</td><td class="nr">' . (int) $b . ' din ' . (int) $a . '</td><td><div class="bara" aria-hidden="true"><i style="width:' . (int) floor( 100 * $b / $a ) . '%"></i></div></td><td>' . ( $b < $a ? '<a href="' . esc_url( mro_limbi_url( array( 'limba' => $l, 'fel' => $k ) ) ) . '#mro-t-lista">Traduce</a>' : 'Gata' ) . '</td></tr>'; } ?></tbody></table></div>
	<div class="cutie"><h2>În Excel</h2><p>Descarci tabelul, completezi coloana „<?php echo esc_html( mro_limbi_toate()[ $l ][1] ); ?>” și îl încarci înapoi. Îl poți trimite și unui traducător. Semnele ca &lt;1&gt; și {1} rămân în traducere: țin locul linkurilor, al numerelor și al numelor.</p>
		<?php $d = fn( $t ) => esc_url( wp_nonce_url( admin_url( "admin-post.php?action=mro_limbi_excel&limba=$l&toate=$t" ), 'mro_limbi_excel' ) ); ?>
		<p class="jos"><a class="button" href="<?php echo $d( 0 ); // phpcs:ignore ?>">Descarcă ce nu e tradus</a><a class="button" href="<?php echo $d( 1 ); // phpcs:ignore ?>">Descarcă tot</a></p>
		<?php mro_panou_forma( 'mro-t-fisier', 'mro_limbi_incarca', array( 'limba' => $l ), true ); ?><p class="camp"><label for="mro-t-f">Fișierul completat</label><input type="file" id="mro-t-f" name="fisier" accept=".xlsx,.csv" required></p><p class="jos"><button class="button button-primary">Încarcă traducerile</button></p></form></div>
	<?php mro_limbi_pagina_lista( $l, $f ); ?>
</div>
	<?php
}

function mro_limbi_pagina_lista( string $l, array $f ): void {
	$pag = max( 1, absint( mro_cere( 'pag' ) ) ); list( $tot, $x ) = mro_limbi_lista( $l, $f, 50, 50 * ( $pag - 1 ) ); if ( ! $x && $pag > 1 ) { $pag = 1; list( $tot, $x ) = mro_limbi_lista( $l, $f, 50 ); } $limba = mro_limbi_toate()[ $l ][1]; ?>
	<div class="cutie" id="mro-t-lista"><h2><?php echo esc_html( $f['obiect'] ? 'Textele din „' . get_the_title( $f['obiect'] ) . '”' : ( $f['toate'] ? 'Toate textele' : 'De tradus' ) ); ?></h2>
		<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>#mro-t-lista" class="jos" style="margin:0 0 12px"><input type="hidden" name="page" value="mro-traduceri"><input type="hidden" name="limba" value="<?php echo esc_attr( $l ); ?>"><?php if ( $f['obiect'] ) { echo '<input type="hidden" name="obiect" value="' . (int) $f['obiect'] . '">'; } ?>
			<label class="screen-reader-text" for="mro-t-fel">Ce fel de texte</label><select id="mro-t-fel" name="fel"><option value="">Toate felurile</option><?php foreach ( mro_limbi_feluri() as $k => $n ) { echo '<option value="' . esc_attr( $k ) . '"' . selected( $f['fel'], $k, false ) . '>' . esc_html( $n ) . '</option>'; } ?></select>
			<label class="screen-reader-text" for="mro-t-cauta">Caută un text</label><input type="search" id="mro-t-cauta" name="cauta" value="<?php echo esc_attr( $f['cauta'] ); ?>" placeholder="Caută un text"><label><input type="checkbox" name="toate" value="1"<?php checked( $f['toate'] ); ?>> Arată și ce e tradus</label><button class="button">Arată</button></form>
	<?php if ( ! $x ) { echo '<p>' . ( '' !== $f['cauta'] ? 'Niciun text cu „' . esc_html( $f['cauta'] ) . '”.' : 'Nu mai e nimic de tradus aici.' ) . '</p></div>'; return; } // phpcs:ignore
	mro_panou_forma( 'mro-t-texte', 'mro_limbi_salveaza', array( 'limba' => $l, 'inapoi' => http_build_query( array_filter( $f ) + array( 'pag' => $pag ) ) ) ); ?>
		<table class="widefat striped stivuit texte"><thead><tr><th scope="col">Română</th><th scope="col"><?php echo esc_html( $limba ); ?></th></tr></thead><tbody>
		<?php foreach ( $x as $i => $r ) {
			$v = $r->tradus ?? ( mro_limbi_gaseste( $r->sursa, $l ) ?? '' ); $v = null === $r->tradus && 'sablon' !== $r->fel && ! $f['toate'] ? '' : $v; $id = "mro-t-$i"; $lung = max( 1, min( 12, (int) ceil( mb_strlen( $r->sursa ) / 60 ) ) );
			$loc = esc_html( $r->unde ) . ( $r->cate > 1 ? ' și încă ' . ( (int) $r->cate - 1 ) : '' ); $e = in_array( $r->fel, array( 'produs', 'pagina' ), true ) ? get_edit_post_link( (int) $r->obiect ) : '';
			echo '<tr><td><small>' . ( $e ? '<a href="' . esc_url( $e ) . '">' . $loc . '</a>' : $loc ) . '</small><label for="' . esc_attr( $id ) . '">' . esc_html( $r->sursa ) . '</label></td><td><textarea id="' . esc_attr( $id ) . '" name="t[' . (int) $i . ']" rows="' . (int) $lung . '" lang="' . esc_attr( $l ) . '">' . esc_textarea( $v ) . '</textarea><input type="hidden" name="s[' . (int) $i . ']" value="' . esc_attr( $r->sursa ) . '"><input type="hidden" name="v[' . (int) $i . ']" value="' . esc_attr( md5( $v ) ) . '"></td></tr>'; // phpcs:ignore
		} ?></tbody></table>
		<?php if ( $tot > 50 ) { echo '<div class="tablenav"><div class="tablenav-pages">' . paginate_links( array( 'base' => add_query_arg( 'pag', '%#%', mro_limbi_url( array( 'limba' => $l ) + array_filter( $f ) ) ) . '#mro-t-lista', 'format' => '', 'current' => $pag, 'total' => (int) ceil( $tot / 50 ) ) ) . '</div></div>'; } // phpcs:ignore ?>
		<p class="jos"><button class="button button-primary">Salvează</button></p></form></div>
	<?php
}

/** Ce a iesit dintr-o salvare, spus omului. */
function mro_limbi_spune( string $l, array $r, int $straine = 0 ): void {
	$n = mb_strtolower( mro_limbi_toate()[ $l ][1] ); $t = $r[0] ? 'Am salvat ' . mro_cate( $r[0], 'traducere', 'traduceri' ) . " în $n." : 'Nu era nimic nou de salvat.'; if ( $straine ) { $t .= ' ' . ( 1 === $straine ? 'Un text nu mai e în magazin, deci l-am lăsat deoparte.' : mro_cate( $straine, '', 'texte' ) . ' nu mai sunt în magazin, deci le-am lăsat deoparte.' ); }
	foreach ( array_slice( $r[1], 0, 5 ) as $x ) { $t .= "\nTraducerea pentru „" . wp_html_excerpt( str_replace( '<', '‹', $x[0] ), 80, '…' ) . '” nu are aceleași semne ca originalul: ' . implode( ' ', $x[1] ) . '. N-am salvat-o.'; } if ( count( $r[1] ) > 5 ) { $t .= "\nȘi încă " . ( count( $r[1] ) - 5 ) . ' la fel.'; }
	mro_panou_spune( $t, ! $r[1] ); if ( $r[0] && function_exists( 'mro_jurnal' ) ) { mro_jurnal( 'setare', 0, 'Traduceri: ' . mro_cate( $r[0], 'text', 'texte' ) . " în $n" ); }
}

/** Caseta din produs, din pagina si din articol. */
function mro_limbi_caseta( WP_Post $x ): void {
	mro_limbi_umple( 30 ); foreach ( mro_limbi_active() as $l => $n ) { list( $lipsa ) = mro_limbi_lista( $l, array( 'fel' => mro_limbi_tipuri()[ $x->post_type ], 'obiect' => $x->ID ), 1 ); echo '<p>' . esc_html( $n[1] ) . ': ' . ( 'publish' !== $x->post_status ? 'se traduce după ce publici.' : ( $lipsa ? esc_html( mro_cate( $lipsa, 'text de tradus', 'texte de tradus' ) ) . '. <a href="' . esc_url( mro_limbi_url( array( 'limba' => $l, 'obiect' => $x->ID, 'fel' => mro_limbi_tipuri()[ $x->post_type ] ) ) ) . '#mro-t-lista">Traduce</a>' : 'tradus. <a href="' . esc_url( mro_limbi_url( array( 'limba' => $l, 'obiect' => $x->ID, 'fel' => mro_limbi_tipuri()[ $x->post_type ], 'toate' => 1 ) ) ) . '#mro-t-lista">Vezi</a>' ) ) . '</p>'; } // phpcs:ignore
}

/** Randul din Magazin > Verificare. O traducere lipsa nu opreste lansarea unei limbi bune, dar se spune cat a ramas. */
function mro_limbi_verifica( array $r ): array {
	foreach ( mro_limbi_active() as $l => $x ) {
		$n = mb_strtolower( $x[1] ); $s = mro_limbi_socoteala( $l ); $e = array(); $ram = array(); foreach ( $s as $k => list( $a, $b ) ) { if ( $a > $b ) { $ram[] = mb_strtolower( mro_limbi_feluri()[ $k ] ) . ': ' . ( $a - $b ); } }
		if ( ! $s ) { $e[] = 'Textele nu au fost strânse încă. Deschide Magazin > Traduceri.'; } elseif ( $ram ) { $e[] = 'Mai sunt texte netraduse, care apar în română (' . implode( ', ', $ram ) . ').'; } if ( ! mro_limbi_are_wp( $l ) ) { $e[] = "WordPress și WooCommerce nu au încă textele lor în $n."; }
		$r[] = mro_rand( "Magazinul în $n", $e, 'Totul e tradus.', 'lansare', 'admin.php?page=mro-traduceri&limba=' . $l );
	} return $r;
}

function mro_limbi_porneste_panoul(): void {
	add_filter( 'mro_verificare', 'mro_limbi_verifica' );
	add_action( 'admin_menu', fn() => add_submenu_page( 'magazin-ro', 'Traduceri', 'Traduceri', 'manage_woocommerce', 'mro-traduceri', 'mro_limbi_pagina' ), 15 );
	add_action( 'add_meta_boxes', function ( $t ) { if ( isset( mro_limbi_tipuri()[ $t ] ) && current_user_can( 'manage_woocommerce' ) ) { add_meta_box( 'mro-limbi', 'Traduceri', 'mro_limbi_caseta', $t, 'side' ); } } );
	mro_panou_actiune( 'mro_limbi_salveaza', function () {
		$l = mro_limbi_aleasa(); $c = fn( $k ) => array_map( 'strval', array_filter( (array) wp_unslash( $_POST[ $k ] ?? array() ), 'is_scalar' ) ); $t = $c( 't' ); $s = $c( 's' ); $v = $c( 'v' ); $r = array(); // phpcs:ignore
		foreach ( $t as $i => $x ) { $x = str_replace( "\r\n", "\n", $x ); if ( isset( $s[ $i ] ) && md5( trim( $x ) ) !== ( $v[ $i ] ?? '' ) ) { $r[ $s[ $i ] ] = $x; } } mro_limbi_spune( $l, mro_limbi_scrie( $l, $r ) ); parse_str( mro_cere( 'inapoi' ), $f ); return mro_limbi_url( array( 'limba' => $l ) + array_intersect_key( $f, array_flip( array( 'fel', 'obiect', 'cauta', 'toate', 'pag' ) ) ) ) . '#mro-t-lista';
	} );
	mro_panou_actiune( 'mro_limbi_excel', function () { mro_limbi_inventar( 20 ); $l = mro_limbi_aleasa(); mro_panou_excel( 'traduceri-' . sanitize_title( mro_limbi_toate()[ $l ][1] ) . '-' . wp_date( 'Y-m-d' ) . '.xlsx', mro_limbi_foi( $l, (bool) mro_cere( 'toate' ) ) ); return ''; } );
	mro_panou_actiune( 'mro_limbi_incarca', function () {
		global $wpdb; $l = mro_limbi_aleasa(); $inapoi = mro_limbi_url( array( 'limba' => $l ) ); list( $f, $e ) = mro_panou_fisier( 'fisier' ); if ( ! $f ) { mro_panou_spune( $e ?: 'Alege întâi fișierul.' ); return $inapoi; }
		try { $x = mro_limbi_citeste( $f ); } catch ( MRO_Fisier_Gresit $y ) { mro_panou_spune( $y->getMessage() ); return $inapoi; } finally { wp_delete_file( $f ); } mro_limbi_inventar( 20 );
		foreach ( $x as $k => $t ) {
			if ( ! isset( mro_limbi_active()[ $k ] ) ) { continue; } $am = array(); foreach ( $t as $s => $v ) { $am[ md5( mro_limbi_cheie( (string) $s ) ) ] = (string) $s; }
			$are = array(); foreach ( array_chunk( array_keys( $am ), 500 ) as $y ) { $are += array_flip( $wpdb->get_col( "SELECT DISTINCT amprenta FROM {$wpdb->prefix}mro_texte WHERE amprenta IN ('" . implode( "','", $y ) . "')" ) ); } $bune = array_intersect_key( $am, $are ); // phpcs:ignore
			// Ce era deja la fel nu se scrie din nou, ca traducerile venite cu sablonul sa ramana ale lui si sa se schimbe odata cu el.
			$noi = array(); foreach ( $bune as $s ) { if ( trim( (string) $t[ $s ] ) !== mro_limbi_gaseste( $s, $k ) ) { $noi[ $s ] = $t[ $s ]; } } mro_limbi_spune( $k, mro_limbi_scrie( $k, $noi ), count( $am ) - count( $bune ) );
		}
		return $inapoi;
	} );
	mro_panou_actiune( 'mro_limbi_wp', function () {
		$l = mro_limbi_aleasa(); $c = mro_limbi_locale( $l ); foreach ( array( 'file', 'misc', 'translation-install', 'class-wp-upgrader', 'plugin', 'update' ) as $f ) { require_once ABSPATH . "wp-admin/includes/$f.php"; } $da = wp_can_install_language_pack() && wp_download_language_pack( $c );
		if ( $da ) { delete_site_transient( 'update_plugins' ); wp_update_plugins(); $x = array_filter( wp_get_translation_updates(), fn( $y ) => $c === $y->language ); if ( $x ) { ( new Language_Pack_Upgrader( new Automatic_Upgrader_Skin() ) )->bulk_upgrade( $x ); } }
		mro_panou_spune( mro_limbi_are_wp( $l ) ? 'Gata, WordPress și WooCommerce au textele în ' . mb_strtolower( mro_limbi_toate()[ $l ][1] ) . '.' : 'Nu am putut descărca textele de pe wordpress.org. Mai încearcă peste câteva minute; dacă tot nu merge, găzduirea nu lasă site-ul să scrie fișiere.', mro_limbi_are_wp( $l ) ); return mro_limbi_url( array( 'limba' => $l ) );
	}, 'install_languages' );
}
