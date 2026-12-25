<?php
/** Magazin > Redirecționări: adresele cautate care nu mai exista, locul unde pui adrese vechi, tabelul lor. */
defined( 'ABSPATH' ) || exit;
if ( function_exists( 'mro_redirect_pagina' ) ) { return; }

function mro_redirect_url( string $x = '' ): string { return admin_url( "admin.php?page=mro-redirectionari$x" ); }
function mro_redirect_cai( string $u ): string { return str_replace( mro_adresa_domeniu(), '', $u ); }

function mro_redirect_pagina(): void {
	mro_panou_stil( '.mro-p .lipsa td{vertical-align:top}.mro-p .lipsa input[type=text]{width:100%;min-width:230px}.mro-p .poate{display:flex;flex-wrap:wrap;gap:2px 12px;margin-top:4px}.mro-p code{background:none;padding:0;font-size:13px;overflow-wrap:anywhere}.mro-p .lipsa code,.mro-p .duc code{font-weight:600}.mro-p .derulat td{white-space:normal}.mro-p .derulat td.nr,.mro-p .derulat td.bifa{white-space:nowrap}@media(max-width:782px){.mro-p .lipsa input[type=text]{min-width:0}}' ); ?>
<div class="wrap mro-p"><h1 class="wp-heading-inline">Redirecționări</h1><hr class="wp-header-end">
	<?php mro_panou_mesaj(); $r = get_option( 'mro_redirect_rest' ); if ( is_array( $r ) ) { echo '<div class="notice notice-info"><p>' . esc_html( mro_cate( count( $r[0] ), 'adresă din lista ta se mai pune', 'adrese din lista ta se mai pun' ) ) . ' în fundal.</p></div>'; }
	mro_redirect_pagina_lipsa(); mro_redirect_pagina_adauga(); mro_redirect_pagina_lista(); ?>
</div>
	<?php
}

/** Ce a cautat lumea si nu a gasit, cu cel mult patru propuneri la fiecare. */
function mro_redirect_pagina_lipsa(): void {
	global $wpdb; $t = $wpdb->prefix . 'mro_adrese_lipsa'; $tot = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $t" ); if ( ! $tot ) { return; } $pag = min( max( 1, absint( mro_cere( 'lp' ) ) ), (int) ceil( $tot / 20 ) ); // phpcs:ignore
	$l = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $t ORDER BY vizite DESC, ultima DESC, id LIMIT 20 OFFSET %d", 20 * ( $pag - 1 ) ) ); $noi = mro_adresa_gazda( home_url() ); mro_panou_forma( 'mro-r-lipsa', 'mro_redirect_lipsa' ); // phpcs:ignore ?>
	<div class="cutie"><h2>Adrese căutate care nu mai există</h2><p>Cine intră pe ele vede „Pagina asta nu există”. Scrie unde să ducă fiecare: adresa nouă, codul produsului sau numele lui. Ce lași gol rămâne aici; ce nu contează scoți din listă.</p>
		<div class="derulat"><table class="widefat striped stivuit lipsa"><thead><tr><th scope="col">Adresa veche</th><th scope="col">Căutată</th><th scope="col">Unde să ducă</th><th scope="col"><span class="screen-reader-text">Scoate din listă</span></th></tr></thead><tbody>
		<?php foreach ( $l as $r ) {
			list( $sigur, $poate ) = mro_redirect_propune( $r->adresa, $r->nume ); $pune = fn( $x ) => mro_redirect_cai( mro_adresa_de_la( ...$x ) ); $id = (int) $r->id; $aici = $r->de_la && ( $noi === $r->de_la || str_starts_with( $r->de_la, "$noi/" ) );
			echo '<tr><td><code>' . esc_html( $r->adresa ) . '</code>' . ( $r->nume ? '<br>' . esc_html( $r->nume ) : '' ) . '</td><td>' . ( $r->vizite ? esc_html( 1 === (int) $r->vizite ? 'o dată' : 'de ' . mro_cate( (int) $r->vizite, '', 'ori' ) ) . ', ' . ( 1 === (int) $r->vizite ? 'pe ' : 'ultima dată pe ' ) . esc_html( mro_data_gmt( $r->ultima, 'j M' ) ) : 'Din lista ta' ) . ( $r->de_la ? '<br><span class="' . ( $aici ? 'rosu' : 'sters' ) . '">' . esc_html( $aici ? 'Linkul greșit e chiar în magazin, pe pagina ' . ( substr( $r->de_la, strlen( $noi ) ) ?: '/' ) : "de pe {$r->de_la}" ) . '</span>' : '' ) . '</td>'
				. '<td><input type="text" name="la[' . $id . ']" value="' . esc_attr( $sigur ? $pune( $sigur ) : '' ) . '" aria-label="Unde să ducă ' . esc_attr( $r->adresa ) . '">' . ( $poate ? '<div class="poate"><span class="sters">Poate:</span>' . implode( '', array_map( fn( $x ) => '<button type="button" class="button-link" data-la="' . esc_attr( $pune( $x ) ) . '">' . esc_html( ( 't' === $x[0] ? 'Categoria ' : '' ) . mro_redirect_numele( ...$x ) ) . '</button>', $poate ) ) . '</div>' : '' ) . '</td><td class="bifa"><label><input type="checkbox" name="scoate[' . $id . ']" value="1"> Scoate</label></td></tr>'; // phpcs:ignore
		} ?></tbody></table></div>
		<?php mro_redirect_pagini( $tot, 20, $pag, 'lp' ); ?>
		<p class="jos"><button class="button button-primary">Salvează</button><?php if ( $tot > 20 ) { echo '<button class="button" name="tot" value="1" onclick="return confirm(\'Scoți din listă toate cele ' . (int) $tot . ' adrese? Dacă le mai caută cineva, apar din nou.\')">Golește lista</button>'; } ?></p></div></form>
	<script>document.getElementById('mro-r-lipsa').addEventListener('click',e=>{const b=e.target.closest('[data-la]');if(b){const c=b.closest('td').querySelector('input');c.value=b.dataset.la;c.focus()}})</script>
	<?php
}
function mro_redirect_pagini( int $tot, int $cate, int $pag, string $k ): void { if ( $tot > $cate ) { echo '<div class="tablenav"><div class="tablenav-pages">' . paginate_links( array( 'base' => add_query_arg( $k, '%#%' ), 'format' => '', 'current' => $pag, 'total' => (int) ceil( $tot / $cate ) ) ) . '</div></div>'; } } // phpcs:ignore

