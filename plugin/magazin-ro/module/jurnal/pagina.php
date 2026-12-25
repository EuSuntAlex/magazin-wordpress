<?php
/** Magazin > Jurnal si casuta de pe pagina produsului. */
defined( 'ABSPATH' ) || exit;
if ( function_exists( 'mro_jurnal_pagina' ) ) { return; }

/** Filtrele din pagina: numele si felurile de randuri. */
function mro_jurnal_feluri(): array { return array( 'produse' => array( 'Produse și prețuri', array( 'pret', 'cupon', 'produs' ) ), 'stoc' => array( 'Stoc', array( 'stoc' ) ), 'comenzi' => array( 'Comenzi', array( 'comanda' ) ), 'setari' => array( 'Setări și conturi', array( 'setare', 'cont', 'plugin' ) ) ); }

/** Randurile cautate, cele noi intai, si cate sunt in total. $f: fel, om, cauta (numarul comenzii, numele sau codul produsului, numele setarii). */
function mro_jurnal_gaseste( array $f, int $pag = 1, int $cate = 50 ): array {
	global $wpdb; $t = $wpdb->prefix . 'mro_jurnal'; $u = array( '1=1' ); $in = fn( array $l, string $e ) => $wpdb->prepare( implode( ',', array_fill( 0, count( $l ), $e ) ), $l ); // phpcs:ignore
	if ( $x = mro_jurnal_feluri()[ $f['fel'] ?? '' ][1] ?? null ) { $u[] = 'fel IN (' . $in( $x, '%s' ) . ')'; } if ( ! empty( $f['om'] ) ) { $u[] = $wpdb->prepare( 'om=%d', $f['om'] ); }
	if ( '' !== ( $c = trim( ltrim( trim( (string) ( $f['cauta'] ?? '' ) ), '#' ) ) ) ) {
		$nr = ctype_digit( $c ); $ids = $nr ? array( (int) $c ) : get_posts( array( 'post_type' => array( 'product', 'product_variation', 'shop_coupon' ), 'post_status' => 'any', 's' => $c, 'fields' => 'ids', 'numberposts' => 200 ) ); if ( $s = wc_get_product_id_by_sku( $c ) ) { $ids[] = $s; }
		if ( $ids ) { $ids = array_merge( $ids, get_posts( array( 'post_type' => 'product_variation', 'post_status' => 'any', 'post_parent__in' => $ids, 'fields' => 'ids', 'numberposts' => -1 ) ) ); } // un produs cu variante isi tine preturile pe ele
		$u[] = '(' . ( $ids ? "(obiect IN (" . $in( array_map( 'intval', $ids ), '%d' ) . ") AND fel NOT IN ('cont')) OR " : '' ) . $wpdb->prepare( $nr ? 'ce REGEXP %s' : 'ce LIKE %s', $nr ? "(^|[^0-9]){$c}([^0-9]|$)" : '%' . $wpdb->esc_like( $c ) . '%' ) . ')'; // un numar se potriveste doar intreg: „prin comanda 1200” nu e despre produsul 12
	}
	$u = implode( ' AND ', $u ); return array( $wpdb->get_results( "SELECT * FROM $t WHERE $u ORDER BY id DESC LIMIT " . $cate . ' OFFSET ' . ( $cate * ( max( 1, $pag ) - 1 ) ) ) ?: array(), (int) $wpdb->get_var( "SELECT COUNT(*) FROM $t WHERE $u" ) ); // phpcs:ignore
}

