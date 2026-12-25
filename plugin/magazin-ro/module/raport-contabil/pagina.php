<?php
/** Magazin > Raport contabil: luna, totalurile pe cote si pe metode de plata, ce e de verificat, comenzile, fisierul Excel. */
defined( 'ABSPATH' ) || exit;
if ( function_exists( 'mro_contabil_pagina' ) ) { return; }

/** Ce s-a ales sus in pagina: luna, dupa ce data si lista lunilor. */
function mro_contabil_ales(): array { $luni = mro_luni(); $d = mro_cere( 'dupa' ) ?: (string) mro_set( 'raport-contabil', 'dupa' ); return array( mro_luna_ceruta( $luni ), 'incasare' !== $d && mro_contabil_cu_facturi() ? 'factura' : 'incasare', $luni ); }

function mro_contabil_pagina(): void {
	list( $luna, $dupa, $luni ) = mro_contabil_ales(); list( $randuri, $fara, $stramb ) = mro_contabil_luna( $luna, $dupa ); $nume = mro_luna_nume( $luna ); $cu = mro_contabil_cu_facturi();
	mro_panou_stil( '.mro-p .totaluri{max-width:900px}.mro-p select{max-width:none}' ); ?>
<div class="wrap mro-p"><h1 class="wp-heading-inline">Raport contabil</h1><hr class="wp-header-end"><?php mro_panou_mesaj(); ?>
	<?php mro_luna_formular( 'mro-raport-contabil', $luni, $luna, $cu ? '<label>După <select name="dupa"><option value="factura"' . selected( 'factura', $dupa, false ) . '>data facturii</option><option value="incasare"' . selected( 'incasare', $dupa, false ) . '>data încasării</option></select></label>' : '' ); ?>
	<?php if ( ! $randuri ) { echo '<div class="cutie"><p>' . esc_html( 'factura' === $dupa ? "Nicio factură din $nume." : "Nicio comandă încasată în $nume." ) . '</p></div>'; } else { mro_contabil_pagina_sume( $randuri, $nume, $luna, $dupa ); } mro_contabil_pagina_verifica( $fara, $stramb ); if ( $randuri ) { mro_contabil_pagina_comenzi( $randuri ); } ?>
</div>
	<?php
}

function mro_contabil_pagina_sume( array $randuri, string $nume, string $luna, string $dupa ): void {
	list( $cote, $plati ) = mro_contabil_totaluri( $randuri ); $n = array_sum( array_column( $plati, 0 ) ); $r = count( $randuri ) - $n; $lei = 'mro_suma'; $cu_tva = (bool) array_filter( array_keys( $cote ) ); $celula = fn( string $e, int $b, bool $gol = false ) => '<td class="nr" data-e="' . esc_attr( $e ) . '">' . ( $b || ! $gol ? esc_html( $lei( $b ) ) : '' ) . '</td>'; ?>
	<div class="cutie"><h2><?php echo esc_html( mro_luna_nume( $luna, true ) ); ?></h2>
		<p><?php echo esc_html( ( 'factura' === $dupa ? mro_cate( $n, 'factură', 'facturi' ) . ( $r ? ' și ' . mro_cate( $r, 'storno', 'stornouri' ) : '' ) : mro_cate( $n, 'comandă încasată', 'comenzi încasate' ) . ( $r ? ' și ' . mro_cate( $r, 'retur', 'retururi' ) : '' ) ) . '. Sumele sunt în ' . mro_moneda() . '.' ); ?></p>
		<?php if ( $cu_tva ) : ?><div class="derulat totaluri"><table class="widefat striped stivuit"><thead><tr><th scope="col">TVA</th><th scope="col" class="nr">Vânzări, fără TVA</th><th scope="col" class="nr">TVA vânzări</th><th scope="col" class="nr">Retururi, fără TVA</th><th scope="col" class="nr">TVA retururi</th><th scope="col" class="nr">TVA, după retururi</th></tr></thead><tbody>
			<?php foreach ( $cote as $c => $x ) { echo '<tr><td><strong>' . esc_html( mro_contabil_nume( $c ) ) . '</strong></td>' . $celula( 'Vânzări, fără TVA:', $x[0] ) . $celula( 'TVA vânzări:', $x[1] ) . $celula( 'Retururi, fără TVA:', $x[2], true ) . $celula( 'TVA retururi:', $x[3], true ) . $celula( 'TVA, după retururi:', $x[1] + $x[3] ) . '</tr>'; } $x = mro_contabil_total( $cote ); // phpcs:ignore ?>
			</tbody><tfoot><tr><td>Total</td><?php echo $celula( 'Vânzări, fără TVA:', $x[0] ) . $celula( 'TVA vânzări:', $x[1] ) . $celula( 'Retururi, fără TVA:', $x[2], true ) . $celula( 'TVA retururi:', $x[3], true ) . $celula( 'TVA, după retururi:', $x[1] + $x[3] ); // phpcs:ignore ?></tr></tfoot></table></div><?php endif; ?>
		<div class="derulat totaluri"><table class="widefat striped stivuit"><thead><tr><th scope="col">Plata</th><th scope="col" class="nr">Comenzi</th><th scope="col" class="nr">Vândut</th><th scope="col" class="nr">Dat înapoi</th><th scope="col" class="nr">Rămâne</th></tr></thead><tbody>
			<?php $t = array( 0, 0, 0 ); foreach ( $plati as $k => $x ) { foreach ( $x as $i => $v ) { $t[ $i ] += $v; } echo '<tr><td><strong>' . esc_html( $k ) . '</strong></td><td class="nr" data-e="Comenzi:">' . (int) $x[0] . '</td>' . $celula( 'Vândut:', $x[1] ) . $celula( 'Dat înapoi:', $x[2], true ) . $celula( 'Rămâne:', $x[1] + $x[2] ) . '</tr>'; } // phpcs:ignore ?>
			</tbody><tfoot><tr><td>Total</td><td class="nr" data-e="Comenzi:"><?php echo (int) $t[0]; ?></td><?php echo $celula( 'Vândut:', $t[1] ) . $celula( 'Dat înapoi:', $t[2], true ) . $celula( 'Rămâne:', $t[1] + $t[2] ); // phpcs:ignore ?></tr></tfoot></table></div>
		<?php mro_panou_forma( 'mro-rc-excel', 'mro_raport_excel', array( 'luna' => $luna, 'dupa' => $dupa ) ); ?><p class="jos"><button class="button button-primary">Descarcă pentru contabil</button><span>Un fișier Excel cu fiecare comandă și fiecare retur.</span></p></form></div>
	<?php
}

