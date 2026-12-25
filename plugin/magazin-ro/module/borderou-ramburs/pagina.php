<?php
/** Magazin > Banii de la curier: incarcarea borderoului, ce s-a gasit in el, comenzile livrate fara bani, cele de lamurit, istoricul. */
defined( 'ABSPATH' ) || exit;
if ( function_exists( 'mro_borderou_pagina' ) ) { return; }

function mro_borderou_url( string $x = '' ): string { return admin_url( "admin.php?page=mro-borderou$x" ); }
function mro_borderou_link( WC_Order $o ): string { return '<a href="' . esc_url( $o->get_edit_order_url() ) . '">#' . esc_html( $o->get_order_number() ) . '</a>'; }
function mro_borderou_zi( string $d ): string { return $d ? (string) wp_date( substr( $d, 0, 4 ) === wp_date( 'Y' ) ? 'j M' : 'j M Y', strtotime( "$d 12:00" ) ) : ''; }

function mro_borderou_pagina(): void {
	mro_panou_stil( '.mro-p .check-column{width:2.2em;padding:8px 0 0 10px;vertical-align:top}.mro-p .check-column input{margin:0}.mro-p details>summary{cursor:pointer;color:#2271b1}.mro-p .numar{font-size:1.3em;margin:.2em 0 .6em}@media(max-width:782px){.mro-p .stivuit tbody .check-column{float:left;width:38px;padding:4px 0 0}.mro-p .stivuit thead .check-column{display:none}.mro-p .stivuit tr{overflow:hidden}.mro-p .stivuit tbody .check-column~td{margin-left:38px}}' );
	echo '<div class="wrap mro-p"><h1 class="wp-heading-inline">Banii de la curier</h1><hr class="wp-header-end">'; mro_panou_mesaj();
	if ( 'verifica' === mro_cere( 'pas' ) && is_file( mro_borderou_cale() ) ) { mro_borderou_pagina_verifica(); } else { mro_borderou_pagina_incarca(); mro_borderou_pagina_lipsa(); mro_borderou_pagina_dif(); mro_borderou_pagina_istoric(); } echo '</div>';
}

function mro_borderou_pagina_incarca(): void {
	mro_panou_forma( 'mro-b-fisier', 'mro_borderou_fisier', array(), true ); ?>
	<div class="cutie"><h2>Încarcă borderoul</h2><p>Borderoul de ramburs din contul tău de la curier, în Excel sau CSV. Magazinul găsește comenzile după AWB și scrie la fiecare când au venit banii. Înainte să scrie ceva, îți arată ce a găsit.</p>
		<p class="camp"><label for="mro-b-f">Fișierul (.xlsx sau .csv)</label><input type="file" id="mro-b-f" name="fisier" accept=".xlsx,.csv,.txt" required></p><p class="jos"><button class="button button-primary">Verifică fișierul</button></p></div></form>
	<?php
}

