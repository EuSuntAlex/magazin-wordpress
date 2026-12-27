<?php
/**
 * Fise de produs pe tipuri de magazin: alimente, electrice, bauturi, cosmetice. Un modul spune o data ce campuri are, iar de aici ies fila din panou, campurile
 * de pe variante, coloanele din Excel si CSV, textele de tradus si randul din Verificare cu produsele carora le lipseste ceva.
 */
defined( 'ABSPATH' ) || exit;

/** Valoarea unui camp de produs. O varianta care nu are una a ei o foloseste pe a produsului. */
function mro_camp( WC_Product $p, string $k ): string {
	$v = $p->get_meta( $k ); $v = is_scalar( $v ) ? trim( (string) $v ) : ''; if ( '' !== $v || ! $p->is_type( 'variation' ) ) { return $v; }
	$v = get_post_meta( $p->get_parent_id(), $k, true ); return is_scalar( $v ) ? trim( (string) $v ) : '';
}
/** Un camp cu un numar, scris cu virgula sau cu punct. Null cand e gol sau nu e un numar. */
function mro_camp_numar( WC_Product $p, string $k ): ?float { return mro_numar( mro_camp( $p, $k ) ); }
/** Valorile bifate, tinute intr-un text („gluten, lapte”). Din fisier se accepta si numele lor intregi, cu sau fara diacritice. */
function mro_bife( string $v, array $optiuni ): array {
	$n = array(); foreach ( $optiuni as $k => $e ) { $n[ $k ] = $k; $n[ mb_strtolower( remove_accents( $e ) ) ] = $k; }
	return array_values( array_unique( array_filter( array_map( fn( $x ) => $n[ mb_strtolower( remove_accents( trim( $x ) ) ) ] ?? null, preg_split( '/[,;\n]+/', $v ) ) ) ) );
}
/** Categoriile scrise intr-o setare, despartite prin virgula, cu subcategoriile lor: id-urile. */
function mro_categorii( string $t ): array {
	static $tinute = array(); if ( isset( $tinute[ $t ] ) ) { return $tinute[ $t ]; } $r = array();
	foreach ( preg_split( '/[,;\n]+/', $t ) as $x ) { $x = trim( $x ); $c = '' === $x ? false : ( get_term_by( 'slug', sanitize_title( $x ), 'product_cat' ) ?: get_term_by( 'name', $x, 'product_cat' ) ); if ( $c ) { array_push( $r, $c->term_id, ...get_term_children( $c->term_id, 'product_cat' ) ); } }
	return $tinute[ $t ] = array_values( array_unique( array_map( 'intval', $r ) ) );
}

/** Fisele pornite: slug => descriere. */
function mro_fise( ?array $una = null ): array { static $l = array(); if ( $una ) { $l += $una; } return $l; }
/**
 * Porneste o fisa. $x: „fila” (numele ei in panou), „titlu” (randul din Verificare), „nota” (deasupra campurilor), „campuri”, „lipsa” (functie: ce lipseste unui
 * produs, pe nume), „html” (functie: sectiunea de pe pagina produsului, din care se strang si textele de tradus) si „stare” (functie: ce se stie acum despre
 * produs, ca HTML, sus in fila din panou).
 * Un camp: [eticheta, tip, ajutor] si, dupa caz, „optiuni”, „grup” (titlul unui grup nou), „varianta” => 1 (se poate schimba pe varianta), „exemplu”.
 * Tipuri: text, zona, numar, alege, bife, poza.
 */
