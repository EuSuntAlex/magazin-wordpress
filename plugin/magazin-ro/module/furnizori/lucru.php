<?php
/** Furnizorii: aducerea fisierului, scrierea in produse si actualizarea de noapte. */
defined( 'ABSPATH' ) || exit;
if ( function_exists( 'mro_furnizor_cale' ) ) { return; }

/** Fisierul furnizorului (dat) sau lista de schimbari (json). Dosarul are nume de neghicit: preturile de cumparare nu sunt pentru oricine. */
function mro_furnizor_cale( int $id, string $ce = 'dat' ): string {
	$d = (string) get_option( 'mro_furnizori_dosar' ); if ( ! $d ) { $d = strtolower( wp_generate_password( 20, false ) ); update_option( 'mro_furnizori_dosar', $d, false ); }
	$c = wp_upload_dir( null, false )['basedir'] . "/magazin-ro/furnizori-$d"; if ( ! is_dir( $c ) && wp_mkdir_p( $c ) ) { file_put_contents( "$c/index.html", '' ); file_put_contents( "$c/.htaccess", "Require all denied\n" ); } return "$c/$id.$ce"; // phpcs:ignore
}

/** Pune fisierul nou in locul celui vechi, daca e un tabel. Intoarce motivul pentru care nu se poate sau ''. */
function mro_furnizor_pune( int $id, string $t ): string {
	try { if ( ! mro_foaie_inceput( $t, '', 2 ) ) { throw new MRO_Fisier_Gresit( 'Fișierul nu are niciun rând completat.' ); } copy( $t, mro_furnizor_cale( $id ) ); wp_delete_file( mro_furnizor_cale( $id, 'json' ) ); $e = ''; } catch ( MRO_Fisier_Gresit $x ) { $e = $x->getMessage(); } // phpcs:ignore
	wp_delete_file( $t ); if ( ! $e ) { mro_furnizor_stare( $id, array( 'adus' => time() ) ); } return $e;
}
/** Linkul de descarcare: pentru un tabel Google sau Dropbox, cel pe care il dai mai departe deschide o pagina, nu fisierul. */
function mro_furnizor_link( string $u ): string {
	if ( preg_match( '#^https://docs\.google\.com/spreadsheets/d/([\w-]+)#', $u, $m ) && ! str_contains( $u, '/export' ) && ! str_contains( $u, '/pub' ) ) { return "https://docs.google.com/spreadsheets/d/{$m[1]}/export?format=xlsx" . ( preg_match( '/[#&?]gid=(\d+)/', $u, $g ) ? "&gid={$g[1]}" : '' ); }
	return str_contains( $u, 'dropbox.com/' ) ? add_query_arg( 'dl', 1, remove_query_arg( 'dl', $u ) ) : $u;
}
/** Aduce fisierul de la link. Cel vechi ramane pana vine unul bun. $retea spune daca vina e a legaturii, deci merita incercat din nou. */
function mro_furnizor_adu( int $id, bool &$retea = false ): string {
	$u = mro_furnizor_link( (string) ( mro_furnizori()[ $id ]['link'] ?? '' ) ); if ( ! $u ) { return 'Furnizorul nu are link.'; } $x = wp_parse_url( $u ); $a = array();
	if ( ! empty( $x['user'] ) ) { $a['Authorization'] = 'Basic ' . base64_encode( rawurldecode( $x['user'] ) . ':' . rawurldecode( $x['pass'] ?? '' ) ); $u = preg_replace( '#^(https?://)[^/@]*@#', '$1', $u ); } // phpcs:ignore
	$t = wp_tempnam( 'furnizor' ); $r = wp_safe_remote_get( $u, array( 'timeout' => 90, 'redirection' => 3, 'stream' => true, 'filename' => $t, 'limit_response_size' => 50 * MB_IN_BYTES, 'headers' => $a ) ); $cod = (int) wp_remote_retrieve_response_code( $r );
	if ( ! is_wp_error( $r ) && 200 === $cod ) { return mro_furnizor_pune( $id, $t ); } wp_delete_file( $t ); $retea = is_wp_error( $r ) || $cod >= 500 || 429 === $cod;
	return is_wp_error( $r ) ? 'Fișierul nu s-a putut aduce: ' . $r->get_error_message() : ( in_array( $cod, array( 401, 403 ), true ) ? "Furnizorul nu dă voie la fișier (răspuns $cod). Verifică linkul și parola." : "La linkul furnizorului nu mai e niciun fișier (răspuns $cod)." );
}