/** Comenzile livrate pentru care nu au venit banii. */
function mro_borderou_pagina_lipsa(): void {
	$l = mro_borderou_lipsa(); $z = max( 0, (int) mro_set( 'borderou-ramburs', 'zile' ) ); $tot = array_sum( array_map( fn( $o ) => mro_borderou_sume( $o )[0], $l ) ); ?>
	<div class="cutie" id="mro-b-lipsa"><h2>Livrate, fără bani de la curier</h2>
	<?php if ( ! $l ) { echo '<p>Nicio comandă. Se uită la cele livrate din ' . esc_html( mro_borderou_zi( mro_borderou_de_la() ) ) . ' încoace, după ' . esc_html( mro_cate( $z, 'zi', 'zile' ) ) . ' de la livrare.</p></div>'; return; } ?>
		<p class="numar"><strong><?php echo esc_html( mro_cate( count( $l ), 'comandă', 'comenzi' ) . ', ' . mro_borderou_lei( (int) $tot ) ); ?></strong></p>
		<p>Au plata la livrare, au trecut <?php echo esc_html( mro_cate( $z, 'zi', 'zile' ) ); ?> de la livrare și nu sunt în niciun borderou încărcat. Sunt urmărite cele livrate din <?php echo esc_html( mro_borderou_zi( mro_borderou_de_la() ) ); ?> încoace.</p>
		<?php mro_panou_forma( 'mro-b-mana', 'mro_borderou_mana' ); ?><div class="derulat"><table class="widefat striped stivuit"><thead><tr><td class="check-column"><input type="checkbox" aria-label="Alege-le pe toate"></td><th scope="col">Comanda</th><th scope="col">Client</th><th scope="col">AWB</th><th scope="col">Livrată</th><th scope="col" class="nr">De primit</th></tr></thead><tbody>
		<?php foreach ( $l as $o ) {
			$d = $o->get_date_completed(); $p = (int) $o->get_meta( '_mro_plecata' ); $f = $o->has_status( 'expediata' ); echo '<tr><td class="check-column"><input type="checkbox" name="ids[]" value="' . (int) $o->get_id() . '" aria-label="Comanda ' . esc_attr( $o->get_order_number() ) . '"></td><td>' . mro_borderou_link( $o ) . '</td><td>' . esc_html( trim( $o->get_formatted_billing_full_name() ) ) . '</td><td data-e="AWB:">' . esc_html( mro_borderou_awb_al( $o ) ?: 'fără' ) . '</td><td data-e="Livrată:">' . ( $f ? '<span class="rosu">încă Expediată, din ' . esc_html( wp_date( 'j M', $p ) ) . '</span>' : esc_html( $d ? wp_date( 'j M', $d->getTimestamp() ) : '' ) ) . '</td><td class="nr" data-e="De primit:">' . esc_html( mro_borderou_lei( mro_borderou_sume( $o )[0] ) ) . '</td></tr>'; // phpcs:ignore
		} ?></tbody></table></div>
		<p class="jos"><label>Banii au venit pe <input type="date" name="ziua" value="<?php echo esc_attr( wp_date( 'Y-m-d' ) ); ?>" max="<?php echo esc_attr( wp_date( 'Y-m-d' ) ); ?>" required></label><button class="button">Au venit banii pentru cele bifate</button></p></form>
		<?php mro_panou_forma( 'mro-b-excel', 'mro_borderou_excel' ); ?><p class="jos"><button class="button">Descarcă lista pentru curier</button><span>AWB-urile și sumele, fără numele clienților.</span></p></form></div>
	<?php
}

/** Ce e de lamurit la o comanda. */
function mro_borderou_de_ce( string $fel, int $suma, int $asteptat, ?WC_Order $o = null ): string {
	if ( 'card' === $fel ) { return 'E plătită deja' . ( $o && $o->get_payment_method_title() ? ' cu ' . wp_strip_all_tags( $o->get_payment_method_title() ) : '' ) . '. Poate clientul a plătit de două ori.'; } if ( 'refuzata' === $fel ) { return 'E trecută ca ' . mb_strtolower( $o ? wc_get_order_status_name( $o->get_status() ) : 'refuzată' ) . ', dar au venit banii.'; }
	return $suma < $asteptat ? 'Lipsesc ' . mro_borderou_lei( $asteptat - $suma ) . '.' : 'Sunt ' . mro_borderou_lei( $suma - $asteptat ) . ' în plus.';
}
function mro_borderou_pagina_dif(): void {
	$l = mro_borderou_dif(); if ( ! $l ) { return; } ?>
	<div class="cutie" id="mro-b-dif"><h2>De lămurit</h2><p>Banii au venit, dar nu cum trebuia. După ce afli de la curier sau de la client, bifează comanda și apasă butonul.</p>
		<?php mro_panou_forma( 'mro-b-lamurit', 'mro_borderou_lamurit' ); ?><div class="derulat"><table class="widefat striped stivuit"><thead><tr><td class="check-column"><input type="checkbox" aria-label="Alege-le pe toate"></td><th scope="col">Comanda</th><th scope="col">AWB</th><th scope="col" class="nr">Primit</th><th scope="col" class="nr">Trebuia</th><th scope="col">Ce e de lămurit</th></tr></thead><tbody>
		<?php foreach ( $l as $o ) {
			$f = (string) $o->get_meta( '_mro_ramburs_dif' ); $s = (int) $o->get_meta( '_mro_ramburs_primit' ); $a = 'alta' === $f ? mro_borderou_sume( $o )[0] : 0; echo '<tr><td class="check-column"><input type="checkbox" name="ids[]" value="' . (int) $o->get_id() . '" aria-label="Comanda ' . esc_attr( $o->get_order_number() ) . '"></td><td>' . mro_borderou_link( $o ) . '</td><td data-e="AWB:">' . esc_html( mro_borderou_awb_al( $o ) ) . '</td><td class="nr" data-e="Primit:">' . esc_html( mro_borderou_lei( $s ) ) . '</td><td class="nr" data-e="Trebuia:">' . esc_html( $a ? mro_borderou_lei( $a ) : 'nimic' ) . '</td><td style="white-space:normal">' . esc_html( mro_borderou_de_ce( $f, $s, $a, $o ) ) . '</td></tr>'; // phpcs:ignore
		} ?></tbody></table></div><p class="jos"><button class="button">Cele bifate sunt în regulă</button></p></form></div>
	<?php
}

