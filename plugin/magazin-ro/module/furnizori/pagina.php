<?php
/** Magazin > Furnizori: lista, coloanele si regulile unui furnizor, ce se schimba. */
defined( 'ABSPATH' ) || exit;
if ( function_exists( 'mro_furnizori_pagina' ) ) { return; }

function mro_furnizori_url( int $id = 0, string $x = '' ): string { return admin_url( 'admin.php?page=mro-furnizori' . ( $id ? "&id=$id" : '' ) . $x ); }
function mro_furnizor_bani( ?float $x ): string { return null === $x || ! $x ? '–' : wp_strip_all_tags( wc_price( $x ) ); }

function mro_furnizori_pagina(): void {
	$id = absint( mro_cere( 'id' ) ); $l = mro_furnizori();
	?>
<?php mro_panou_stil( '.mro-p .derulat td{max-width:260px;overflow:hidden;text-overflow:ellipsis}.mro-p .derulat select{max-width:230px}.mro-p .ales{background:#f0f6fc}.mro-p .sare{color:#b32d2e;font-weight:600}' ); ?>
<div class="wrap mro-p"><h1 class="wp-heading-inline"><?php echo isset( $l[ $id ] ) ? esc_html( $l[ $id ]['nume'] ) : 'Furnizori'; ?></h1><?php if ( isset( $l[ $id ] ) ) { echo ' <a class="page-title-action" href="' . esc_url( mro_furnizori_url() ) . '">Toți furnizorii</a>'; } ?><hr class="wp-header-end">
	<?php mro_panou_mesaj();
	if ( ! isset( $l[ $id ] ) ) { mro_furnizori_lista( $l ); } elseif ( mro_cere( 'vezi' ) && mro_furnizor_plan_citit( $id ) ) { mro_furnizor_vezi( $id, $l[ $id ] ); } else { mro_furnizor_coloane_pagina( $id, $l[ $id ] ); } ?>
</div>
	<?php
}

function mro_furnizori_lista( array $l ): void {
	if ( $l ) {
		echo '<table class="widefat striped" style="margin-top:16px"><thead><tr><th scope="col">Furnizor</th><th scope="col">Ultima actualizare</th><th scope="col">Ce s-a schimbat</th><th scope="col">Cum vine fișierul</th></tr></thead><tbody>';
		foreach ( $l as $i => $f ) {
			$s = mro_furnizor_stare( $i ); echo '<tr><td><strong><a href="' . esc_url( mro_furnizori_url( $i ) ) . '">' . esc_html( $f['nume'] ) . '</a></strong></td><td>' . ( empty( $s['cand'] ) ? 'Încă niciuna' : esc_html( wp_date( 'j M Y, H:i', $s['cand'] ) ) ) . '</td><td>' . ( empty( $s['problema'] ) ? esc_html( empty( $s['facut'] ) ? '–' : mro_furnizor_pe_scurt( $s['facut'] ) ) : '<span class="rosu">' . esc_html( $s['problema'] ) . '</span>' ) . ( empty( $s['de_confirmat'] ) ? '' : ' <a href="' . esc_url( mro_furnizori_url( $i, '&vezi=1' ) ) . '">' . esc_html( mro_cate( $s['de_confirmat'], 'preț de confirmat', 'prețuri de confirmat' ) ) . '</a>' ) . '</td><td>' . ( empty( $f['link'] ) ? 'Îl încarci tu' : ( empty( $f['reguli']['zilnic'] ) ? 'De la link, când ceri tu' : 'De la link, în fiecare noapte' ) ) . '</td></tr>'; // phpcs:ignore
		}
		echo '</tbody></table>';
	}
	mro_panou_forma( 'mro-f-nou', 'mro_furnizor_nou', array(), true ); ?>
	<div class="cutie"><h2>Adaugă un furnizor</h2><p>Pentru lista de prețuri și stoc pe care ți-o dă furnizorul, în Excel sau CSV. Îi arăți o singură dată ce e în fiecare coloană. Produsele se recunosc după cod sau codul de bare, iar înainte să se schimbe ceva vezi lista.</p>
		<p class="camp"><label for="mro-f-nume">Numele furnizorului</label><input type="text" id="mro-f-nume" name="nume" required></p>
		<p class="camp"><label for="mro-f-fis">Fișierul (.xlsx sau .csv)</label><input type="file" id="mro-f-fis" name="fisier" accept=".xlsx,.csv,.txt"></p>
		<p class="camp"><label for="mro-f-link">Sau linkul către el</label><input type="url" id="mro-f-link" name="link" placeholder="https://"><small>Dacă furnizorul are un link fix, magazinul poate aduce singur fișierul, în fiecare noapte. Merge și un tabel Google la care are acces oricine are linkul.</small></p>
		<p class="jos"><button class="button button-primary">Mai departe</button></p></div></form>
	<?php
}