/** Despre ce e randul: produsul, comanda, cuponul sau omul, cu link daca mai exista. */
function mro_jurnal_obiect( object $r ): string {
	$id = (int) $r->obiect; if ( ! $id ) { return ''; } $l = fn( $u, $t ) => $u ? '<a href="' . esc_url( $u ) . '">' . esc_html( $t ) . '</a>' : esc_html( $t );
	if ( 'comanda' === $r->fel ) { $o = wc_get_order( $id ); return $o ? $l( $o->get_edit_order_url(), 'Comanda ' . $o->get_order_number() ) : "Comanda $id"; }
	if ( 'cont' === $r->fel ) { $u = get_userdata( $id ); return $u ? $l( get_edit_user_link( $id ), $u->display_name ) : 'Cont șters'; }
	if ( 'cupon' === $r->fel ) { return get_post( $id ) ? $l( get_edit_post_link( $id, 'raw' ), 'Cuponul ' . get_post( $id )->post_title ) : 'Cupon șters'; }
	$p = wc_get_product( $id ); return $p ? $l( get_edit_post_link( $p->get_parent_id() ?: $id, 'raw' ), wp_strip_all_tags( $p->get_name() ) ) : 'Produs șters';
}
/** Ce s-a schimbat. O nota se citeste din comanda, asa cum e acolo acum. */
function mro_jurnal_ce( object $r ): string {
	if ( ! $r->nota ) { return esc_html( $r->ce ); } $c = get_comment( (int) $r->nota ); $t = $c ? trim( preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( $c->comment_content ), ENT_QUOTES, 'UTF-8' ) ) ) : '';
	return esc_html( $r->ce . ': ' ) . ( $c ? '„' . esc_html( mb_strimwidth( $t, 0, 160, '…', 'UTF-8' ) ) . '”' : '<em>ștearsă între timp</em>' );
}
function mro_jurnal_din_in( object $r ): string { return '' === $r->vechi && '' === $r->nou ? '' : ( '' === $r->vechi ? '<span class="mro-j-gol">gol</span>' : '<del>' . esc_html( $r->vechi ) . '</del>' ) . ' <span aria-hidden="true">→</span><span class="screen-reader-text"> a devenit </span> ' . ( '' === $r->nou ? '<span class="mro-j-gol">gol</span>' : '<strong>' . esc_html( $r->nou ) . '</strong>' ); }
function mro_jurnal_cand( object $r ): string { return get_date_from_gmt( $r->creat, 'j M, H:i' ); }

