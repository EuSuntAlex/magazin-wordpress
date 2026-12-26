<?php
/** Magazin > Colete refuzate: numerele de telefon cu refuzuri, ce se pune la socoteala si pana cand e oprit rambursul. */
defined( 'ABSPATH' ) || exit;
if ( function_exists( 'mro_refuz_pagina' ) ) { return; }

function mro_refuz_url( string $x = '' ): string { return admin_url( "admin.php?page=mro-colete-refuzate$x" ); }

/** Randurile unui numar, fiecare cu butonul lui. */
function mro_refuz_celula( array $l ): string {
	$h = ''; $b = fn( $n, $r, $t ) => '<button class="button-link" name="' . $n . '" value="' . (int) $r->id . '">' . $t . '</button>';
	foreach ( $l as $r ) {
		$zi = mro_data_gmt( $r->cand, 'j M Y' ); $o = $r->comanda ? wc_get_order( (int) $r->comanda ) : null; $nr = $o ? '<a href="' . esc_url( $o->get_edit_order_url() ) . '">#' . esc_html( $o->get_order_number() ) . '</a>' : '';
		$h .= '<li>' . ( 'mana' === $r->fel ? 'oprit de tine pe ' . esc_html( $zi ) : ( $nr ? "comanda $nr, " : '' ) . esc_html( $zi ) ) . ( (int) $r->socotit ? ' ' . ( 'mana' === $r->fel ? '' : $b( 'scoate', $r, 'Nu-l pune la socoteală' ) ) : ' <span class="sters">nu se numără</span> ' . $b( 'pune', $r, 'Pune-l la loc' ) ) . '</li>';
	}
	return "<ul class=\"refuzuri\">$h</ul>";
}

