<?php
/** Magazin > Profit: luna, sumele ei, produsele fara pret de achizitie, profitul pe produse, fisierul Excel si corectarea preturilor de achizitie din luna. */
defined( 'ABSPATH' ) || exit;
if ( function_exists( 'mro_profit_pagina' ) ) { return; }

function mro_profit_pagina(): void {
	$luni = mro_luni(); $luna = mro_luna_ceruta( $luni ); list( $t, $cu, $fara ) = mro_profit_luna( $luna ); mro_panou_stil( '.mro-p .totaluri{max-width:560px}.mro-p .totaluri td:first-child{white-space:normal}.mro-p select{max-width:none}' ); ?>
<div class="wrap mro-p"><h1 class="wp-heading-inline">Profit</h1><hr class="wp-header-end"><?php mro_panou_mesaj(); mro_luna_formular( 'mro-profit', $luni, $luna ); ?>
	<?php if ( ! $t['comenzi'] && ! $t['retururi'] ) { echo '<div class="cutie"><p>' . esc_html( 'Nicio comandă încasată în ' . mro_luna_nume( $luna ) . '.' ) . '</p></div>'; } else { mro_profit_pagina_sume( $t, $luna ); if ( $fara ) { mro_profit_pagina_fara( $fara, $t['fara'] ); } if ( $cu ) { mro_profit_pagina_produse( $cu ); mro_profit_pagina_acum( $t['acum'], $luna ); } } ?>
</div>
	<?php
}

function mro_profit_pagina_sume( array $t, string $luna ): void {
	$v = $t['vanzari'] + $t['returnat']; $p = $v - $t['cost']; $m = mro_profit_marja( $v, $t['cost'] ); $r = fn( string $e, int $b ) => '<tr><td>' . esc_html( $e ) . '</td><td class="nr">' . esc_html( mro_suma( $b ) ) . '</td></tr>'; ?>
	<div class="cutie"><h2><?php echo esc_html( mro_luna_nume( $luna, true ) ); ?></h2>
		<p><?php echo esc_html( mro_cate( $t['comenzi'], 'comandă încasată', 'comenzi încasate' ) . ( $t['retururi'] ? ' și ' . mro_cate( $t['retururi'], 'retur', 'retururi' ) : '' ) . '. Sumele sunt în ' . mro_moneda() . ( wc_tax_enabled() ? ', fără TVA.' : '.' ) ); ?></p>
		<div class="derulat totaluri"><table class="widefat striped"><tbody><?php echo $r( 'Vânzări, cu reducerile scăzute', $t['vanzari'] ) . ( $t['returnat'] ? $r( 'Bani dați înapoi', $t['returnat'] ) : '' ) . $r( 'Prețul de achiziție al mărfii vândute', -$t['cost'] ); // phpcs:ignore ?></tbody>
			<tfoot><tr><td>Profit<?php echo null === $m ? '' : esc_html( ', ' . number_format( $m, 1, ',', '.' ) . '% din vânzări' ); ?></td><td class="nr<?php echo $p < 0 ? ' rosu' : ''; ?>"><?php echo esc_html( mro_suma( $p ) ); ?></td></tr></tfoot></table></div>
		<p>Nu sunt scăzute transportul plătit curierului, reclamele, comisioanele și salariile.<?php echo esc_html( ( $t['alte'] ? ' Pe lângă produse, clienții au plătit ' . mro_suma( $t['alte'] ) . ' ' . mro_moneda() . ' transport și alte taxe.' : '' ) . ( $t['carduri'] ? ' Ai vândut și carduri cadou de ' . mro_suma( $t['carduri'] ) . ' ' . mro_moneda() . ': intră la vânzări când sunt folosite.' : '' ) ); ?></p>
		<?php mro_panou_forma( 'mro-pf-excel', 'mro_profit_excel', array( 'luna' => $luna ) ); ?><p class="jos"><button class="button button-primary">Descarcă în Excel</button><span>Profitul pe produse și pe comenzi.</span></p></form></div>
	<?php
}

function mro_profit_nume( array $x ): string { return ( $x['id'] ? '<a href="' . esc_url( admin_url( 'post.php?action=edit&post=' . (int) $x['id'] ) ) . '">' . esc_html( $x['nume'] ) . '</a>' : esc_html( $x['nume'] ) ) . ( $x['cod'] ? '<br><span class="sters">' . esc_html( $x['cod'] ) . '</span>' : '' ); }