function mro_jurnal_pagina(): void {
	global $wpdb; $f = array( 'fel' => mro_cere( 'fel' ), 'om' => absint( mro_cere( 'om' ) ), 'cauta' => mro_cere( 'cauta' ) ); $pag = max( 1, absint( mro_cere( 'paged' ) ) ); list( $l, $tot ) = mro_jurnal_gaseste( $f, $pag ); $oameni = $wpdb->get_results( "SELECT om, MAX(nume) AS nume FROM {$wpdb->prefix}mro_jurnal GROUP BY om ORDER BY nume" ) ?: array(); $filtrat = array_filter( $f );
	?>
<style>.mro-j{max-width:1180px}.mro-j form{display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin:14px 0}.mro-j td{vertical-align:top}.mro-j td:first-child{white-space:nowrap;color:#50575e;width:110px}.mro-j td:nth-child(2){width:150px}.mro-j td:last-child{width:34%;overflow-wrap:anywhere}.mro-j del{color:#646970}.mro-j-gol{color:#646970;font-style:italic}.mro-j .mro-j-ob{display:block;font-weight:600}@media(max-width:782px){.mro-j form>*{flex:1 1 100%;max-width:none;margin:0}.mro-j table,.mro-j tbody,.mro-j tr,.mro-j td{display:block;width:auto!important;box-sizing:border-box}.mro-j thead{display:none}.mro-j tr{padding:10px 12px;border-top:1px solid #ececee}.mro-j tr:first-child{border:0}.mro-j tbody td{padding:1px 0}.mro-j tr td:nth-child(-n+2){display:inline;margin-right:8px;white-space:normal}}</style>
<div class="wrap mro-j"><h1>Jurnal</h1><p>Ce au schimbat oamenii magazinului în ultimele <?php echo esc_html( mro_cate( mro_jurnal_zile(), 'zi', 'zile' ) ); ?>. Ce face magazinul singur nu apare aici.</p>
	<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>"><input type="hidden" name="page" value="mro-jurnal">
		<label class="screen-reader-text" for="mro-j-fel">Ce s-a schimbat</label><select id="mro-j-fel" name="fel"><option value="">Toate schimbările</option><?php foreach ( mro_jurnal_feluri() as $k => $x ) { echo '<option value="' . esc_attr( $k ) . '"' . selected( $f['fel'], $k, false ) . '>' . esc_html( $x[0] ) . '</option>'; } ?></select>
		<label class="screen-reader-text" for="mro-j-om">Cine</label><select id="mro-j-om" name="om"><option value="">Toți oamenii</option><?php foreach ( $oameni as $x ) { echo '<option value="' . (int) $x->om . '"' . selected( $f['om'], (int) $x->om, false ) . '>' . esc_html( $x->nume ) . '</option>'; } ?></select>
		<label class="screen-reader-text" for="mro-j-c">Caută</label><input type="search" id="mro-j-c" name="cauta" value="<?php echo esc_attr( $f['cauta'] ); ?>" placeholder="Produs, cod sau numărul comenzii"><button class="button">Arată</button><?php if ( $filtrat ) { echo '<a href="' . esc_url( admin_url( 'admin.php?page=mro-jurnal' ) ) . '">Arată tot</a>'; } ?>
	</form>
	<?php if ( ! $l ) { echo '<p>' . ( $filtrat ? 'Nimic nu se potrivește.' : 'Încă nu a schimbat nimeni nimic.' ) . '</p></div>'; return; } ?>
	<table class="widefat striped"><thead><tr><th scope="col">Când</th><th scope="col">Cine</th><th scope="col">Ce</th><th scope="col">Schimbarea</th></tr></thead><tbody>
	<?php foreach ( $l as $r ) { $o = mro_jurnal_obiect( $r ); echo '<tr><td>' . esc_html( mro_jurnal_cand( $r ) ) . '</td><td>' . esc_html( $r->nume ) . '</td><td>' . ( $o ? '<span class="mro-j-ob">' . $o . '</span>' : '' ) . mro_jurnal_ce( $r ) . '</td><td>' . mro_jurnal_din_in( $r ) . '</td></tr>'; } // phpcs:ignore ?>
	</tbody></table><?php if ( $tot > 50 ) { echo '<div class="tablenav"><div class="tablenav-pages">' . paginate_links( array( 'base' => add_query_arg( 'paged', '%#%' ), 'format' => '', 'current' => $pag, 'total' => (int) ceil( $tot / 50 ) ) ) . '</div></div>'; } // phpcs:ignore ?></div>
	<?php
}

function mro_jurnal_porneste_pagina(): void {
	add_action( 'admin_menu', fn() => add_submenu_page( 'magazin-ro', 'Jurnal', 'Jurnal', 'manage_woocommerce', 'mro-jurnal', 'mro_jurnal_pagina' ), 15 );
	add_action( 'add_meta_boxes_product', function ( $p ) {
		if ( 'auto-draft' === $p->post_status || ! current_user_can( 'manage_woocommerce' ) ) { return; }
		add_meta_box( 'mro-jurnal', 'Cine a schimbat prețul și stocul', function () use ( $p ) {
			list( $l, $tot ) = mro_jurnal_gaseste( array( 'cauta' => (string) $p->ID ), 1, 5 ); if ( ! $l ) { echo '<p>Nimeni, în ultimele ' . esc_html( mro_cate( mro_jurnal_zile(), 'zi', 'zile' ) ) . '.</p>'; return; }
			echo '<style>#mro-jurnal li{margin:0;padding:8px 0;border-top:1px solid #ececee}#mro-jurnal li:first-child{border:0;padding-top:0}#mro-jurnal ul{margin:0}#mro-jurnal small{color:#50575e}#mro-jurnal del,#mro-jurnal .mro-j-gol{color:#646970}</style><ul>';
			foreach ( $l as $r ) { $v = (int) $r->obiect !== $p->ID && ( $x = wc_get_product( (int) $r->obiect ) ) ? wc_get_formatted_variation( $x, true, false ) : ''; echo '<li>' . esc_html( ( $v ? "$v: " : '' ) . $r->ce ) . ' ' . mro_jurnal_din_in( $r ) . '<br><small>' . esc_html( $r->nume . ', ' . mro_jurnal_cand( $r ) ) . '</small></li>'; } echo '</ul>'; // phpcs:ignore
			if ( $tot > 5 ) { echo '<p><a href="' . esc_url( admin_url( 'admin.php?page=mro-jurnal&cauta=' . $p->ID ) ) . '">Toate schimbările</a></p>'; }
		}, 'product', 'side', 'low' );
	} );
}