function mro_fisa( string $slug, array $x ): void {
	if ( isset( mro_fise()[ $slug ] ) ) { return; } $x += array( 'nota' => '', 'lipsa' => null, 'html' => null, 'stare' => null ); mro_fise( array( $slug => $x ) ); $pe_varianta = array_filter( $x['campuri'], fn( $c ) => ! empty( $c['varianta'] ) );
	add_filter( 'woocommerce_product_data_tabs', fn( $l ) => $l + array( "mro_fisa_$slug" => array( 'label' => $x['fila'], 'target' => "mro_fisa_$slug", 'class' => array( 'hide_if_virtual', 'hide_if_grouped' ), 'priority' => 64 ) ) );
	add_action( 'woocommerce_product_data_panels', function () use ( $slug, $x ) {
		global $product_object; $p = $product_object; $lipsa = $p && $x['lipsa'] && $p->get_id() && 'auto-draft' !== $p->get_status() && mro_fisa_tine( $slug, $p ) ? ( $x['lipsa'] )( $p ) : array();
		echo '<div id="mro_fisa_' . esc_attr( $slug ) . '" class="panel woocommerce_options_panel hidden"><div class="options_group">';
		$stare = $p && $x['stare'] ? (string) $x['stare']( $p ) : ''; if ( '' !== $stare ) { echo '<p class="form-field" style="padding-left:12px!important">' . wp_kses_post( $stare ) . '</p>'; }
		if ( ! empty( $x['nota'] ) || $lipsa ) { echo '<p class="form-field" style="padding-left:12px!important">' . wp_kses_post( $x['nota'] ?? '' ) . ( $lipsa ? ' <span style="color:#b32d2e">Lipsește: ' . esc_html( implode( ', ', $lipsa ) ) . '.</span>' : '' ) . '</p>'; }
		foreach ( $x['campuri'] as $k => $c ) { if ( ! empty( $c['grup'] ) ) { echo '</div><div class="options_group"><p class="form-field" style="padding-left:12px!important"><strong>' . esc_html( $c['grup'] ) . '</strong></p>'; } mro_fisa_camp( $k, $c, $k, $k, $p ? (string) $p->get_meta( $k ) : '' ); }
		echo '</div></div>';
	} );
	add_action( 'woocommerce_admin_process_product_object', function ( $p ) use ( $x ) { foreach ( $x['campuri'] as $k => $c ) { if ( isset( $_POST[ $k ] ) ) { $p->update_meta_data( $k, mro_fisa_curat( $c, wp_unslash( $_POST[ $k ] ) ) ); } } } ); // phpcs:ignore
	if ( $pe_varianta ) {
		add_action( 'woocommerce_product_after_variable_attributes', function ( $i, $d, $v ) use ( $pe_varianta ) { echo '<div>'; foreach ( $pe_varianta as $k => $c ) { mro_fisa_camp( $k, array( 'exemplu' => (string) get_post_meta( $v->post_parent, $k, true ), 'clasa' => 'form-row form-row-full' ) + $c, "v{$k}[$i]", "v{$k}_$i", (string) get_post_meta( $v->ID, $k, true ) ); } echo '</div>'; }, 10, 3 );
		add_action( 'woocommerce_admin_process_variation_object', function ( $v, $i ) use ( $pe_varianta ) { foreach ( $pe_varianta as $k => $c ) { if ( isset( $_POST[ "v$k" ][ $i ] ) ) { $v->update_meta_data( $k, mro_fisa_curat( $c, wp_unslash( $_POST[ "v$k" ][ $i ] ) ) ); } } }, 10, 2 ); // phpcs:ignore
	}
	add_filter( 'mro_csv', fn( $l ) => $l + array_map( fn( $c ) => 'zona' === $c[1] ? array( $c['coloana'] ?? $c[0], 'zona' ) : array( $c['coloana'] ?? $c[0] ), $x['campuri'] ) );
	if ( ! empty( $x['html'] ) ) { add_filter( 'mro_texte_produs', fn( $l, $p ) => array_merge( $l, array( ( $x['html'] )( $p ) ) ), 10, 2 ); }
	if ( ! empty( $x['lipsa'] ) ) {
		add_filter( 'mro_verificare', function ( $r ) use ( $slug, $x ) {
			$l = mro_fisa_incomplete( $slug ); $n = array(); foreach ( array_slice( $l, 0, 5, true ) as $id => $ce ) { $n[] = get_the_title( $id ) . ': ' . implode( ', ', $ce ); }
			$r[] = mro_rand( $x['titlu'], $l ? array( mro_cate( count( $l ), 'produs are', 'produse au' ) . ' informații lipsă.' ) : array(), 'Completat.', 'lansare', "edit.php?post_type=product&mro_lipsa=$slug", $n ); return $r;
		} );
	}
}
/** Ce s-a scris intr-un camp, curatat dupa tipul lui. */
function mro_fisa_curat( array $c, $v ): string {
	if ( 'bife' === $c[1] ) { return implode( ', ', array_intersect( array_keys( $c['optiuni'] ), is_array( $v ) ? array_map( 'strval', array_filter( $v, 'is_scalar' ) ) : array() ) ); }
	$v = is_scalar( $v ) ? (string) $v : ''; return match ( $c[1] ) { 'zona' => trim( sanitize_textarea_field( $v ) ), 'poza' => esc_url_raw( trim( $v ) ), 'alege' => isset( $c['optiuni'][ $v ] ) ? $v : '', default => sanitize_text_field( $v ) };
}
/** Un camp din panou, pe produs sau pe varianta. */
function mro_fisa_camp( string $k, array $c, string $nume, string $id, string $v ): void {
	$a = array( 'id' => $id, 'name' => $nume, 'label' => $c[0], 'value' => $v, 'wrapper_class' => $c['clasa'] ?? '' ) + ( empty( $c['exemplu'] ) ? array() : array( 'placeholder' => $c['exemplu'] ) ) + ( empty( $c[2] ) ? array() : array( 'desc_tip' => true, 'description' => $c[2] ) );
	if ( isset( $c['clasa'], $c['optiuni'] ) ) { $c['optiuni'] = array( '' => 'Ca la produs' ) + $c['optiuni']; }
	switch ( $c[1] ) {
		case 'zona': woocommerce_wp_textarea_input( $a + array( 'rows' => 4, 'style' => 'height:auto' ) ); break;
		case 'alege': woocommerce_wp_select( $a + array( 'options' => $c['optiuni'] ) ); break;
		case 'bife':
			$ales = mro_bife( $v, $c['optiuni'] ); echo '<fieldset class="form-field ' . esc_attr( $k ) . '_field"><legend>' . esc_html( $c[0] ) . '</legend><input type="hidden" name="' . esc_attr( $nume ) . '[]" value=""><ul style="margin:0;columns:2;max-width:420px">';
			foreach ( $c['optiuni'] as $o => $e ) { echo '<li style="margin:0 0 6px"><label style="float:none;width:auto;margin:0"><input type="checkbox" style="width:auto;float:none;margin-right:6px" name="' . esc_attr( $nume ) . '[]" value="' . esc_attr( $o ) . '"' . checked( in_array( $o, $ales, true ), true, false ) . '>' . esc_html( $e ) . '</label></li>'; } echo '</ul></fieldset>'; break;
		case 'poza':
			woocommerce_wp_text_input( $a + array( 'type' => 'url' ) ); echo '<p class="form-field"><button type="button" class="button" data-mro-poza="' . esc_attr( $id ) . '">Alege poza</button></p>'; mro_fisa_alege_poza(); break;
		default: woocommerce_wp_text_input( $a + ( 'numar' === $c[1] ? array( 'custom_attributes' => array( 'inputmode' => 'decimal' ), 'style' => 'max-width:120px' ) : array() ) );
	}
}
function mro_fisa_alege_poza(): void {
	static $da = false; if ( $da ) { return; } $da = true;
	echo '<script>document.addEventListener("click",function(e){const b=e.target.closest("[data-mro-poza]");if(!b||!window.wp||!wp.media)return;const f=wp.media({title:"Alege poza",multiple:false});f.on("select",()=>{const c=document.getElementById(b.dataset.mroPoza);c.value=f.state().get("selection").first().toJSON().url;c.dispatchEvent(new Event("change",{bubbles:true}))});f.open()})</script>';
}