function mro_borderou_pagina_istoric(): void {
	$l = mro_borderouri(); if ( ! $l ) { return; } ?>
	<div class="cutie"><h2>Ce ai încărcat</h2><div class="derulat"><table class="widefat striped stivuit"><thead><tr><th scope="col">Încărcat</th><th scope="col">Borderoul</th><th scope="col">Banii au venit</th><th scope="col" class="nr">Comenzi</th><th scope="col" class="nr">Suma</th><th scope="col">AWB-uri care nu sunt în magazin</th><th scope="col"><span class="screen-reader-text">Scoate din evidență</span></th></tr></thead><tbody>
	<?php foreach ( array_slice( $l, 0, 30 ) as $b ) {
		$n = (array) ( $b['necunoscute'] ?? array() ); $x = implode( ', ', array_map( fn( $a, $s ) => $a . ' (' . mro_borderou_lei( (int) $s ) . ')', array_keys( array_slice( $n, 0, 5, true ) ), array_slice( $n, 0, 5, true ) ) ) . ( count( $n ) > 5 ? ' și încă ' . ( count( $n ) - 5 ) : '' );
		echo '<tr><td>' . esc_html( wp_date( 'j M Y, H:i', (int) $b['cand'] ) . ( $b['cine'] ? ', ' . $b['cine'] : '' ) ) . '</td><td><strong>' . esc_html( $b['nume'] ?: 'Scrise de mână' ) . '</strong></td><td data-e="Banii au venit:">' . esc_html( mro_borderou_zi( $b['de'] ) . ( $b['pana'] !== $b['de'] ? ' – ' . mro_borderou_zi( $b['pana'] ) : '' ) ) . '</td><td class="nr" data-e="Comenzi:">' . (int) $b['comenzi'] . '</td><td class="nr" data-e="Suma:">' . esc_html( mro_borderou_lei( (int) $b['suma'] ) ) . '</td><td style="white-space:normal"' . ( $x ? ' data-e="Nu sunt în magazin:"' : '' ) . '>' . esc_html( $x ) . '</td><td>'; // phpcs:ignore
		mro_panou_forma( 'mro-b-anuleaza-' . $b['id'], 'mro_borderou_anuleaza', array( 'id' => $b['id'] ) ); echo '<button class="button-link" style="color:#b32d2e" onclick="return confirm(\'Comenzile din el vor aștepta din nou banii. Continui?\')">Scoate</button></form></td></tr>';
	} ?></tbody></table></div></div>
	<?php
}

/** Foaia si coloanele: cele alese de om, altfel cele recunoscute. Intoarce [foaia, randul cu numele, coloanele, numele lor, foile, exemple]. */
function mro_borderou_plan( string $f, array $s ): array {
	$foi = mro_foaie_foi( $f ); $best = null; foreach ( isset( $s['foaie'] ) && in_array( $s['foaie'], $foi, true ) ? array( $s['foaie'] ) : $foi as $n ) {
		$p = mro_foaie_inceput( $f, $n, 230 ); $cap = mro_borderou_cap( array_slice( $p, 0, 30, true ) ); $r = array_filter( $p, fn( $nr ) => $nr > $cap, ARRAY_FILTER_USE_KEY ); $antet = $cap ? $p[ $cap ] : array(); $col = mro_borderou_coloane( $r, $antet ); if ( null === $best || count( $col ) > count( $best[2] ) ) { $best = array( $n, $cap, $col, $antet, $foi, $r ); }
	}
	if ( isset( $s['col'] ) && $best ) { $best[2] = array_filter( array_map( fn( $v ) => '' === $v ? null : (int) $v, $s['col'] ), fn( $v ) => null !== $v ); } return $best ?? array( '', 0, array(), array(), $foi, array() );
}
/** Semnul coloanelor alese: ce ai vazut e ce se scrie. */
function mro_borderou_semn( string $foaie, array $col ): string { ksort( $col ); return md5( $foaie . wp_json_encode( array_map( 'strval', $col ) ) ); }