/** Formularul pentru alt fisier sau alt link. */
function mro_furnizor_fisier_pagina( int $id, array $f ): void {
	$s = mro_furnizor_stare( $id ); mro_panou_forma( 'mro-f-fisier', 'mro_furnizor_fisier', array( 'id' => $id ), true ); ?>
	<div class="cutie"><h2>Fișierul</h2><?php if ( ! empty( $s['adus'] ) ) { echo '<p>Cel de acum e din ' . esc_html( wp_date( 'j M Y, H:i', $s['adus'] ) ) . '.</p>'; } if ( ! empty( $s['problema'] ) ) { echo '<p class="rosu">' . esc_html( $s['problema'] ) . '</p>'; } ?>
		<p class="camp"><label for="mro-f-fis">Încarcă altul (.xlsx sau .csv)</label><input type="file" id="mro-f-fis" name="fisier" accept=".xlsx,.csv,.txt"></p>
		<p class="camp"><label for="mro-f-link">Linkul către fișier</label><input type="url" id="mro-f-link" name="link" value="<?php echo esc_attr( $f['link'] ?? '' ); ?>" placeholder="https://"></p>
		<p class="jos"><button class="button">Adu fișierul</button></p></div></form>
	<?php
}

function mro_furnizor_coloane_pagina( int $id, array $f ): void {
	mro_furnizor_fisier_pagina( $id, $f ); $cale = mro_furnizor_cale( $id ); if ( ! is_file( $cale ) ) { mro_furnizor_sterge_pagina( $id, $f ); return; } $reg = (array) ( $f['reguli'] ?? array() ) + array( 'adaos' => '', 'rotunjire' => '', 'curs' => '', 'lipsa' => '', 'zilnic' => 0 );
	try {
		$foi = mro_foaie_foi( $cale ); $foaie = mro_cere( 'foaie', (string) ( $f['foaie'] ?? '' ) ); if ( ! in_array( $foaie, $foi, true ) ) { $foaie = $foi[0]; if ( count( $foi ) > 1 && empty( $f['coloane'] ) ) { $max = 0; foreach ( $foi as $n ) { $x = mro_foaie_inceput( $cale, $n ); $c = mro_foaie_cap( $x ); $c = $c ? count( array_filter( array_map( fn( $v ) => mro_foaie_ce( (string) $v ), $x[ $c ] ) ) ) : 0; if ( $c > $max ) { $max = $c; $foaie = $n; } } } }
		$primele = mro_foaie_inceput( $cale, $foaie );
	} catch ( MRO_Fisier_Gresit $e ) { echo '<div class="cutie"><p class="rosu">' . esc_html( $e->getMessage() ) . '</p></div>'; mro_furnizor_sterge_pagina( $id, $f ); return; }
	// Coloanele alese data trecuta, daca mai sunt; altfel ce se poate ghici dupa nume.
	$cap = mro_foaie_cap( $primele ); $roluri = array(); $lipsa = ''; if ( ! empty( $f['coloane'] ) ) { try { list( $cap, $u ) = mro_furnizor_unde( $f['coloane'], $primele ); $roluri = array_flip( $u ); } catch ( MRO_Fisier_Gresit $e ) { $lipsa = $e->getMessage(); } }
	if ( '' !== mro_cere( 'cap' ) ) { $cap = isset( $primele[ absint( mro_cere( 'cap' ) ) ] ) ? absint( mro_cere( 'cap' ) ) : 0; $roluri = array(); } if ( ! $roluri ) { $roluri = $cap ? mro_furnizor_ghiceste( $primele[ $cap ] ) : array(); }
	$lat = max( array_map( 'count', $primele ) ); $arata = array_slice( array_filter( $primele, fn( $nr ) => $nr > $cap, ARRAY_FILTER_USE_KEY ), 0, 6 ); $p = array_filter( array_keys( $primele ), fn( $n ) => $n <= 15 );
	if ( $lipsa ) { echo '<div class="notice notice-error"><p>' . esc_html( $lipsa ) . '</p></div>'; } ?>
	<div class="cutie"><h2>Ce e în fiecare coloană</h2><p>Alege doar ce vrei să ia magazinul din fișier. „Cumpărare” e prețul pe care îl plătești tu, „Vânzare” e cel pe care îl plătește clientul. Dacă alegi stocul, cel din magazin devine cel din fișier.</p>
		<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="jos" style="margin:0"><input type="hidden" name="page" value="mro-furnizori"><input type="hidden" name="id" value="<?php echo (int) $id; ?>">
			<?php if ( count( $foi ) > 1 ) : ?><label>Foaia <select name="foaie"><?php foreach ( $foi as $n ) { echo '<option' . selected( $n, $foaie, false ) . '>' . esc_html( $n ) . '</option>'; } ?></select></label><?php endif; ?>
			<label>Numele coloanelor sunt pe rândul <select name="cap"><?php foreach ( $p as $n ) { echo '<option' . selected( $n, $cap, false ) . '>' . (int) $n . '</option>'; } ?><option value="0"<?php selected( 0, $cap ); ?>>nu sunt</option></select></label><button class="button">Arată</button></form>
	<?php mro_panou_forma( 'mro-f-reguli', 'mro_furnizor_vezi', array( 'id' => $id ) ); ?><input type="hidden" name="foaie" value="<?php echo esc_attr( $foaie ); ?>"><input type="hidden" name="cap" value="<?php echo (int) $cap; ?>">
		<div class="derulat"><table class="widefat"><thead><tr><?php for ( $i = 0; $i < $lat; $i++ ) { $n = $cap ? trim( mro_foaie_text( $primele[ $cap ][ $i ] ?? '' ) ) : ''; $n = '' === $n ? 'Coloana ' . mro_foaie_coloana( $i ) : $n; echo '<th scope="col"' . ( isset( $roluri[ $i ] ) ? ' class="ales"' : '' ) . '><label for="mro-col-' . $i . '">' . esc_html( mb_strimwidth( $n, 0, 34, '…', 'UTF-8' ) ) . '</label><br><select id="mro-col-' . $i . '" name="col[' . $i . ']"><option value="">Nu folosi</option>'; foreach ( mro_furnizor_roluri() as $k => $e ) { echo '<option value="' . esc_attr( $k ) . '"' . selected( $roluri[ $i ] ?? '', $k, false ) . '>' . esc_html( $e ) . '</option>'; } echo '</select></th>'; } // phpcs:ignore ?></tr></thead><tbody>
		<?php foreach ( $arata as $r ) { echo '<tr>'; for ( $i = 0; $i < $lat; $i++ ) { $v = $r[ $i ] ?? ''; echo '<td class="' . ( is_string( $v ) ? '' : 'nr' ) . ( isset( $roluri[ $i ] ) ? ' ales' : '' ) . '">' . esc_html( is_float( $v ) ? wc_format_localized_decimal( mro_foaie_text( $v ) ) : (string) $v ) . '</td>'; } echo '</tr>'; } ?></tbody></table></div>
		<h2 style="margin-top:1.4em">Cum se calculează prețul din magazin</h2>
		<p class="camp"><label for="mro-r-adaos">Adaosul meu, în %</label><input type="text" inputmode="decimal" id="mro-r-adaos" name="reg[adaos]" value="<?php echo esc_attr( str_replace( '.', ',', (string) $reg['adaos'] ) ); ?>"><small>Peste prețul de cumpărare; TVA-ul se adaugă singur. Gol: prețul din magazin rămâne al tău. Dacă fișierul are prețul de vânzare, îl folosește pe acela.</small></p>
		<p class="camp"><label for="mro-r-rot">Rotunjirea</label><select id="mro-r-rot" name="reg[rotunjire]"><?php foreach ( mro_furnizor_rotunjiri() as $k => $e ) { echo '<option value="' . esc_attr( $k ) . '"' . selected( (string) $reg['rotunjire'], (string) $k, false ) . '>' . esc_html( $e ) . '</option>'; } ?></select></p>
		<p class="camp"><label for="mro-r-curs">Cursul, dacă prețurile nu sunt în lei</label><input type="text" inputmode="decimal" id="mro-r-curs" name="reg[curs]" value="<?php echo esc_attr( str_replace( '.', ',', (string) $reg['curs'] ) ); ?>" placeholder="de exemplu 5,12"></p>
		<p class="camp"><label for="mro-r-lipsa">Un produs care nu mai e în fișier</label><select id="mro-r-lipsa" name="reg[lipsa]"><option value="">Rămâne cum e</option><option value="stoc0"<?php selected( 'stoc0', $reg['lipsa'] ); ?>>Rămâne fără stoc</option></select><small>Doar produsele luate de la furnizorul ăsta.</small></p>
		<p class="camp"><span>Actualizare automată</span><label><input type="checkbox" name="reg[zilnic]" value="1"<?php checked( ! empty( $reg['zilnic'] ) ); disabled( empty( $f['link'] ) ); ?>> Adu fișierul singur, în fiecare noapte, și aplică schimbările</label><small><?php echo empty( $f['link'] ) ? 'Are nevoie de linkul către fișier.' : 'Dacă fișierul nu vine, are alte coloane sau arată ciudat, nu schimbă nimic și îți spune. Un preț care sare cu peste ' . esc_html( (string) (float) mro_set( 'furnizori', 'salt' ) ) . '% te așteaptă pe tine.'; ?></small></p>
		<p class="jos"><button class="button button-primary">Vezi ce se schimbă</button><span>Nimic nu se schimbă încă.</span></p></form></div>
	<?php mro_furnizor_sterge_pagina( $id, $f );
}
function mro_furnizor_sterge_pagina( int $id, array $f ): void { mro_panou_forma( 'mro-f-sterge', 'mro_furnizor_sterge', array( 'id' => $id ) ); echo '<p><button class="button-link submitdelete" style="color:#b32d2e" onclick="return confirm(\'Ștergi furnizorul? Produsele, prețurile și stocul rămân.\')">Șterge furnizorul</button></p></form>'; }