function mro_redirect_pagina_adauga(): void {
	mro_panou_forma( 'mro-r-adauga', 'mro_redirect_adauga', array(), true ); ?>
	<div class="cutie"><h2>Adaugă adrese vechi</h2><p>Când muți un magazin, linkurile din Google și de pe alte site-uri duc tot la adresele vechi. Aici spui unde e acum fiecare, iar vizitatorul și Google ajung direct acolo.</p>
		<p class="camp"><label for="mro-r-text">Lipește-le aici, câte una pe rând</label><textarea id="mro-r-text" name="adrese" rows="5" spellcheck="false" placeholder="/cana-rosie.html  CAN-ROS&#10;/cani/  /categorie/cani/&#10;/blog/*  /noutati/*"></textarea><small>Întâi adresa veche, apoi adresa nouă sau codul produsului. Cu * la coadă muți un dosar întreg.</small></p>
		<p class="camp"><label for="mro-r-fis">Sau încarcă un fișier</label><input type="file" id="mro-r-fis" name="fisier" accept=".xlsx,.csv,.txt,.xml,.gz"><small>Merg exportul de produse din magazinul vechi (.xlsx sau .csv, cu adresa și codul), sitemap.xml al lui și lista de pagini din Google Search Console. Dacă sunt doar adresele vechi, caut singur produsul cu același nume, iar pe celelalte ți le arăt aici.</small></p>
		<p class="jos"><button class="button button-primary">Adaugă</button></p></div></form>
	<?php
}