/** Ce ar intreba contabilul: comenzi incasate fara factura, comenzi cu TVA-ul stricat. */
function mro_contabil_pagina_verifica( array $fara, array $stramb ): void {
	$l = fn( array $x ) => implode( ', ', array_map( fn( $id, $nr ) => '<a href="' . esc_url( admin_url( 'admin.php?page=wc-orders&action=edit&id=' . (int) $id ) ) . '">#' . esc_html( $nr ) . '</a>', array_keys( array_slice( $x, 0, 40, true ) ), array_slice( $x, 0, 40, true ) ) ) . ( count( $x ) > 40 ? ' și altele; toate sunt în fișierul Excel' : '' ); if ( ! $fara && ! $stramb ) { return; }
	echo '<div class="cutie"><h2>De verificat</h2>' . ( $fara ? '<p>' . esc_html( mro_cate( count( $fara ), 'comandă încasată în luna asta e fără factură', 'comenzi încasate în luna asta sunt fără factură' ) ) . ': ' . $l( $fara ) . '.</p>' : '' ) . ( $stramb ? '<p>' . esc_html( 1 === count( $stramb ) ? 'La o comandă, TVA-ul nu se potrivește cu suma' : 'La ' . mro_cate( count( $stramb ), '', 'comenzi' ) . ', TVA-ul nu se potrivește cu suma' ) . ': ' . $l( $stramb ) . '. De obicei, totalul a fost schimbat de mână.</p>' : '' ) . '</div>'; // phpcs:ignore
}

function mro_contabil_pagina_comenzi( array $randuri ): void {
	$cu = (bool) array_filter( array_column( $randuri, 'factura' ) ); $tva = (bool) array_filter( array_column( $randuri, 'tva' ) ); $n = count( $randuri ); ?>
	<div class="cutie"><h2>Comenzile</h2><?php if ( $n > 100 ) { echo '<p>Primele 100 din ' . (int) $n . '. Toate sunt în fișierul Excel.</p>'; } ?>
		<div class="derulat"><table class="widefat striped stivuit"><thead><tr><th scope="col">Data</th><th scope="col">Comanda</th><?php echo $cu ? '<th scope="col">Factura</th>' : ''; ?><th scope="col">Client</th><th scope="col">Plata</th><?php echo $tva ? '<th scope="col" class="nr">TVA</th>' : ''; ?><th scope="col" class="nr">Total</th></tr></thead><tbody>
		<?php foreach ( array_slice( $randuri, 0, 100 ) as $r ) {
			$minus = in_array( $r['fel'], array( 'Retur', 'Storno' ), true ); echo '<tr><td>' . esc_html( wp_date( 'j M', strtotime( $r['zi'] . ' 12:00' ) ) ) . '</td><td><a href="' . esc_url( admin_url( 'admin.php?page=wc-orders&action=edit&id=' . (int) $r['id'] ) ) . '">#' . esc_html( $r['nr'] ) . '</a>' . ( $minus ? ' <span class="rosu">' . esc_html( mb_strtolower( $r['fel'] ) ) . '</span>' : '' ) . '</td>' . ( $cu ? '<td data-e="Factura:">' . esc_html( $r['factura'] ) . '</td>' : '' ) . '<td>' . esc_html( $r['client'] ) . ( $r['cui'] ? '<br><span class="sters">' . esc_html( $r['cui'] ) . '</span>' : '' ) . '</td><td data-e="Plata:">' . esc_html( $r['plata'] ) . '</td>' . ( $tva ? '<td class="nr" data-e="TVA:">' . esc_html( mro_suma( $r['tva'] ) ) . '</td>' : '' ) . '<td class="nr" data-e="Total:">' . esc_html( mro_suma( $r['total'] ) ) . '</td></tr>'; // phpcs:ignore
		} ?></tbody></table></div></div>
	<?php
}