/** Ce se schimba, inainte sa apesi; apoi cat s-a lucrat. */
function mro_furnizor_vezi( int $id, array $f ): void {
	$plan = mro_furnizor_plan_citit( $id ); $s = $plan['schimbari']; $tot = count( $s ) + count( $plan['de_adaugat'] ?? array() );
	if ( ! empty( $plan['inceput'] ) && empty( $plan['gata'] ) ) {
		echo '<div class="cutie"><h2>Se aplică</h2><p><progress max="' . (int) $tot . '" value="' . (int) $plan['poz'] . '"></progress></p><p>' . (int) $plan['poz'] . ' din ' . (int) $tot . '. Dacă închizi pagina, continuă singur.</p>'; mro_panou_forma( 'mro-f-continua', 'mro_furnizor_pas', array( 'id' => $id ) ); echo '<noscript><button class="button">Continuă</button></noscript></form></div><script>setTimeout(()=>document.getElementById("mro-f-continua").submit(),400)</script>'; return;
	}
	if ( ! empty( $plan['gata'] ) ) { echo '<div class="cutie"><h2>Gata</h2><p>S-au schimbat: ' . esc_html( mro_furnizor_pe_scurt( $plan['facut'] ) ) . '.</p><p class="jos"><a class="button" href="' . esc_url( mro_furnizori_url( $id ) ) . '">Înapoi la furnizor</a>' . ( empty( $plan['facut']['noi'] ) ? '' : '<a class="button" href="' . esc_url( admin_url( 'edit.php?post_type=product&post_status=draft' ) ) . '">Vezi ciornele</a>' ) . '</p></div>'; }
	$mari = mro_furnizor_neaprobate( $plan ); $de = array_filter( $s, fn( $x ) => isset( $x['pret'] ) || isset( $x['stoc'] ) || isset( $x['cost'] ) ); $gata = ! empty( $plan['gata'] ); if ( $gata && ! $mari ) { return; } if ( $gata ) { $de = $mari; }
	$pv = count( array_filter( $de, fn( $x ) => isset( $x['pret'] ) ) ); $ps = count( array_filter( $de, fn( $x ) => isset( $x['stoc'] ) ) ); $lim = (float) mro_set( 'furnizori', 'salt' ); mro_panou_forma( 'mro-f-aplica', 'mro_furnizor_aplica', array( 'id' => $id, 'rulare' => $plan['rulare'] ) ); ?>
	<div class="cutie"><h2><?php echo $gata ? 'Prețuri de confirmat' : ( $de ? 'Ce se schimbă' : 'Magazinul e la zi cu fișierul' ); ?></h2>
	<?php if ( ! $gata ) { echo '<p>Fișierul are ' . esc_html( mro_cate( $plan['randuri'], 'rând cu produse', 'rânduri cu produse' ) ) . ', iar ' . (int) $plan['gasite'] . ' sunt și în magazin.' . ( $de ? ' Se schimbă ' . esc_html( mro_cate( $pv, 'preț', 'prețuri' ) ) . ' și ' . esc_html( mro_cate( $ps, 'stoc', 'stocuri' ) ) . '.' : '' ) . '</p>';
		foreach ( array_filter( array( $plan['altul'] ? mro_cate( $plan['altul'], 'produs ține', 'produse țin' ) . ' de alt furnizor și nu se schimbă. Îl alegi din pagina produsului, la Inventar.' : '', $plan['duble'] ? 'În fișier apar de două ori: ' . implode( ', ', array_slice( $plan['duble'], 0, 8 ) ) . ( count( $plan['duble'] ) > 8 ? '…' : '' ) . '. Contează primul rând.' : '', $plan['neintelese'] ? 'Stocuri pe care nu le înțeleg, deci rămân cum sunt: ' . implode( ', ', array_map( fn( $t ) => "„{$t}”", array_slice( array_keys( $plan['neintelese'] ), 0, 6 ) ) ) . '.' : '', $plan['pe_variante'] ? 'Au un singur stoc pentru toate variantele, deci stocul variantelor rămâne cum e: ' . implode( ', ', array_slice( $plan['pe_variante'], 0, 6 ) ) . ( count( $plan['pe_variante'] ) > 6 ? '…' : '' ) . '.' : '' ) ) as $t ) { echo '<p>' . esc_html( $t ) . '</p>'; } }
	if ( $de ) : if ( $mari ) { echo '<p>' . esc_html( 1 === count( $mari ) ? 'Un preț sare' : mro_cate( count( $mari ), '', 'prețuri sar' ) ) . ' cu peste ' . esc_html( (string) $lim ) . '%, deci se schimbă doar dacă ' . ( 1 === count( $mari ) ? 'îl' : 'le' ) . ' bifezi.</p>'; } ?>
		<div class="derulat"><table class="widefat striped stivuit"><thead><tr><th scope="col">Produs</th><th scope="col">Cod</th><th scope="col" class="nr">Preț în magazin</th><?php if ( ! $gata ) { echo '<th scope="col" class="nr">Stoc</th><th scope="col" class="nr">Preț de cumpărare</th>'; } ?></tr></thead><tbody>
		<?php foreach ( array_slice( $de, 0, 300 ) as $x ) { $din = fn( $k, $e ) => isset( $x[ $k ] ) ? ( $x[ $k ][0] ? '<del>' . esc_html( $e( $x[ $k ][0] ) ) . '</del> → ' : '' ) . '<strong>' . esc_html( $e( $x[ $k ][1] ) ) . '</strong>' : ''; $l = get_edit_post_link( wp_get_post_parent_id( $x['id'] ) ?: $x['id'] ); echo '<tr><td>' . ( $l ? '<a href="' . esc_url( $l ) . '">' . esc_html( $x['nume'] ) . '</a>' : esc_html( $x['nume'] ) ) . ( empty( $x['lipsa'] ) ? '' : ' <span class="rosu">nu mai e în fișier</span>' ) . '</td><td class="fara-telefon">' . esc_html( $x['cod'] ) . '</td><td class="nr" data-e="Preț">' . ( isset( $x['mare'] ) ? '<label><input type="checkbox" name="mari[' . (int) $x['id'] . ']" value="1"> ' : '' ) . $din( 'pret', fn( $v ) => mro_furnizor_bani( (float) $v ) ) . ( isset( $x['mare'] ) ? ' <span class="sare">' . ( $x['mare'] > 0 ? '+' : '−' ) . abs( (int) $x['mare'] ) . '%</span></label>' : '' ) . '</td>' . ( $gata ? '' : '<td class="nr" data-e="Stoc">' . $din( 'stoc', 'strval' ) . '</td><td class="nr" data-e="Cumpărare">' . $din( 'cost', fn( $v ) => mro_furnizor_bani( (float) $v ) ) . '</td>' ) . '</tr>'; } // phpcs:ignore ?></tbody></table></div>
		<?php if ( count( $de ) > 300 ) { echo '<p>Aici sunt primele 300 din ' . count( $de ) . '. Se aplică toate.</p>'; } endif;
	if ( $plan['noi'] && ! $gata ) : $n = count( $plan['noi'] ); ?>
		<h2 style="margin-top:1.4em">Nu sunt în magazin</h2><p><?php echo esc_html( mro_cate( $n, 'rând', 'rânduri' ) ); ?> din fișier. Cele bifate se adaugă ca ciorne: poza, categoria și textul le pui tu, apoi le publici.</p>
		<div class="derulat" style="max-height:420px;overflow:auto"><table class="widefat striped"><thead><tr><th scope="col"><input type="checkbox" aria-label="Alege tot" onclick="this.closest('table').querySelectorAll('tbody input').forEach(x=>x.checked=this.checked)" style="margin:0"></th><th scope="col">Denumire</th><th scope="col">Cod</th><th scope="col" class="nr">Stoc</th></tr></thead><tbody>
		<?php foreach ( array_slice( $plan['noi'], 0, 1000 ) as $i => $x ) { echo '<tr><td><input type="checkbox" id="mro-nou-' . (int) $i . '" name="nou[' . (int) $i . ']" value="1"></td><td><label for="mro-nou-' . (int) $i . '">' . esc_html( $x['nume'] ?: '–' ) . '</label></td><td>' . esc_html( $x['cod'] ?: $x['ean'] ) . '</td><td class="nr">' . esc_html( mro_foaie_text( $x['stoc'] ?? '' ) ) . '</td></tr>'; } ?></tbody></table></div>
	<?php if ( $n > 1000 ) { echo '<p>Aici sunt primele 1.000. După ce le adaugi, apar următoarele.</p>'; } endif; ?>
		<p class="jos"><?php if ( $s || $plan['noi'] ) { echo '<button class="button button-primary">' . esc_html( $gata ? 'Schimbă prețurile bifate' : 'Aplică în magazin' ) . '</button>' . ( $gata ? '<button class="button" name="fara" value="1">Lasă prețurile cum sunt</button>' : '' ); } ?><a class="button" href="<?php echo esc_url( mro_furnizori_url( $id ) ); ?>">Înapoi la coloane</a></p></div></form>
	<?php
}