/** Ce s-a gasit in fisier, inainte sa se scrie ceva. */
function mro_borderou_pagina_verifica(): void {
	$s = (array) ( get_transient( 'mro_borderou_' . get_current_user_id() ) ?: array() ); $f = mro_borderou_cale(); $nume = (string) ( $s['nume'] ?? 'borderou' ); wc_set_time_limit( 120 );
	try { list( $foaie, $cap, $col, $antet, $foi, $r ) = mro_borderou_plan( $f, $s ); $l = isset( $col['awb'], $col['suma'] ) ? mro_borderou_potriveste( mro_borderou_citeste( $f, $foaie, $cap, $col ) ) : array(); } catch ( MRO_Fisier_Gresit $e ) { echo '<div class="cutie"><p class="rosu">' . esc_html( $e->getMessage() ) . '</p><p><a class="button" href="' . esc_url( mro_borderou_url() ) . '">Înapoi</a></p></div>'; return; }
	$fel = array_fill_keys( array( 'bun', 'deja', 'alta', 'card', 'refuzata', 'dublu', 'necunoscut' ), array() ); foreach ( $l as $x ) { $fel[ $x['fel'] ][] = $x; } $scrie = array_values( array_filter( $l, 'mro_borderou_se_scrie' ) ); $n = array_sum( array_map( fn( $x ) => count( $x['ids'] ), array_filter( $l, fn( $x ) => $x['ids'] ) ) ); $b = array_sum( array_map( fn( $x ) => $x['suma'], array_filter( $l, fn( $x ) => $x['ids'] ) ) );
	$fara_zi = (bool) array_filter( $scrie, fn( $x ) => ! $x['zi'] ); $nefin = mro_borderou_nefinalizate( $l ); $lam = array_merge( $fel['alta'], $fel['card'], $fel['refuzata'], $fel['dublu'], $fel['necunoscut'] );
	?>
	<div class="cutie"><h2><?php echo esc_html( $nume ); ?></h2><?php mro_panou_forma( 'mro-b-scrie', 'mro_borderou_scrie', array( 'vazut' => mro_borderou_semn( $foaie, $col ) ) ); ?>
		<?php if ( ! isset( $col['awb'] ) ) { echo '<p class="rosu">În fișier nu am găsit niciun AWB. Dacă e borderoul bun, alege mai jos coloana cu AWB-ul.</p>'; } elseif ( ! isset( $col['suma'] ) ) { echo '<p class="rosu">Nu am recunoscut coloana cu suma. Alege-o mai jos.</p>'; } elseif ( ! $l ) { echo '<p class="rosu">În fișier nu e niciun colet cu bani.</p>'; } else { ?>
		<p class="numar"><strong><?php echo esc_html( $n ? 'Am găsit ' . mro_cate( $n, 'comandă', 'comenzi' ) . ', cu ' . mro_borderou_lei( (int) $b ) : 'Niciun AWB din fișier nu e în comenzile magazinului' ); ?></strong></p>
		<ul style="list-style:disc;margin-left:1.4em"><?php foreach ( array_filter( array( $fel['bun'] ? array( count( $fel['bun'] ), 'colet se potrivește', 'colete se potrivesc' ) : 0, $fel['deja'] ? array( count( $fel['deja'] ), 'era deja scris', 'erau deja scrise' ) : 0, $lam ? array( count( $lam ), 'e de lămurit', 'sunt de lămurit' ) : 0 ) ) as $x ) { echo '<li>' . esc_html( mro_cate( $x[0], $x[1], $x[2] ) ) . '</li>'; } ?></ul>
		<?php if ( $lam ) : ?><div class="derulat"><table class="widefat striped stivuit"><thead><tr><th scope="col">Comanda</th><th scope="col">AWB</th><th scope="col" class="nr">În borderou</th><th scope="col" class="nr">Trebuia</th><th scope="col">Ce e de lămurit</th></tr></thead><tbody><?php foreach ( array_slice( $lam, 0, 100 ) as $x ) {
			$o = array_values( array_filter( array_map( 'wc_get_order', $x['ids'] ) ) ); $t = 'necunoscut' === $x['fel'] ? 'AWB-ul nu e în nicio comandă. E pe rândul ' . $x['rand'] . ' din fișier.' : ( 'dublu' === $x['fel'] ? 'E scrisă deja cu ' . mro_borderou_lei( $x['era'] ) . ' și rămâne așa.' : mro_borderou_de_ce( $x['fel'], $x['suma'], $x['asteptat'], $o[0] ?? null ) );
			echo '<tr><td>' . ( $o ? implode( ', ', array_map( 'mro_borderou_link', $o ) ) : 'Negăsită' ) . '</td><td data-e="AWB:">' . esc_html( $x['awb'] ) . '</td><td class="nr" data-e="În borderou:">' . esc_html( mro_borderou_lei( $x['suma'] ) ) . '</td><td class="nr"' . ( $o ? ' data-e="Trebuia:">' . esc_html( $x['asteptat'] ? mro_borderou_lei( $x['asteptat'] ) : 'nimic' ) : '>' ) . '</td><td style="white-space:normal">' . esc_html( $t ) . '</td></tr>'; // phpcs:ignore
		} ?></tbody></table></div><?php endif; if ( $fel['alta'] || $fel['card'] || $fel['refuzata'] ) { echo '<p>Cele cu comandă se scriu și ele și rămân într-o listă, ca să le poți lămuri.</p>'; }
		if ( $scrie && $fara_zi ) { echo '<p class="camp"><label for="mro-b-zi">Banii au venit pe</label><input type="date" id="mro-b-zi" name="ziua" value="' . esc_attr( wp_date( 'Y-m-d' ) ) . '" max="' . esc_attr( wp_date( 'Y-m-d' ) ) . '" required></p>'; }
		if ( $nefin ) { echo '<p><label><input type="checkbox" name="finalizeaza" value="1"> ' . esc_html( 1 === count( $nefin ) ? 'Trece în Finalizată și comanda din borderou care nu e încă. Clientul primește emailul obișnuit.' : 'Trece în Finalizată și cele ' . mro_cate( count( $nefin ), '', 'comenzi' ) . ' din borderou care nu sunt încă. Clienții primesc emailul obișnuit.' ) . '</label></p>'; } } ?>
		<details<?php echo isset( $col['awb'], $col['suma'] ) ? '' : ' open'; ?>><summary>Coloanele folosite</summary>
		<?php if ( count( $foi ) > 1 ) { echo '<p class="camp"><label for="mro-b-foaie">Foaia</label><select id="mro-b-foaie" name="foaie">'; foreach ( $foi as $x ) { echo '<option' . selected( $x, $foaie, false ) . '>' . esc_html( $x ) . '</option>'; } echo '</select></p>'; }
		$lat = $r ? max( array_map( 'count', $r ) ) : 0; $opt = array(); for ( $i = 0; $i < $lat; $i++ ) { $x = trim( mro_foaie_text( $antet[ $i ] ?? '' ) ); if ( '' === $x ) { $x = implode( ', ', array_slice( array_filter( array_map( fn( $y ) => trim( mro_foaie_text( $y[ $i ] ?? '' ) ), $r ) ), 0, 2 ) ); } $opt[ $i ] = 'Coloana ' . mro_foaie_coloana( $i ) . ( '' === $x ? '' : ': ' . mb_strimwidth( $x, 0, 44, '…', 'UTF-8' ) ); }
		foreach ( array( 'awb' => array( 'AWB-ul', 'Alege' ), 'suma' => array( 'Suma ramburs', 'Alege' ), 'data' => array( 'Ziua în care au venit banii', 'Nu e în fișier' ), 'comanda' => array( 'Numărul comenzii', 'Nu e în fișier' ) ) as $k => $x ) { echo '<p class="camp"><label for="mro-b-' . esc_attr( $k ) . '">' . esc_html( $x[0] ) . '</label><select id="mro-b-' . esc_attr( $k ) . '" name="col[' . esc_attr( $k ) . ']"><option value="">' . esc_html( $x[1] ) . '</option>'; foreach ( $opt as $i => $t ) { echo '<option value="' . (int) $i . '"' . selected( $i, $col[ $k ] ?? -1, false ) . '>' . esc_html( $t ) . '</option>'; } echo '</select></p>'; } ?>
		<p class="jos"><button class="button" name="ce" value="arata" formnovalidate>Verifică din nou, cu coloanele alese</button></p></details>
		<?php if ( $scrie ) { $k = array_sum( array_map( fn( $x ) => count( $x['ids'] ), $scrie ) ); echo '<p class="jos"><button class="button button-primary" id="mro-b-scrie-buton">' . esc_html( 1 === $k ? 'Scrie banii la comanda găsită' : 'Scrie banii la cele ' . mro_cate( $k, '', 'comenzi' ) ) . '</button></p>'; } elseif ( $nefin ) { echo '<p class="jos"><button class="button button-primary">Aplică</button></p>'; } elseif ( $l && $n ) { echo '<p><strong>Nu e nimic nou de scris.</strong></p>'; } ?></form>
		<?php mro_panou_forma( 'mro-b-renunta', 'mro_borderou_renunta' ); ?><p><button class="button-link"><?php echo $scrie ? 'Renunță' : 'Înapoi'; ?></button></p></form></div>
	<?php
}