function mro_redirect_pagina_lista(): void {
	global $wpdb; $t = $wpdb->prefix . 'mro_redirect'; $c = mro_cere( 'cauta' ); $w = '' === $c ? '1=1' : $wpdb->prepare( '( veche LIKE %s OR noua LIKE %s )', '%' . $wpdb->esc_like( mb_strtolower( $c ) ) . '%', '%' . $wpdb->esc_like( $c ) . '%' ); $toate = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $t" ); if ( ! $toate ) { return; } // phpcs:ignore
	$tot = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $t WHERE $w" ); $pag = min( max( 1, absint( mro_cere( 'pp' ) ) ), max( 1, (int) ceil( $tot / 50 ) ) ); $l = $wpdb->get_results( "SELECT * FROM $t WHERE $w ORDER BY id DESC LIMIT 50 OFFSET " . ( 50 * ( $pag - 1 ) ) ); // phpcs:ignore ?>
	<div class="cutie"><h2>Adresele vechi</h2>
		<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="jos" style="margin:0"><input type="hidden" name="page" value="mro-redirectionari"><label class="screen-reader-text" for="mro-r-cauta">Caută o adresă</label><input type="search" id="mro-r-cauta" name="cauta" value="<?php echo esc_attr( $c ); ?>" placeholder="Caută o adresă"><button class="button">Caută</button><a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=mro_redirect_csv' ), 'mro_redirect_csv' ) ); ?>">Descarcă lista</a></form>
	<?php if ( ! $l ) { echo '<p>Nicio adresă cu „' . esc_html( $c ) . '”.</p></div>'; return; } mro_panou_forma( 'mro-r-lista', 'mro_redirect_sterge' ); ?>
		<div class="derulat"><table class="widefat striped stivuit duc"><thead><tr><th scope="col">Adresa veche</th><th scope="col">Duce la</th><th scope="col" class="nr">Folosită</th><th scope="col"><span class="screen-reader-text">Șterge</span></th></tr></thead><tbody>
		<?php foreach ( $l as $r ) { $u = $r->stea ? mro_redirect_tinta( $r, '…' ) : mro_redirect_tinta( $r ); echo '<tr><td><code>' . esc_html( $r->veche ) . '</code></td><td data-e="Duce la">' . ( $u ? ( $r->fel ? '<a href="' . esc_url( $u ) . '">' . esc_html( mro_redirect_numele( $r->fel, (int) $r->obiect ) ) . '</a>' : '<code style="font-weight:400">' . esc_html( $r->noua ) . '</code>' ) : '<span class="rosu">Nu mai e în magazin. Adaugă din nou adresa, cu altă destinație.</span>' ) . '</td><td class="nr" data-e="Folosită">' . ( $r->vizite ? esc_html( 1 === (int) $r->vizite ? 'o dată' : 'de ' . mro_cate( (int) $r->vizite, '', 'ori' ) ) : 'niciodată' ) . '</td><td class="bifa"><label><input type="checkbox" name="sterge[' . (int) $r->id . ']" value="1"> Șterge</label></td></tr>'; } // phpcs:ignore ?></tbody></table></div>
		<?php mro_redirect_pagini( $tot, 50, $pag, 'pp' ); ?><p class="jos"><button class="button">Șterge cele bifate</button></p></form></div>
	<?php
}

