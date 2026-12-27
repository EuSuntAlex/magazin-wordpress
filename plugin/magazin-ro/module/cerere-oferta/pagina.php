<?php
/** Magazin > Cereri de ofertă: lista si pagina unei cereri, unde magazinul pune preturile si trimite oferta. */
defined( 'ABSPATH' ) || exit;
if ( function_exists( 'mro_oferte_pagina' ) ) { return; }

function mro_oferte_pagina( array $lista ): void { $r = mro_oferta( absint( mro_cere( 'id' ) ), true ); $r ? mro_oferte_una( $r ) : mro_oferte_lista( $lista ); }

function mro_oferte_lista( array $l ): void {
	global $wpdb; $t = $wpdb->prefix . 'mro_oferte'; $s = mro_cere( 'stare' ); $s = isset( mro_oferta_stari()[ $s ] ) ? $s : ''; $pag = max( 1, absint( mro_cere( 'pag' ) ) ); $azi = wp_date( 'Y-m-d' );
	$unde = array( '' => '1=1', 'trimisa' => "stare = 'trimisa' AND ( pana IS NULL OR pana >= '$azi' )", 'expirata' => "stare = 'trimisa' AND pana < '$azi'", 'veche' => "stare = ''" )[ $s ] ?? "stare = '$s'"; $n = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $t WHERE $unde" ); $noi = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $t WHERE stare = 'noua'" ); // phpcs:ignore
	mro_panou_stil( '.mro-p .filtre{display:flex;flex-wrap:wrap;gap:6px 14px;margin:14px 0}.mro-p .filtre a[aria-current]{font-weight:600;color:#1d2327;text-decoration:none}.mro-p td .stare-noua{font-weight:600;color:#b32d2e}@media(max-width:782px){.mro-p .filtre a{padding:6px 0}}' );
	echo '<div class="wrap mro-p"><h1 class="wp-heading-inline">Cereri de ofertă</h1> <a class="page-title-action" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=mro_csv&tabel=oferte' ), 'mro_lista' ) ) . '">Descarcă CSV</a><hr class="wp-header-end">'; mro_panou_mesaj(); echo '<nav class="filtre" aria-label="Starea cererii">';
	foreach ( array( '' => 'Toate' ) + array_diff_key( mro_oferta_stari(), $wpdb->get_var( "SELECT id FROM $t WHERE stare = '' LIMIT 1" ) ? array() : array( 'veche' => 1 ) ) as $k => $e ) { echo '<a href="' . esc_url( mro_oferta_panou() . ( $k ? "&stare=$k" : '' ) ) . '"' . ( $k === $s ? ' aria-current="page"' : '' ) . '>' . esc_html( $e . ( 'noua' === $k && $noi ? " ($noi)" : '' ) ) . '</a>'; } echo '</nav>'; // phpcs:ignore
	$x = $wpdb->get_results( "SELECT * FROM $t WHERE $unde ORDER BY id DESC LIMIT 50 OFFSET " . 50 * ( $pag - 1 ) ); if ( ! $x ) { echo '<p>' . ( $s ? 'Nicio cerere aici.' : 'Încă nu ai primit nicio cerere.' ) . '</p></div>'; return; } // phpcs:ignore
	echo '<table class="widefat striped stivuit"><thead><tr><th scope="col">Cererea</th><th scope="col">Client</th><th scope="col">Ce cere</th><th scope="col">Oferta</th><th scope="col">Stare</th></tr></thead><tbody>';
	foreach ( $x as $r ) {
		$r->linii = mro_oferta_linii( $r->linii ); $st = mro_oferta_stare( $r ); $are = $r->trimis || 'comanda' === $st; $c = 'comanda' === $st ? wc_get_order( (int) $r->comanda ) : null;
		echo '<tr><td><a href="' . esc_url( mro_oferta_panou( (int) $r->id ) ) . '"><strong>#' . (int) $r->id . '</strong></a><br>' . esc_html( mro_data_gmt( $r->creat, 'j M Y, H:i' ) ) . '</td><td>' . ( $r->firma ? '<strong>' . esc_html( $r->firma ) . '</strong><br>' : '' ) . esc_html( $r->nume ) . '<br><a href="mailto:' . esc_attr( $r->email ) . '">' . esc_html( $r->email ) . '</a></td><td>' . esc_html( mro_oferta_rezumat( $r->linii ) ) . '</td><td data-e="Oferta:">' . ( $are ? mro_lei( array_sum( array_filter( array( mro_oferta_suma( $r )[0], mro_oferta_suma( $r )[2] ) ) ) ) : '–' ) . '</td><td data-e="Stare:"><span class="stare-' . esc_attr( $st ) . '">' . esc_html( mro_oferta_stari()[ $st ] ) . '</span>' . ( 'trimisa' === $st ? '<br>până pe ' . esc_html( mro_oferta_pana( $r ) ) : ( $c ? '<br><a href="' . esc_url( $c->get_edit_order_url() ) . '">comanda ' . esc_html( $c->get_order_number() ) . '</a>' : '' ) ) . '</td></tr>'; // phpcs:ignore
	}
	echo '</tbody></table>' . ( $n > 50 ? '<div class="tablenav"><div class="tablenav-pages">' . paginate_links( array( 'base' => add_query_arg( 'pag', '%#%' ), 'format' => '', 'current' => $pag, 'total' => (int) ceil( $n / 50 ) ) ) . '</div></div>' : '' ) . '</div>'; // phpcs:ignore
}