function mro_refuz_pagina(): void {
	global $wpdb; $t = $wpdb->prefix . 'mro_refuzuri'; $cate = mro_refuz_prag(); $luni = mro_refuz_luni(); $de_la = gmdate( 'Y-m-d H:i:s', (int) strtotime( "-$luni months" ) ); $c = substr( (string) preg_replace( '/\D/', '', mro_cere( 'cauta' ) ), -9 );
	$w = $wpdb->prepare( 'cand>%s AND telefon LIKE %s', $de_la, '%' . $wpdb->esc_like( ltrim( $c, '0' ) ) . '%' ); $tot = (int) $wpdb->get_var( "SELECT COUNT(DISTINCT telefon) FROM $t WHERE $w" ); $pag = min( max( 1, absint( mro_cere( 'pag' ) ) ), max( 1, (int) ceil( $tot / 50 ) ) ); // phpcs:ignore
	$l = $wpdb->get_col( "SELECT telefon FROM $t WHERE $w GROUP BY telefon ORDER BY MAX(cand) DESC, telefon LIMIT 50 OFFSET " . ( 50 * ( $pag - 1 ) ) ); $o_data = 1 === $cate ? 'După un colet refuzat' : 'După ' . mro_cate( $cate, 'colet refuzat', 'colete refuzate' ); // phpcs:ignore
	mro_panou_stil( '.mro-p .refuzuri{margin:0}.mro-p .refuzuri li{margin:0 0 4px}.mro-p .refuzuri li:last-child{margin:0}.mro-p .refuzuri .button-link{margin-left:6px}.mro-p td{vertical-align:top}@media(max-width:782px){.mro-p .stivuit .button{margin-top:6px;min-height:40px}.mro-p .refuzuri .button-link{min-height:32px;margin-left:0}}' ); ?>
<div class="wrap mro-p"><h1 class="wp-heading-inline">Colete refuzate</h1><hr class="wp-header-end">
	<?php mro_panou_mesaj(); ?>
	<div class="cutie"><h2>Numere de telefon</h2><p><?php echo esc_html( $cate ? "$o_data în " . mro_cate( $luni, 'lună', 'luni' ) . ', plata la livrare dispare pentru acel număr. Clientul poate comanda în continuare, cu altă plată. Refuzurile mai vechi se șterg singure.' : 'Magazinul nu oprește singur rambursul nimănui. Poți opri tu un număr, mai jos.' ); ?> <a href="<?php echo esc_url( admin_url( 'admin.php?page=magazin-ro#modul-colete-refuzate' ) ); ?>">Schimbă regula</a></p>
	<?php if ( $tot > 10 || '' !== $c ) : ?><form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="jos" style="margin:0 0 12px"><input type="hidden" name="page" value="mro-colete-refuzate"><label class="screen-reader-text" for="mro-cr-cauta">Caută un telefon</label><input type="search" id="mro-cr-cauta" name="cauta" value="<?php echo esc_attr( mro_cere( 'cauta' ) ); ?>" placeholder="Caută un telefon"><button class="button">Caută</button></form><?php endif;
	if ( ! $l ) { echo '<p>' . ( '' !== $c ? 'Numărul ăsta nu are niciun colet refuzat.' : 'Niciun colet refuzat. Când o comandă cu ramburs trece în „Refuzată”, apare aici singură.' ) . '</p></div>'; } else { mro_panou_forma( 'mro-cr-lista', 'mro_refuz_lista' ); ?>
		<div class="derulat"><table class="widefat striped stivuit"><thead><tr><th scope="col">Telefon</th><th scope="col">Colete refuzate</th><th scope="col">Plata la livrare</th><th scope="col"><span class="screen-reader-text">Schimbă</span></th></tr></thead><tbody>
		<?php foreach ( $l as $tel ) { $r = mro_refuz_randuri( $tel ); $p = mro_refuz_pana( $tel, $r ); $n = count( array_filter( $r, fn( $x ) => (int) $x->socotit && 'refuz' === $x->fel ) );
			echo '<tr><td><strong>' . esc_html( mro_refuz_scris( $tel, (string) ( $r[0]->scris ?? '' ) ) ) . '</strong></td><td>' . mro_refuz_celula( $r ) . '</td><td data-e="Plata la livrare:">' . ( $p ? '<span class="rosu">Oprită până pe ' . esc_html( wp_date( 'j F Y', $p ) ) . '</span>' : 'Pornită' . ( $n && $cate ? esc_html( ", $n din $cate" ) : '' ) ) . '</td><td>' . ( $p ? '<button class="button" name="permite" value="' . esc_attr( $tel ) . '">Permite din nou rambursul</button>' : '' ) . '</td></tr>'; // phpcs:ignore
		} ?></tbody></table></div></form>
		<?php if ( $tot > 50 ) { echo '<div class="tablenav"><div class="tablenav-pages">' . paginate_links( array( 'base' => add_query_arg( 'pag', '%#%' ), 'format' => '', 'current' => $pag, 'total' => (int) ceil( $tot / 50 ) ) ) . '</div></div>'; } ?></div><?php } // phpcs:ignore
	mro_panou_forma( 'mro-cr-adauga', 'mro_refuz_adauga' ); ?>
	<div class="cutie"><h2>Oprește rambursul pentru un număr</h2><p>De exemplu, când cineva comandă fals. Oprirea ține <?php echo esc_html( mro_cate( $luni, 'lună', 'luni' ) ); ?>.</p>
		<p class="camp"><label for="mro-cr-tel">Numărul de telefon</label><input type="text" inputmode="tel" id="mro-cr-tel" name="telefon" placeholder="0722 123 456" autocomplete="off" required></p><p class="jos"><button class="button">Oprește rambursul</button></p></div></form>
</div>
	<?php
}