function mro_profit_pagina_fara( array $l, int $suma ): void {
	$n = count( $l ); ?>
	<div class="cutie"><h2>Fără preț de achiziție</h2><p><?php echo esc_html( ( 1 === $n ? 'Un produs nu are preț de achiziție, deci nu e în profit' : mro_cate( $n, '', 'produse' ) . ' nu au preț de achiziție, deci nu sunt în profit' ) . '. Vânzări: ' . mro_suma( $suma ) . ' ' . mro_moneda() . '.' ); ?></p>
		<p>Prețul se scrie în pagina produsului, lângă cel de vânzare. Pentru mai multe deodată, fă un Excel cu coloanele „Cod” și „Preț de achiziție” și încarcă-l din <a href="<?php echo esc_url( admin_url( 'edit.php?post_type=product&page=product_importer' ) ); ?>">Produse &gt; Importă</a>, cu „Actualizează produsele existente” bifat.</p>
		<div class="derulat"><table class="widefat striped stivuit"><thead><tr><th scope="col">Produs</th><th scope="col" class="nr">Bucăți</th><th scope="col" class="nr">Vânzări</th></tr></thead><tbody><?php foreach ( array_slice( $l, 0, 50 ) as $x ) { echo '<tr><td>' . mro_profit_nume( $x ) . '</td><td class="nr" data-e="Bucăți:">' . (int) $x['bucati'] . '</td><td class="nr" data-e="Vânzări:">' . esc_html( mro_suma( $x['vanzari'] ) ) . '</td></tr>'; } // phpcs:ignore ?></tbody></table></div><?php if ( $n > 50 ) { echo '<p>Primele 50. Toate sunt în fișierul Excel.</p>'; } ?></div>
	<?php
}

function mro_profit_pagina_produse( array $l ): void {
	$n = count( $l ); ?>
	<div class="cutie"><h2>Pe produse</h2><?php if ( $n > 100 ) { echo '<p>Cele mai bune 100 din ' . (int) $n . '. Toate sunt în fișierul Excel.</p>'; } ?>
		<div class="derulat"><table class="widefat striped stivuit"><thead><tr><th scope="col">Produs</th><th scope="col" class="nr">Bucăți</th><th scope="col" class="nr">Vânzări</th><th scope="col" class="nr">Preț de achiziție</th><th scope="col" class="nr">Profit</th><th scope="col" class="nr">Din vânzări</th></tr></thead><tbody>
		<?php foreach ( array_slice( $l, 0, 100 ) as $x ) { $p = $x['vanzari'] - $x['cost']; $m = mro_profit_marja( $x['vanzari'], $x['cost'] ); echo '<tr><td>' . mro_profit_nume( $x ) . '</td><td class="nr" data-e="Bucăți:">' . (int) $x['bucati'] . '</td><td class="nr" data-e="Vânzări:">' . esc_html( mro_suma( $x['vanzari'] ) ) . '</td><td class="nr" data-e="Preț de achiziție:">' . esc_html( mro_suma( $x['cost'] ) ) . '</td><td class="nr' . ( $p < 0 ? ' rosu' : '' ) . '" data-e="Profit:"><strong>' . esc_html( mro_suma( $p ) ) . '</strong></td><td class="nr" data-e="Din vânzări:">' . ( null === $m ? '' : esc_html( number_format( $m, 1, ',', '.' ) . '%' ) ) . '</td></tr>'; } // phpcs:ignore ?>
		</tbody></table></div></div>
	<?php
}

function mro_profit_pagina_acum( int $lipsa, string $luna ): void { ?>
	<div class="cutie"><h2>Ai corectat un preț de achiziție?</h2>
		<p>Fiecare comandă ține minte prețul de achiziție din ziua vânzării, ca lunile trecute să nu se schimbe singure.<?php echo $lipsa ? esc_html( 1 === $lipsa ? ' La o vânzare din luna asta lipsea, așa că e socotit prețul de achiziție de acum.' : ' La ' . mro_cate( $lipsa, '', 'vânzări' ) . ' din luna asta lipsea, așa că e socotit prețul de achiziție de acum.' ) : ''; ?> Dacă l-ai scris greșit sau l-ai completat mai târziu, pune-l pe cel din pagina produsului la toate vânzările din <?php echo esc_html( mro_luna_nume( $luna ) ); ?>.</p>
		<?php mro_panou_forma( 'mro-pf-acum', 'mro_profit_acum', array( 'luna' => $luna ) ); ?><p class="jos"><button class="button">Pune prețurile din produse</button></p></form></div>
	<?php
}

function mro_profit_porneste_pagina(): void {
	add_action( 'admin_menu', fn() => add_submenu_page( 'magazin-ro', 'Profit', 'Profit', 'manage_woocommerce', 'mro-profit', 'mro_profit_pagina' ), 16 );
	mro_panou_actiune( 'mro_profit_excel', function () { $l = mro_luna_ceruta( mro_luni() ); mro_panou_excel( "profit-$l.xlsx", mro_profit_foi( mro_luna_nume( $l, true ), ...mro_profit_luna( $l ) ) ); return ''; } );
	mro_panou_actiune( 'mro_profit_acum', function () {
		$l = mro_luna_ceruta( mro_luni() ); wc_set_time_limit( 300 ); $n = mro_profit_pune_acum( $l );
		mro_panou_spune( $n ? 'Prețul de achiziție din produse e pus la ' . mro_cate( $n, 'vânzare', 'vânzări' ) . ' din ' . mro_luna_nume( $l ) . '.' : 'Vânzările din ' . mro_luna_nume( $l ) . ' aveau deja prețurile de achiziție din produse.', true ); return admin_url( "admin.php?page=mro-profit&luna=$l" );
	} );
}