function mro_oferte_una( object $r ): void {
	$st = mro_oferta_stare( $r ); $gata = 'comanda' === $st; $f = (bool) $r->fara_tva; $tr = null === $r->transport ? '' : ( (float) $r->transport > 0 ? 'suma' : 'zero' ); $nr = fn( ?float $x ) => null === $x ? '' : str_replace( '.', ',', (string) round( $x, 2 ) ); wp_enqueue_script( 'wc-enhanced-select' ); wp_enqueue_style( 'woocommerce_admin_styles' );
	mro_panou_stil( '.mro-p .linii input[type=number]{width:90px}.mro-p .linii input[type=text]{width:110px;text-align:right}.mro-p .linii td{vertical-align:middle;white-space:normal}.mro-p .linii small{color:#50575e}.mro-p .linii small.rosu{color:#b32d2e}.mro-p .oferta-tot{font-size:1.1em}.mro-p .adauga .select2-container{min-width:min(100%,440px)}.mro-p .link{width:100%;max-width:640px}@media(max-width:782px){.mro-p .linii td{padding:4px 0}.mro-p .linii td:first-child a{font-weight:600}.mro-p .linii small{font-size:13px}.mro-p .jos .button{min-height:40px}}' );
	$c = $gata ? wc_get_order( (int) $r->comanda ) : null; ?>
<div class="wrap mro-p"><h1 class="wp-heading-inline">Cererea de ofertă #<?php echo (int) $r->id; ?></h1> <a class="page-title-action" href="<?php echo esc_url( mro_oferta_panou() ); ?>">Toate cererile</a><hr class="wp-header-end">
	<?php mro_panou_mesaj(); ?>
	<p><strong><?php echo esc_html( mro_oferta_stari()[ $st ] ); ?></strong><?php echo $r->trimis ? ', trimisă pe ' . esc_html( mro_data_gmt( $r->trimis, 'j F Y, H:i' ) ) : ''; echo in_array( $st, array( 'trimisa', 'expirata' ), true ) ? ', valabilă până pe ' . esc_html( mro_oferta_pana( $r ) ) : ''; echo $c ? '. <a href="' . esc_url( $c->get_edit_order_url() ) . '">Vezi comanda ' . esc_html( $c->get_order_number() ) . '</a>' : ''; // phpcs:ignore ?></p>
	<div class="cutie"><h2>Clientul</h2><p><?php echo $r->firma ? '<strong>' . esc_html( $r->firma ) . '</strong>' . ( $r->cui ? ', CUI ' . esc_html( $r->cui ) : '' ) . '<br>' : ''; echo esc_html( $r->nume ) . '<br><a href="mailto:' . esc_attr( $r->email ) . '">' . esc_html( $r->email ) . '</a>' . ( $r->telefon ? '<br><a href="tel:' . esc_attr( preg_replace( '/[^\d+]/', '', $r->telefon ) ) . '">' . esc_html( $r->telefon ) . '</a>' : '' ); // phpcs:ignore ?></p><?php echo $r->mesaj ? '<p>„' . nl2br( esc_html( $r->mesaj ) ) . '”</p>' : ''; // phpcs:ignore ?><p class="sters">Primită pe <?php echo esc_html( mro_data_gmt( $r->creat, 'j F Y, H:i' ) ); ?>.</p></div>
	<?php mro_panou_forma( 'mro-oferta', 'mro_oferta_salveaza', array( 'id' => $r->id ) ); ?>
	<fieldset<?php disabled( $gata ); ?>><div class="cutie"><h2>Produse și prețuri</h2>
		<p><label><input type="checkbox" name="fara_tva" value="1" <?php checked( $f ); ?>> Scriu prețurile fără TVA</label></p>
		<table class="widefat stivuit linii"><thead><tr><th scope="col">Produs</th><th scope="col">Bucăți</th><th scope="col">Preț pe bucată (lei)</th><th scope="col">Total</th><th scope="col">Scoate</th></tr></thead><tbody>
		<?php foreach ( $r->linii as $i => $l ) : $p = wc_get_product( $l['p'] ) ?: null; $cote = mro_oferta_cote( $p ); $acum = $p ? mro_oferta_pret_acum( $p, (int) $r->client ) : null; $x = $l['pret'] ?? $acum; ?>
			<tr data-cota="<?php echo esc_attr( (string) array_sum( array_column( $cote, 'rate' ) ) ); ?>" data-acum="<?php echo esc_attr( (string) $acum ); ?>"><td><?php echo $p ? '<a href="' . esc_url( (string) get_edit_post_link( $p->get_parent_id() ?: $p->get_id(), 'raw' ) ) . '">' . esc_html( $p->get_name() ) . '</a>' : esc_html( $l['nume'] ); // phpcs:ignore ?><br><small><?php echo esc_html( ! $p ? 'Produsul nu mai există. Scoate-l.' : ( $p->is_type( 'variable' ) ? 'Fără variantă aleasă. Scoate-l și adaugă varianta potrivită.' : ( null === $acum ? 'Fără preț în magazin' : 'Preț în magazin: ' . mro_lei( $acum ) ) . ( $p->managing_stock() ? ', ' . (int) $p->get_stock_quantity() . ' în stoc' : ( $p->is_in_stock() ? '' : ', stoc epuizat' ) ) ) ); ?></small><?php echo $p && ! $gata && ( $p->managing_stock() ? ! $p->backorders_allowed() && $p->get_stock_quantity() < $l['q'] : ! $p->is_in_stock() ) ? '<br><small class="rosu">Nu ai atâtea în stoc. Clientul le poate comanda oricum, la prețul din ofertă.</small>' : ''; ?></td>
				<td data-e="Bucăți:"><input type="number" name="q[<?php echo (int) $i; ?>]" min="1" max="99999" value="<?php echo (int) $l['q']; ?>" aria-label="Bucăți"></td><td data-e="Preț pe bucată (lei):"><input type="text" inputmode="decimal" name="pret[<?php echo (int) $i; ?>]" value="<?php echo esc_attr( $nr( null === $x ? null : ( $f ? mro_oferta_net( $x, $cote ) : $x ) ) ); ?>" aria-label="Preț pe bucată"></td><td data-e="Total:" data-total></td><td data-e="Scoate:"><input type="checkbox" name="scoate[<?php echo (int) $i; ?>]" value="1" aria-label="Scoate produsul"></td></tr>
		<?php endforeach; ?></tbody></table>
		<p class="oferta-tot" aria-live="polite" data-tot></p>
		<p class="jos" data-doar-js hidden><label for="mro-of-proc">Reducere la toate, din prețul din magazin (%)</label><input type="text" inputmode="decimal" id="mro-of-proc" style="width:70px"><button type="button" class="button" data-proc>Pune</button></p>
		<p class="adauga"><label for="mro-of-adauga">Adaugă un produs</label><br><select id="mro-of-adauga" name="adauga" class="wc-product-search" data-placeholder="Caută după nume sau cod" data-action="woocommerce_json_search_products_and_variations" data-allow_clear="true" style="width:min(100%,440px)"><option value=""></option></select> <button class="button" name="ce" value="salveaza">Adaugă</button></p></div>
	<div class="cutie"><h2>Condiții</h2>
		<div class="camp"><label for="mro-of-tr">Transport</label><select id="mro-of-tr" name="transport_fel"><option value="">Ca pe site</option><option value="zero"<?php selected( $tr, 'zero' ); ?>>Gratuit</option><option value="suma"<?php selected( $tr, 'suma' ); ?>>O sumă fixă</option></select><small>Prețul convenit e valabil cât timp clientul comandă doar produsele din ofertă.</small></div>
		<div class="camp" data-suma><label for="mro-of-trs">Transport, cu TVA (lei)</label><input type="text" inputmode="decimal" id="mro-of-trs" name="transport" value="<?php echo esc_attr( 'suma' === $tr ? $nr( (float) $r->transport ) : '' ); ?>"></div>
		<div class="camp"><label for="mro-of-pana">Valabilă până pe</label><input type="date" id="mro-of-pana" name="pana" min="<?php echo esc_attr( wp_date( 'Y-m-d' ) ); ?>" value="<?php echo esc_attr( $r->pana && 'expirata' !== $st ? $r->pana : wp_date( 'Y-m-d', time() + max( 1, (int) mro_set( 'cerere-oferta', 'zile' ) ) * DAY_IN_SECONDS ) ); ?>"></div>
		<div class="camp"><label for="mro-of-nota">Mesaj pentru client</label><textarea id="mro-of-nota" name="nota" rows="4" maxlength="2000"><?php echo esc_textarea( $r->nota ); ?></textarea><small>Apare în email și pe pagina ofertei<?php echo $r->limba && 'ro' !== $r->limba ? '. Clientul a scris din magazinul în limba ' . esc_html( $r->limba ) . ', iar mesajul nu se traduce' : ''; ?>.</small></div></div>
	<?php if ( ! $gata ) : ?><p class="jos"><button class="button button-primary" name="ce" value="trimite"><?php echo $r->trimis ? 'Trimite din nou oferta' : 'Trimite oferta pe email'; ?></button> <button class="button" name="ce" value="salveaza">Salvează</button> <button class="button" name="ce" value="comanda">Fă comanda acum</button> <?php echo 'inchisa' === $st ? '' : '<button class="button-link" name="ce" value="inchide">Închide cererea</button>'; ?></p>
	<p class="sters">„Fă comanda acum” e pentru clientul care acceptă la telefon: comanda se face cu prețurile de aici și așteaptă plata.</p><?php endif; ?></fieldset></form>
	<?php if ( 'trimisa' === $st ) : ?><div class="cutie"><h2>Linkul clientului</h2><p>E în emailul trimis. Îl poți da și pe WhatsApp.</p><p><label class="screen-reader-text" for="mro-of-link">Linkul ofertei</label><input type="text" class="link" id="mro-of-link" readonly onfocus="this.select()" value="<?php echo esc_attr( mro_oferta_url( $r ) ); ?>"></p></div><?php endif; ?>
</div>
<script>(function(){const f=document.getElementById('mro-oferta');if(!f)return;const n=x=>{x=String(x).trim();if(x.includes(','))x=x.replace(/\./g,'').replace(',','.');return parseFloat(x)},lei=x=>x.toLocaleString('ro-RO',{minimumFractionDigits:2,maximumFractionDigits:2})+' lei',sc=x=>String(Math.round(x*100)/100).replace('.',','),tva=f.elements.fara_tva,r=[...f.querySelectorAll('.linii tbody tr')],cota=x=>1+(+x.dataset.cota||0)/100;
function tot(){let t=0,net=0;r.forEach(x=>{const p=n(x.querySelector('[name^=pret]').value),q=+x.querySelector('[name^=q]').value||0,s=x.querySelector('[name^=scoate]').checked,b=isNaN(p)?0:Math.round(p*(tva.checked?cota(x):1)*q*100)/100;x.style.opacity=s?.5:1;x.querySelector('[data-total]').textContent=isNaN(p)||s?'':lei(b);if(!s){t+=b;net+=b/cota(x)}});f.querySelector('[data-tot]').textContent='Total produse: '+lei(t)+' cu TVA, '+lei(net)+' fără TVA'}
tva.addEventListener('change',()=>{r.forEach(x=>{const i=x.querySelector('[name^=pret]'),p=n(i.value);if(!isNaN(p))i.value=sc(tva.checked?p/cota(x):p*cota(x))});tot()});
f.querySelector('[data-doar-js]').hidden=false;f.querySelector('[data-proc]').addEventListener('click',()=>{const p=n(document.getElementById('mro-of-proc').value);if(isNaN(p)||p<0||p>=100)return;r.forEach(x=>{const a=+x.dataset.acum;if(a)x.querySelector('[name^=pret]').value=sc(a*(1-p/100)/(tva.checked?cota(x):1))});tot()});
const s=()=>{f.querySelector('[data-suma]').hidden=f.elements.transport_fel.value!=='suma'};f.elements.transport_fel.addEventListener('change',s);s();f.addEventListener('input',tot);tot()})()</script><style>.mro-p [hidden]{display:none!important}</style>
	<?php
}