/** Produsul tine de fisa asta? Da, daca are ceva scris in ea sau e in categoriile din setari; fara categorii in setari, tot magazinul. „Nu” se alege si pe produs. */
function mro_fisa_tine( string $slug, WC_Product $p ): bool {
	if ( 'nu' === mro_camp( $p, "_mro_fel_$slug" ) || $p->is_virtual() || $p->is_type( array( 'grouped', 'external' ) ) ) { return false; }
	foreach ( array_keys( mro_fise()[ $slug ]['campuri'] ?? array() ) as $k ) { if ( '' !== mro_camp( $p, $k ) ) { return true; } }
	$t = trim( (string) mro_set( $slug, 'categorii' ) ); return '' === $t || array_intersect( mro_categorii( $t ), wc_get_product_term_ids( $p->get_parent_id() ?: $p->get_id(), 'product_cat' ) );
}
/** Produsele publicate carora le lipseste ceva din fisa: [id => ce lipseste]. */
function mro_fisa_incomplete( string $slug ): array {
	$f = mro_fise()[ $slug ]['lipsa'] ?? null; $r = array(); if ( ! $f ) { return $r; }
	for ( $pag = 1; ; $pag++ ) {
		$l = wc_get_products( array( 'status' => 'publish', 'limit' => 200, 'page' => $pag, 'orderby' => 'ID', 'order' => 'ASC', 'type' => array( 'simple', 'variable' ) ) );
		foreach ( $l as $p ) { $n = mro_fisa_tine( $slug, $p ) ? $f( $p ) : array(); if ( $n ) { $r[ $p->get_id() ] = $n; } } if ( count( $l ) < 200 ) { return $r; }
	}
}
/** Din Verificare, lista de produse se deschide doar cu cele incomplete. */
add_action( 'pre_get_posts', function ( $q ) {
	if ( ! is_admin() || ! $q->is_main_query() || 'product' !== $q->get( 'post_type' ) || ! ( $s = sanitize_key( mro_cere( 'mro_lipsa' ) ) ) || ! isset( mro_fise()[ $s ] ) ) { return; } $q->set( 'post__in', array_keys( mro_fisa_incomplete( $s ) ) ?: array( 0 ) );
} );

/** O sectiune de pe pagina produsului: titlu, randuri [eticheta => HTML] si ce vine sub ele. Goala cand nu are nimic de spus. */
function mro_fisa_sectiune( string $id, string $titlu, array $randuri, string $jos = '' ): string {
	$h = ''; foreach ( array_filter( $randuri, fn( $x ) => '' !== (string) $x ) as $e => $v ) { $h .= ( 'Ingrediente' === $e || mb_strlen( wp_strip_all_tags( $v ) ) > 130 ? '<div class="lat">' : '<div>' ) . '<dt>' . esc_html( $e ) . '</dt><dd' . ( 'Ingrediente' === $e ? ' data-mro-intreg' : '' ) . ">$v</dd></div>"; } // lista de ingrediente se traduce toata sau deloc: un alergen in engleza printre cuvinte romanesti ar incurca
	return '' === $h . $jos ? '' : '<section class="mro-fisa mro-fisa--' . esc_attr( $id ) . '" id="' . esc_attr( $id ) . '"><h2>' . esc_html( $titlu ) . '</h2>' . ( $h ? "<dl>$h</dl>" : '' ) . $jos . '</section>';
}