function mro_refuz_porneste_pagina(): void {
	add_action( 'admin_menu', fn() => add_submenu_page( 'magazin-ro', 'Colete refuzate', 'Colete refuzate', 'manage_woocommerce', 'mro-colete-refuzate', 'mro_refuz_pagina' ), 15 );
	$jurnal = function ( string $t ) { if ( function_exists( 'mro_jurnal' ) ) { mro_jurnal( 'setare', 0, "Colete refuzate: $t" ); } };
	mro_panou_actiune( 'mro_refuz_lista', function () use ( $jurnal ) {
		global $wpdb; $t = $wpdb->prefix . 'mro_refuzuri'; $tel = mro_refuz_tel( mro_cere( 'permite' ) );
		if ( $tel ) {
			// Coletele raman scrise, dar nu se mai numara: urmatorul refuz incepe socoteala de la unu.
			$wpdb->delete( $t, array( 'telefon' => $tel, 'fel' => 'mana' ) ); $wpdb->update( $t, array( 'socotit' => 0 ), array( 'telefon' => $tel ) ); $n = mro_refuz_scris( $tel ); $jurnal( "am permis din nou rambursul pentru $n" ); mro_panou_spune( "$n poate plăti din nou la livrare.", true ); return mro_refuz_url();
		}
		$pune = absint( mro_cere( 'pune' ) ); $id = $pune ?: absint( mro_cere( 'scoate' ) ); $r = $id ? $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $t WHERE id=%d", $id ) ) : null; if ( ! $r ) { return mro_refuz_url(); } // phpcs:ignore
		$wpdb->update( $t, array( 'socotit' => $pune ? 1 : 0 ), array( 'id' => $id ) ); $n = mro_refuz_scris( $r->telefon, $r->scris ); $p = mro_refuz_pana( $r->telefon );
		$jurnal( ( $pune ? 'am pus la loc' : 'am scos de la socoteală' ) . " un refuz al numărului $n" ); mro_panou_spune( ( $pune ? 'Coletul se numără din nou.' : 'Coletul nu se mai numără.' ) . ' ' . ( $p ? "Pentru $n, plata la livrare e oprită până pe " . wp_date( 'j F Y', $p ) . '.' : "$n poate plăti la livrare." ), true ); return mro_refuz_url();
	} );
	mro_panou_actiune( 'mro_refuz_adauga', function () use ( $jurnal ) {
		global $wpdb; $s = mro_cere( 'telefon' ); $tel = mro_refuz_tel( $s ); if ( ! $tel || strlen( (string) preg_replace( '/\D/', '', $s ) ) > 15 ) { mro_panou_spune( 'Scrie numărul întreg, de exemplu 0722 123 456.' ); return mro_refuz_url(); }
		$wpdb->delete( "{$wpdb->prefix}mro_refuzuri", array( 'telefon' => $tel, 'fel' => 'mana' ) ); $wpdb->insert( "{$wpdb->prefix}mro_refuzuri", array( 'telefon' => $tel, 'scris' => mb_substr( $s, 0, 40 ), 'email' => '', 'comanda' => 0, 'fel' => 'mana', 'socotit' => 1, 'cand' => gmdate( 'Y-m-d H:i:s' ) ) );
		$n = mro_refuz_scris( $tel, $s ); $jurnal( "am oprit rambursul pentru $n" ); mro_panou_spune( "Am oprit plata la livrare pentru $n.", true ); return mro_refuz_url();
	} );
}

/** Sub telefon, in comanda: ce s-a intamplat cu coletele dinainte ale clientului. */
function mro_refuz_in_comanda( WC_Order $o ): void {
	$tel = mro_refuz_tel( $o->get_billing_phone() ); $r = array_filter( mro_refuz_randuri( $tel ), fn( $x ) => (int) $x->socotit && (int) $x->comanda !== $o->get_id() ); $c = $o->get_meta( '_mro_confirma' ) ? mro_confirma_whatsapp( $o ) : ''; $p = mro_refuz_pana( $tel ); $h = '';
	if ( $p ) { $h .= '<span style="color:#b32d2e">Plata la livrare e oprită pentru numărul ăsta, până pe ' . esc_html( wp_date( 'j F Y', $p ) ) . '.</span>'; } elseif ( $r ) { $h .= 'Clientul a mai refuzat ' . esc_html( 1 === count( $r ) ? 'un colet' : mro_cate( count( $r ), '', 'colete' ) ) . '.'; }
	if ( $h && current_user_can( 'manage_woocommerce' ) ) { $h .= ' <a href="' . esc_url( mro_refuz_url( '&cauta=' . $tel ) ) . '">Vezi istoricul</a>'; }
	if ( $o->get_meta( '_mro_confirma' ) ) { $h .= ( $h ? '<br>' : '' ) . '<strong>Clientul nu a confirmat încă această comandă.</strong> ' . ( $c ? '<a href="' . esc_url( $c ) . '" target="_blank" rel="noopener">Întreabă-l pe WhatsApp</a>. ' : '' ) . 'După ce răspunde, alege „Am vorbit cu clientul” din „Acțiuni comandă”.'; }
	if ( $h ) { echo '<p class="form-field form-field-wide mro-refuzuri" style="clear:both">' . $h . '</p>'; } // phpcs:ignore
}