/** Ce e scris in formular, gata de salvat, sau ce lipseste. Cand oferta pleaca la client, fiecare produs trebuie sa aiba pret si varianta. */
function mro_oferta_din_formular( object $r, bool $pleaca ) {
	$f = (bool) mro_cere( 'fara_tva' ); $citeste = fn( string $c ) => is_array( $_POST[ $c ] ?? null ) ? array_map( fn( $x ) => is_scalar( $x ) ? sanitize_text_field( (string) $x ) : '', wp_unslash( $_POST[ $c ] ) ) : array(); $q = $citeste( 'q' ); $pr = $citeste( 'pret' ); $s = $citeste( 'scoate' ); $l = array(); // phpcs:ignore
	foreach ( $r->linii as $i => $x ) {
		if ( ! empty( $s[ $i ] ) ) { continue; } $p = wc_get_product( $x['p'] ) ?: null; $n = mro_oferta_nume( $x ); $v = '' === trim( $pr[ $i ] ?? '' ) ? null : mro_numar( $pr[ $i ] );
		if ( '' !== trim( $pr[ $i ] ?? '' ) && ( null === $v || $v < 0 ) ) { return new WP_Error( 'pret', "Prețul pentru „{$n}” nu e un număr." ); }
		if ( $pleaca && ! $p ) { return new WP_Error( 'produs', "„{$n}” nu mai există în magazin. Bifează „Scoate” la el." ); } if ( $pleaca && $p->is_type( 'variable' ) ) { return new WP_Error( 'varianta', "„{$n}” nu are varianta aleasă. Bifează „Scoate” la el și adaugă varianta potrivită." ); }
		if ( $pleaca && in_array( '', $p->is_type( 'variation' ) ? $p->get_variation_attributes() : array(), true ) ) { return new WP_Error( 'varianta', "„{$n}” acoperă mai multe valori dintr-un atribut, deci nu știu ce să pun în coș. Fă în produs câte o variantă pentru fiecare." ); }
		if ( $pleaca && ! $v ) { return new WP_Error( 'pret', "Scrie prețul pentru „{$n}”." ); }
		// Pretul se tine cu TVA. Daca nu s-a schimbat nimic, ramane cel salvat, cu toate zecimalele lui.
		$k = 1 + array_sum( array_column( mro_oferta_cote( $p ), 'rate' ) ) / 100; $nou = null === $v ? null : round( $f ? $v * $k : $v, 4 ); if ( null !== $nou && null !== $x['pret'] && abs( round( $f ? $x['pret'] / $k : $x['pret'], 2 ) - $v ) < 0.0001 ) { $nou = $x['pret']; }
		$l[] = array( 'p' => $x['p'], 'q' => min( 99999, max( 1, absint( $q[ $i ] ?? $x['q'] ) ) ), 'nume' => $x['nume'], 'pret' => $nou );
	}
	$a = wc_get_product( absint( mro_cere( 'adauga' ) ) ); if ( $a && mro_oferta_se_poate( $a ) ) { $l[] = array( 'p' => $a->get_id(), 'q' => 1, 'nume' => $a->get_name( 'edit' ), 'pret' => mro_oferta_pret_acum( $a, (int) $r->client ) ); }
	if ( ! $l ) { return new WP_Error( 'gol', 'Oferta trebuie să aibă cel puțin un produs. Dacă nu mai e nevoie de ea, închide cererea.' ); }
	$t = mro_cere( 'transport_fel' ); $tr = 'zero' === $t ? 0.0 : ( 'suma' === $t ? mro_numar( mro_cere( 'transport' ) ) : null ); if ( 'suma' === $t && ( null === $tr || $tr < 0 ) ) { return new WP_Error( 'transport', 'Scrie cât costă transportul.' ); }
	$d = mro_cere( 'pana' ); $d = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $d ) ? $d : null; if ( $pleaca && ( ! $d || $d < wp_date( 'Y-m-d' ) ) ) { return new WP_Error( 'pana', 'Alege până când e valabilă oferta: azi sau mai târziu.' ); }
	return array( 'linii' => $l, 'fara_tva' => (int) $f, 'transport' => $tr, 'pana' => $d, 'nota' => mb_substr( sanitize_textarea_field( wp_unslash( $_POST['nota'] ?? '' ) ), 0, 2000 ) ); // phpcs:ignore
}