/** Scrie in produs ce spune un rand din lista. */
function mro_furnizor_aplica( array $s, int $id, bool $mare ): array {
	$p = wc_get_product( $s['id'] ); $f = array(); if ( ! $p ) { return $f; } if ( ! empty( $s['leaga'] ) ) { update_post_meta( $p->get_id(), '_mro_furnizor', $id ); }
	if ( isset( $s['pret'] ) && ( $mare || ! isset( $s['mare'] ) ) ) { $p->set_regular_price( $s['pret'][1] ); $f[] = 'preturi'; } if ( isset( $s['stoc'] ) ) { $p->set_manage_stock( true ); $p->set_stock_quantity( $s['stoc'][1] ); $f[] = 'stocuri'; } if ( isset( $s['cost'] ) ) { mro_cost_scrie( $p, (float) $s['cost'][1] ); $f[] = 'costuri'; }
	if ( $f ) { $p->save(); } return $f;
}
/** Un produs nou din fisier, ca ciorna: pozele, categoria si textul le pui tu. Daca exista deja, nu face nimic. */
function mro_furnizor_adauga( array $v, int $id, array $reg ): bool {
	global $wpdb; $cod = (string) $v['cod']; $are = $cod ? (int) $wpdb->get_var( $wpdb->prepare( "SELECT m.post_id FROM {$wpdb->postmeta} m JOIN {$wpdb->postmeta} f ON f.post_id=m.post_id AND f.meta_key='_mro_furnizor' AND f.meta_value=%s JOIN {$wpdb->posts} p ON p.ID=m.post_id AND p.post_status<>'trash' WHERE m.meta_key='_mro_cod_furnizor' AND m.meta_value=%s LIMIT 1", $id, $cod ) ) : 0;
	if ( $are || ( $cod && wc_get_product_id_by_sku( $cod ) ) ) { return false; } $p = new WC_Product_Simple(); $p->set_name( $v['nume'] ?: 'Produsul ' . ( $cod ?: $v['ean'] ) ); $p->set_status( 'draft' );
	foreach ( array( 'set_sku' => $cod, 'set_global_unique_id' => preg_replace( '/[^\dXx-]/', '', (string) $v['ean'] ) ) as $m => $x ) { if ( '' !== $x ) { try { $p->$m( $x ); } catch ( WC_Data_Exception $e ) { unset( $e ); } } } // cod de bare gresit sau folosit: produsul intra fara el
	list( $pret, $cost ) = mro_furnizor_preturi( $v, $reg, mro_furnizor_cota( '' ) ); if ( null !== $pret ) { $p->set_regular_price( $pret ); } $q = '' === ( $v['stoc'] ?? '' ) ? null : mro_furnizor_stoc( $v['stoc'] ); if ( null !== $q ) { $p->set_manage_stock( true ); $p->set_stock_quantity( $q ); }
	$p->update_meta_data( '_mro_furnizor', $id ); $p->update_meta_data( '_mro_cod_furnizor', $cod ); $p->save(); if ( null !== $cost ) { mro_cost_scrie( $p, $cost ); $p->save(); } return true;
}

/** Porneste lista calculata inainte. $mari: produsele la care ai aprobat un pret care sare mult; $noi: ce randuri noi devin ciorne. */
function mro_furnizor_incepe( int $id, array $plan, array $mari = array(), array $noi = array() ): void {
	$plan['mari'] = array_values( array_map( 'intval', $mari ) ); $plan['de_adaugat'] = array_values( array_intersect( array_map( 'intval', $noi ), array_keys( $plan['noi'] ) ) ); $plan['poz'] = 0; $plan['facut'] = array( 'preturi' => 0, 'stocuri' => 0, 'costuri' => 0, 'noi' => 0 ); $plan['inceput'] = time(); mro_furnizor_plan_scrie( $id, $plan );
}
/** Lucreaza cel mult $secunde. Intoarce cate randuri au mai ramas; daca lucreaza deja altcineva la lista, le lasa lui. */
function mro_furnizor_lucreaza( int $id, int $secunde = 20 ): int {
	$liber = mro_zavor( "mro_furnizor_lucru_$id", 180 ); $plan = mro_furnizor_plan_citit( $id ); if ( empty( $plan['inceput'] ) || ! empty( $plan['gata'] ) ) { if ( $liber ) { mro_descuie( "mro_furnizor_lucru_$id" ); } return 0; }
	$s = $plan['schimbari']; $n = $plan['de_adaugat']; $tot = count( $s ) + count( $n ); if ( ! $liber ) { return max( 1, $tot - $plan['poz'] ); }
	$reg = (array) ( mro_furnizori()[ $id ]['reguli'] ?? array() ); $gata = microtime( true ) + $secunde; add_filter( 'mro_jurnal_tacut', '__return_true' ); wp_defer_term_counting( true );
	while ( $plan['poz'] < $tot && microtime( true ) < $gata ) {
		$i = $plan['poz']++; if ( $i < count( $s ) ) { foreach ( mro_furnizor_aplica( $s[ $i ], $id, in_array( $s[ $i ]['id'], $plan['mari'], true ) ) as $k ) { ++$plan['facut'][ $k ]; } } elseif ( mro_furnizor_adauga( $plan['noi'][ $n[ $i - count( $s ) ] ], $id, $reg ) ) { ++$plan['facut']['noi']; }
		if ( 0 === $plan['poz'] % 50 ) { mro_furnizor_plan_scrie( $id, $plan ); }
	}
	wp_defer_term_counting( false ); remove_filter( 'mro_jurnal_tacut', '__return_true' ); if ( $plan['poz'] >= $tot ) { $plan['gata'] = time(); } mro_furnizor_plan_scrie( $id, $plan ); mro_descuie( "mro_furnizor_lucru_$id" ); if ( empty( $plan['gata'] ) ) { return $tot - $plan['poz']; }
	// Preturile sarite pe care le-ai vazut si nu le-ai bifat nu se mai anunta, cat timp raman aceleasi.
	$mari = array(); foreach ( mro_furnizor_neaprobate( $plan ) as $x ) { $mari[ $x['id'] ] = $x['pret'][1]; } $st = mro_furnizor_stare( $id ); $om = empty( $plan['noaptea'] ); $lasate = $om ? $mari : array_intersect_assoc( $st['lasate'] ?? array(), $mari );
	mro_furnizor_stare( $id, array( 'cand' => time(), 'randuri' => $plan['randuri'], 'facut' => $plan['facut'], 'de_confirmat' => count( array_diff_assoc( $mari, $lasate ) ), 'lasate' => $lasate, 'problema' => '' ) );
	return 0;
}
/** Preturile care sar mult si pe care nu le-ai aprobat. */
function mro_furnizor_neaprobate( array $plan ): array { return array_filter( $plan['schimbari'], fn( $x ) => isset( $x['mare'] ) && ! in_array( $x['id'], (array) ( $plan['mari'] ?? array() ), true ) ); }
function mro_furnizor_pe_scurt( array $f ): string { $l = array_filter( array( empty( $f['preturi'] ) ? '' : mro_cate( $f['preturi'], 'preț', 'prețuri' ), empty( $f['stocuri'] ) ? '' : mro_cate( $f['stocuri'], 'stoc', 'stocuri' ), empty( $f['costuri'] ) ? '' : mro_cate( $f['costuri'], 'preț de cumpărare', 'prețuri de cumpărare' ), empty( $f['noi'] ) ? '' : mro_cate( $f['noi'], 'produs nou', 'produse noi' ) ) ); return $l ? implode( ', ', $l ) : 'nimic de schimbat'; }