function mro_redirect_porneste_pagina(): void {
	add_action( 'admin_menu', fn() => add_submenu_page( 'magazin-ro', 'Redirecționări', 'Redirecționări', 'manage_woocommerce', 'mro-redirectionari', 'mro_redirect_pagina' ), 15 );
	$jurnal = function ( string $t ) { if ( function_exists( 'mro_jurnal' ) ) { mro_jurnal( 'setare', 0, "Redirecționări: $t" ); } };
	mro_panou_actiune( 'mro_redirect_adauga', function () use ( $jurnal ) {
		list( $t, $e ) = mro_panou_fisier( 'fisier' ); $text = (string) wp_unslash( $_POST['adrese'] ?? '' ); if ( $e ) { mro_panou_spune( $e ); return mro_redirect_url(); } if ( ! $t && '' === trim( $text ) ) { mro_panou_spune( 'Lipește câteva adrese sau alege un fișier.' ); return mro_redirect_url(); } // phpcs:ignore
		wc_set_time_limit( 120 ); $f = array();
		try { $r = '' !== trim( $text ) ? mro_redirect_text( $text ) : array(); $l = $r ? mro_redirect_perechi( $r ) : array(); if ( $t ) { $l = array_merge( $l, mro_redirect_perechi( mro_redirect_sitemap( $t ) ?? mro_foaie_randuri( $t ) ) ); } } catch ( MRO_Fisier_Gresit $x ) { $e = $x->getMessage(); } if ( $t ) { wp_delete_file( $t ); } if ( $e ) { mro_panou_spune( $e ); return mro_redirect_url(); }
		mro_redirect_pune_lista( $l, $f, 20 ); if ( $l ) { update_option( 'mro_redirect_rest', array( $l, $f ), false ); as_schedule_single_action( time(), 'mro_redirect_continua', array(), 'magazin-ro' ); }
		if ( $f['nou'] + $f['schimbat'] ) { $jurnal( mro_cate( $f['nou'] + $f['schimbat'], 'adresă pusă', 'adrese puse' ) ); } mro_panou_spune( mro_redirect_pe_scurt( $f, count( $l ) ), ! $f['gresite'] && ! $f['negasite'] ); return mro_redirect_url();
	} );
	mro_panou_actiune( 'mro_redirect_lipsa', function () use ( $jurnal ) {
		global $wpdb; $t = $wpdb->prefix . 'mro_adrese_lipsa'; if ( mro_cere( 'tot' ) ) { $wpdb->query( "DELETE FROM $t" ); mro_panou_spune( 'Lista e goală.', true ); return mro_redirect_url(); } $n = 0; $rau = array(); $scoate = array_map( 'absint', array_keys( (array) ( $_POST['scoate'] ?? array() ) ) ); // phpcs:ignore
		foreach ( (array) wp_unslash( $_POST['la'] ?? array() ) as $i => $la ) { // phpcs:ignore
			$la = trim( sanitize_text_field( (string) $la ) ); $r = '' === $la || in_array( (int) $i, $scoate, true ) ? null : $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $t WHERE id=%d", $i ) ); if ( ! $r ) { continue; } // phpcs:ignore
			$x = mro_redirect_la( $la ); $e = $x ? mro_redirect_pune( $r->adresa, $x ) : "!„{$la}” nu e în magazin. Scrie adresa nouă, codul produsului sau numele lui întreg."; if ( str_starts_with( $e, '!' ) ) { $rau[] = substr( $e, 1 ); } else { ++$n; }
		}
		foreach ( $scoate as $i ) { $wpdb->delete( $t, array( 'id' => $i ) ); } mro_redirect_chei(); if ( $n ) { $jurnal( mro_cate( $n, 'adresă pusă', 'adrese puse' ) ); }
		mro_panou_spune( implode( ' ', array_merge( array_filter( array( $n ? ( 1 === $n ? 'Adresa duce acum unde ai ales.' : 'Cele ' . mro_cate( $n, '', 'adrese' ) . ' duc acum unde ai ales.' ) : '' ) ), $rau ) ) ?: ( $scoate ? 'Le-am scos din listă.' : 'Nu ai ales nicio destinație.' ), ! $rau && ( $n || $scoate ) ); return mro_redirect_url();
	} );
	mro_panou_actiune( 'mro_redirect_sterge', function () use ( $jurnal ) {
		global $wpdb; $n = 0; foreach ( array_keys( (array) ( $_POST['sterge'] ?? array() ) ) as $i ) { $n += (int) $wpdb->delete( $wpdb->prefix . 'mro_redirect', array( 'id' => absint( $i ) ) ); } mro_redirect_chei(); // phpcs:ignore
		if ( $n ) { $jurnal( mro_cate( $n, 'adresă ștearsă', 'adrese șterse' ) ); } mro_panou_spune( $n ? ( 1 === $n ? 'Am șters adresa.' : 'Am șters ' . mro_cate( $n, '', 'adrese' ) . '.' ) : 'Bifează întâi ce vrei să ștergi.', (bool) $n ); return mro_redirect_url();
	} );
	add_action( 'admin_post_mro_redirect_csv', function () {
		check_admin_referer( 'mro_redirect_csv' ); if ( ! current_user_can( 'manage_woocommerce' ) ) { wp_die( 'Nu ai acces.', '', array( 'response' => 403 ) ); } global $wpdb; nocache_headers(); header( 'Content-Type: text/csv; charset=utf-8' ); header( 'Content-Disposition: attachment; filename="redirectionari-' . wp_date( 'Y-m-d' ) . '.csv"' );
		$o = fopen( 'php://output', 'w' ); fwrite( $o, "\xEF\xBB\xBF" ); fputcsv( $o, array( 'Adresa veche', 'Adresa nouă', 'Folosită' ), ',', '"', '' ); foreach ( $wpdb->get_results( "SELECT * FROM {$wpdb->prefix}mro_redirect ORDER BY id" ) as $r ) { fputcsv( $o, array( $r->veche, $r->fel ? mro_redirect_cai( mro_redirect_tinta( $r ) ) : $r->noua, $r->vizite ), ',', '"', '' ); } exit; // phpcs:ignore
	} );
}