/** Ce vine din formulare. */
function mro_furnizori_porneste_pagina(): void {
	add_action( 'admin_menu', fn() => add_submenu_page( 'magazin-ro', 'Furnizori', 'Furnizori', 'manage_woocommerce', 'mro-furnizori', 'mro_furnizori_pagina' ), 14 );
	$pe = fn( string $a, callable $f ) => mro_panou_actiune( $a, function () use ( $f ) { $id = absint( mro_cere( 'id' ) ); return $f( isset( mro_furnizori()[ $id ] ) ? $id : 0 ); } );
	$link = fn() => esc_url_raw( trim( (string) wp_unslash( $_POST['link'] ?? '' ) ), array( 'http', 'https' ) ); // phpcs:ignore
	// Fisierul urcat sau, daca nu e unul, cel de la link. Intoarce '' ori ce nu a mers.
	$adu = function ( int $id ) use ( $link ): string {
		if ( $l = $link() ) { mro_furnizor_scrie( $id, array( 'link' => $l ) ); } list( $t, $e ) = mro_panou_fisier( 'fisier' ); // phpcs:ignore
		return $e ?: ( $t ? mro_furnizor_pune( $id, $t ) : ( $l ? mro_furnizor_adu( $id ) : 'Alege un fișier sau scrie linkul către el.' ) );
	};
	$pe( 'mro_furnizor_nou', function () use ( $adu ) {
		$n = mb_substr( mro_cere( 'nume' ), 0, 80 ); if ( '' === $n ) { mro_panou_spune( 'Scrie numele furnizorului.' ); return mro_furnizori_url(); } $id = 1 + (int) max( array( 0, (int) get_option( 'mro_furnizori_ultim' ), ...array_keys( mro_furnizori() ) ) ); update_option( 'mro_furnizori_ultim', $id, false ); mro_furnizor_scrie( $id, array( 'nume' => $n ) );
		$e = $adu( $id ); if ( $e ) { mro_panou_spune( $e ); } return mro_furnizori_url( $id );
	} );
	$pe( 'mro_furnizor_fisier', function ( $id ) use ( $adu ) { if ( ! $id ) { return mro_furnizori_url(); } $e = $adu( $id ); $f = mro_furnizori()[ $id ]; $bine = ! $e; if ( $bine && ! empty( $f['coloane'] ) ) { try { mro_furnizor_unde( $f['coloane'], mro_foaie_inceput( mro_furnizor_cale( $id ), (string) ( $f['foaie'] ?? '' ) ) ); } catch ( MRO_Fisier_Gresit $x ) { return mro_furnizori_url( $id ); } } mro_panou_spune( $e ?: 'Am adus fișierul.', $bine ); return mro_furnizori_url( $id ); } ); // coloana lipsa o spune chiar pagina
	$pe( 'mro_furnizor_vezi', function ( $id ) {
		if ( ! $id ) { return mro_furnizori_url(); } $cap = absint( mro_cere( 'cap' ) ); $foaie = mro_cere( 'foaie' ); $col = array(); $nr = fn( string $k ) => preg_replace( '/[^\d.]/', '', str_replace( ',', '.', sanitize_text_field( wp_unslash( $_POST['reg'][ $k ] ?? '' ) ) ) ); // phpcs:ignore
		$ales = array_filter( array_map( 'sanitize_key', (array) wp_unslash( $_POST['col'] ?? array() ) ), fn( $r ) => isset( mro_furnizor_roluri()[ $r ] ) ); if ( count( $ales ) !== count( array_unique( $ales ) ) ) { $d = array_diff_assoc( $ales, array_unique( $ales ) ); mro_panou_spune( 'Ai ales „' . mro_furnizor_roluri()[ reset( $d ) ] . '” la două coloane. Lasă-l doar la una.' ); return mro_furnizori_url( $id ); } // phpcs:ignore
		if ( ! array_intersect( $ales, array( 'cod', 'ean' ) ) ) { mro_panou_spune( 'Alege coloana cu codul produsului sau cu codul de bare: după ea se recunosc produsele.' ); return mro_furnizori_url( $id ); }
		try {
			$r = mro_foaie_inceput( mro_furnizor_cale( $id ), $foaie ); $antet = array_map( 'mro_furnizor_curat', $r[ $cap ] ?? array() ); foreach ( $ales as $i => $rol ) { $n = trim( mro_foaie_text( $r[ $cap ][ $i ] ?? '' ) ); $col[ $rol ] = $cap && '' !== $n && '' !== $antet[ $i ] ? array( 'nume' => $n, 'a_cata' => (int) array_search( (int) $i, array_keys( $antet, $antet[ $i ], true ), true ) ) : array( 'i' => (int) $i ); }
			if ( count( array_filter( $col, fn( $c ) => isset( $c['i'] ) ) ) % count( $col ) ) { mro_panou_spune( 'O coloană aleasă nu are nume în fișier. Scrie-i unul în Excel sau alege „nu sunt” la numele coloanelor.' ); return mro_furnizori_url( $id ); }
			$f = mro_furnizori()[ $id ]; mro_furnizor_scrie( $id, array( 'foaie' => $foaie, 'coloane' => $col, 'reguli' => array( 'adaos' => $nr( 'adaos' ), 'curs' => $nr( 'curs' ), 'rotunjire' => isset( mro_furnizor_rotunjiri()[ $_POST['reg']['rotunjire'] ?? '' ] ) ? sanitize_key( $_POST['reg']['rotunjire'] ) : '', 'lipsa' => 'stoc0' === ( $_POST['reg']['lipsa'] ?? '' ) ? 'stoc0' : '', 'zilnic' => (int) ( ! empty( $_POST['reg']['zilnic'] ) && ! empty( $f['link'] ) ) ) ) ); // phpcs:ignore
			mro_furnizor_plan( $id );
		} catch ( MRO_Fisier_Gresit $e ) { mro_panou_spune( $e->getMessage() ); return mro_furnizori_url( $id ); }
		return mro_furnizori_url( $id, '&vezi=1' );
	} );
	$pe( 'mro_furnizor_aplica', function ( $id ) {
		$plan = $id ? mro_furnizor_plan_citit( $id ) : array(); if ( ! $plan || mro_cere( 'rulare' ) !== $plan['rulare'] || ( ! empty( $plan['inceput'] ) && empty( $plan['gata'] ) ) ) { mro_panou_spune( 'Între timp a venit alt fișier. Uită-te încă o dată la schimbări.' ); return mro_furnizori_url( $id, $id ? '&vezi=1' : '' ); }
		$mari = mro_cere( 'fara' ) ? array() : array_map( 'intval', array_keys( (array) ( $_POST['mari'] ?? array() ) ) ); $noi = array_keys( (array) ( $_POST['nou'] ?? array() ) ); // phpcs:ignore
		// La confirmarea preturilor sarite, restul listei s-a facut deja: stocul de atunci nu se mai scrie peste cel de acum.
		if ( ! empty( $plan['gata'] ) ) { $plan['schimbari'] = array_values( array_map( fn( $x ) => array_diff_key( $x, array( 'stoc' => 1, 'cost' => 1, 'leaga' => 1 ) ), mro_furnizor_neaprobate( $plan ) ) ); $noi = array(); }
		mro_furnizor_incepe( $id, array_diff_key( $plan, array( 'gata' => 1, 'noaptea' => 1 ) ), $mari, $noi ); as_schedule_single_action( time() + MINUTE_IN_SECONDS, 'mro_furnizor_continua', array( $id ), 'magazin-ro' ); // termina ea, daca inchizi pagina
		if ( function_exists( 'mro_jurnal' ) ) { $n = fn( $k ) => count( array_filter( $plan['schimbari'], fn( $x ) => isset( $x[ $k ] ) && ( 'pret' !== $k || ! isset( $x['mare'] ) || in_array( $x['id'], $mari, true ) ) ) ); mro_jurnal( 'produs', 0, 'Fișierul de la ' . mro_furnizori()[ $id ]['nume'] . ': ' . mro_furnizor_pe_scurt( array( 'preturi' => $n( 'pret' ), 'stocuri' => $n( 'stoc' ), 'costuri' => $n( 'cost' ), 'noi' => count( $noi ) ) ) ); }
		mro_furnizor_lucreaza( $id, 12 ); return mro_furnizori_url( $id, '&vezi=1' );
	} );
	$pe( 'mro_furnizor_pas', function ( $id ) { if ( $id ) { mro_furnizor_lucreaza( $id, 12 ); } return mro_furnizori_url( $id, '&vezi=1' ); } );
	$pe( 'mro_furnizor_sterge', function ( $id ) { if ( $id ) { $n = mro_furnizori()[ $id ]['nume']; mro_furnizor_sterge( $id ); mro_panou_spune( "Am șters furnizorul $n. Produsele au rămas.", true ); } return mro_furnizori_url(); } );
}