/** Fisierul nu e bun sau nu vine. Nimic nu se schimba; un singur email, cand incepe problema. */
function mro_furnizor_problema( int $id, string $e ): void {
	$s = mro_furnizor_stare( $id ); $n = mro_furnizori()[ $id ]['nume']; $nou = empty( $s['problema'] ); mro_furnizor_stare( $id, array( 'problema' => $e, 'problema_cand' => time() ) ); if ( ! $nou ) { return; }
	mro_email( mro_firma( 'email' ) ?: get_option( 'admin_email' ), "Prețurile de la $n nu s-au actualizat", 'Furnizorul ' . $n, '<p>' . esc_html( $e ) . '</p><p>În magazin au rămas prețurile și stocurile dinainte. Încercăm din nou la noapte.</p>' . mro_buton_email( admin_url( "admin.php?page=mro-furnizori&id=$id" ), 'Vezi furnizorul' ) );
}
/** Actualizarea de noapte a unui furnizor. Daca pica legatura, mai incearca de doua ori, din ora in ora. */
function mro_furnizor_zi( int $id, int $a_cata = 1 ): void {
	if ( empty( mro_furnizori()[ $id ] ) ) { return; } $retea = false; $e = mro_furnizor_adu( $id, $retea ); if ( $e && $retea && $a_cata < 3 ) { as_schedule_single_action( time() + HOUR_IN_SECONDS, 'mro_furnizor_zi', array( $id, $a_cata + 1 ), 'magazin-ro' ); return; }
	if ( ! $e ) { try { $plan = mro_furnizor_plan( $id ); $e = mro_furnizor_oprire( $plan, mro_furnizor_stare( $id ) ); } catch ( MRO_Fisier_Gresit $x ) { $e = $x->getMessage(); } } if ( $e ) { mro_furnizor_problema( $id, $e ); return; }
	mro_furnizor_incepe( $id, array( 'noaptea' => 1 ) + $plan ); mro_furnizor_continua( $id );
}
function mro_furnizor_continua( int $id ): void { if ( mro_furnizor_lucreaza( $id ) ) { as_schedule_single_action( time() + 20, 'mro_furnizor_continua', array( $id ), 'magazin-ro' ); } }
function mro_furnizor_sterge( int $id ): void {
	global $wpdb; foreach ( array( 'dat', 'json' ) as $x ) { wp_delete_file( mro_furnizor_cale( $id, $x ) ); } foreach ( $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key='_mro_furnizor' AND meta_value=%s", $id ) ) as $i ) { delete_post_meta( (int) $i, '_mro_furnizor' ); }
	$l = mro_furnizori(); unset( $l[ $id ] ); update_option( 'mro_furnizori', $l, false ); delete_option( "mro_furnizor_stare_$id" );
}