function mro_borderou_porneste_pagina(): void {
	add_action( 'admin_menu', fn() => add_submenu_page( 'magazin-ro', 'Banii de la curier', 'Banii de la curier', 'manage_woocommerce', 'mro-borderou', 'mro_borderou_pagina' ), 15 );
	$ids = fn() => array_slice( array_filter( array_map( 'absint', (array) wp_unslash( $_POST['ids'] ?? array() ) ) ), 0, 500 ); $stare = fn( array $x ) => set_transient( 'mro_borderou_' . get_current_user_id(), $x, DAY_IN_SECONDS ); // phpcs:ignore
	mro_panou_actiune( 'mro_borderou_fisier', function () use ( $stare ) {
		list( $t, $e ) = mro_panou_fisier( 'fisier' ); if ( ! $t ) { mro_panou_spune( $e ?: 'Alege întâi fișierul.' ); return mro_borderou_url(); }
		try { if ( ! mro_foaie_inceput( $t, '', 2 ) ) { throw new MRO_Fisier_Gresit( 'Fișierul nu are niciun rând completat.' ); } copy( $t, mro_borderou_cale() ); } catch ( MRO_Fisier_Gresit $x ) { $e = $x->getMessage(); } wp_delete_file( $t ); if ( $e ) { mro_panou_spune( $e ); return mro_borderou_url(); } // phpcs:ignore
		$stare( array( 'nume' => mb_substr( sanitize_text_field( wp_unslash( $_FILES['fisier']['name'] ?? 'borderou' ) ), 0, 80 ) ) ); if ( ! wp_next_scheduled( 'mro_borderou_curat' ) ) { wp_schedule_single_event( time() + DAY_IN_SECONDS, 'mro_borderou_curat' ); } return mro_borderou_url( '&pas=verifica' ); // phpcs:ignore
	} );
	mro_panou_actiune( 'mro_borderou_scrie', function () use ( $stare ) {
		$f = mro_borderou_cale(); $s = (array) ( get_transient( 'mro_borderou_' . get_current_user_id() ) ?: array() ); if ( ! is_file( $f ) ) { mro_panou_spune( 'Fișierul nu mai e aici. Încarcă-l din nou.' ); return mro_borderou_url(); }
		$c = array_map( 'sanitize_text_field', array_intersect_key( (array) wp_unslash( $_POST['col'] ?? array() ), array_flip( array( 'awb', 'suma', 'data', 'comanda' ) ) ) ); $s['col'] = array_filter( $c, 'ctype_digit' ); if ( '' !== mro_cere( 'foaie' ) ) { if ( ( $s['foaie'] ?? null ) !== mro_cere( 'foaie' ) && mro_cere( 'vazut' ) !== mro_borderou_semn( mro_cere( 'foaie' ), $s['col'] ) ) { unset( $s['col'] ); } $s['foaie'] = mro_cere( 'foaie' ); } $stare( $s ); // phpcs:ignore
		try {
			list( $foaie, $cap, $col ) = mro_borderou_plan( $f, $s ); if ( 'arata' === mro_cere( 'ce' ) || mro_cere( 'vazut' ) !== mro_borderou_semn( $foaie, $col ) || ! isset( $col['awb'], $col['suma'] ) ) { if ( 'arata' !== mro_cere( 'ce' ) ) { mro_panou_spune( 'Ai schimbat coloanele. Uită-te ce s-a găsit acum, apoi apasă din nou.' ); } return mro_borderou_url( '&pas=verifica' ); }
			$zi = mro_borderou_ziua( mro_cere( 'ziua' ) ) ?: wp_date( 'Y-m-d' ); mro_panou_spune( mro_borderou_scrie( mro_borderou_potriveste( mro_borderou_citeste( $f, $foaie, $cap, $col ) ), (string) ( $s['nume'] ?? 'borderou' ), $zi, (bool) mro_cere( 'finalizeaza' ) ), true );
		} catch ( MRO_Fisier_Gresit $e ) { mro_panou_spune( $e->getMessage() ); } mro_borderou_sterge_fisierul(); return mro_borderou_url();
	} );
	mro_panou_actiune( 'mro_borderou_renunta', function () { mro_borderou_sterge_fisierul(); return mro_borderou_url(); } );
	mro_panou_actiune( 'mro_borderou_mana', function () use ( $ids ) { $zi = mro_borderou_ziua( mro_cere( 'ziua' ) ); $n = $zi ? mro_borderou_mana( $ids(), $zi ) : 0; mro_panou_spune( ! $zi ? 'Ziua nu e bună. Alege una până azi.' : ( $n ? 'Am scris banii la ' . mro_cate( $n, 'comandă', 'comenzi' ) . '.' : 'Bifează întâi comenzile.' ), $n > 0 ); return mro_borderou_url(); } );
	mro_panou_actiune( 'mro_borderou_lamurit', function () use ( $ids ) { $n = 0; foreach ( $ids() as $c ) { $o = wc_get_order( $c ); if ( $o instanceof WC_Order && $o->get_meta( '_mro_ramburs_dif' ) ) { $o->delete_meta_data( '_mro_ramburs_dif' ); $o->save(); $o->add_order_note( 'Diferența la banii de la curier e lămurită.', 0, true ); ++$n; } } mro_panou_spune( $n ? 'Gata: ' . mro_cate( $n, 'comandă lămurită', 'comenzi lămurite' ) . '.' : 'Bifează întâi comenzile.', $n > 0 ); return mro_borderou_url(); } );
	mro_panou_actiune( 'mro_borderou_anuleaza', function () { $n = mro_borderou_anuleaza( mro_cere( 'id' ) ); mro_panou_spune( $n ? 'L-am scos din evidență. ' . ( 1 === $n ? 'O comandă așteaptă' : mro_cate( $n, '', 'comenzi' ) . ' așteaptă' ) . ' din nou banii.' : 'L-am scos din evidență.', true ); return mro_borderou_url(); } );
	mro_panou_actiune( 'mro_borderou_excel', function () { $l = array( array( 'AWB', 'Comanda', 'Livrată', 'Suma de primit' ) ); foreach ( mro_borderou_lipsa() as $o ) { $d = $o->has_status( 'expediata' ) ? null : $o->get_date_completed(); $l[] = array( mro_borderou_awb_al( $o ), (string) $o->get_order_number(), $d ? new DateTimeImmutable( $d->date( 'Y-m-d' ) ) : 'nu știm', mro_borderou_sume( $o )[0] / 100 + 0.0 ); } mro_panou_excel( 'ramburs-neprimit-' . wp_date( 'Y-m-d' ) . '.xlsx', array( 'Fără bani' => $l ) ); return ''; } );
}