/** Butoanele de sub oferta. Da adresa la care se merge. */
function mro_oferta_apasat( object $r ): string {
	$id = (int) $r->id; $u = mro_oferta_panou( $id ); $ce = mro_cere( 'ce' );
	if ( 'comanda' === $r->stare ) { mro_panou_spune( 'Oferta e deja comandată. Schimbările se fac în comandă.' ); return $u; }
	if ( 'inchide' === $ce ) { mro_oferta_scrie( $id, array( 'stare' => 'inchisa' ) ); mro_panou_spune( 'Am închis cererea. Linkul trimis clientului nu mai merge.', true ); return mro_oferta_panou(); }
	$x = mro_oferta_din_formular( $r, 'salveaza' !== $ce ); if ( is_wp_error( $x ) ) { mro_panou_spune( $x->get_error_message() ); return $u; }
	if ( 'trimite' === $ce ) {
		$r = mro_oferta_scrie( $id, $x + array( 'stare' => 'trimisa', 'trimis' => current_time( 'mysql', true ) ) ); $ok = mro_oferta_trimite_email( $r );
		mro_panou_spune( $ok ? "Am trimis oferta la $r->email." : "Emailul către $r->email nu a plecat, dar oferta e gata: trimite clientului linkul de mai jos.", $ok ); return $u;
	}
	$r = mro_oferta_scrie( $id, $x + ( 'inchisa' === $r->stare ? array( 'stare' => $r->trimis ? 'trimisa' : 'noua' ) : array() ) ); if ( 'comanda' === $ce ) { $o = mro_oferta_comanda( $r ); if ( ! $o ) { mro_panou_spune( 'Clientul tocmai a comandat din oferta asta, din site.' ); } return $o ? $o->get_edit_order_url() : $u; }
	mro_panou_spune( 'Am salvat.' . ( 'trimisa' === $r->stare ? ' Oferta e deja la client: prețurile noi se văd din linkul lui.' : '' ), true ); return $u;
}

function mro_oferte_porneste_pagina(): void {
	mro_panou_actiune( 'mro_oferta_salveaza', function () {
		$id = absint( mro_cere( 'id' ) ); if ( ! mro_oferta( $id ) ) { return mro_oferta_panou(); } $z = "mro_oferta_$id";
		if ( ! mro_zavor( $z, 60 ) ) { if ( mro_zavor_rand( $z, 60 ) ) { mro_descuie( $z ); } return mro_oferta_panou( $id ); } // apasat de doua ori: al doilea doar asteapta, apoi arata ce a facut primul
		try { return mro_oferta_apasat( mro_oferta( $id, true ) ); } finally { mro_descuie( $z ); }
	} );
}
