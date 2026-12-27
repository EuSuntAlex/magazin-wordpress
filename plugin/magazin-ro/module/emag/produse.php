<?php
/**
 * Produsele care nu sunt inca pe eMAG. Cel gasit acolo dupa codul de bare primeste doar o oferta; altfel pleaca fisa intreaga: categoria lor, caracteristicile,
 * pozele, marca, familia de variante si datele de siguranta. Fisele noi le verifica oamenii de la eMAG, deci apar pe site dupa cateva zile. Invers, o oferta care e
 * doar acolo se poate aduce in magazin ca ciorna.
 */
defined( 'ABSPATH' ) || exit;
if ( function_exists( 'mro_emag_categorii' ) ) { return; }

/** Fara diacritice, litere mici, un singur spatiu: asa se compara numele si valorile. */
function mro_emag_norm( string $t ): string { return trim( (string) preg_replace( '/\s+/u', ' ', mb_strtolower( remove_accents( html_entity_decode( wp_strip_all_tags( $t ), ENT_QUOTES, 'UTF-8' ) ) ) ) ); }

/* ---- Categoriile lor ---- */

/** Ce categorie eMAG are fiecare categorie din magazin: [categoria => [id, nume, car => [caracteristica => „a:pa_culoare” sau „v:Ceramica”]]]. */
function mro_emag_categorii(): array { $l = get_option( 'mro_emag_categorii' ); return is_array( $l ) ? $l : array(); }
/** Lista categoriilor eMAG, citita in fundal: [id => [numele, parintele, ai voie sa vinzi in ea]]. */
function mro_emag_lista(): array { $l = get_option( 'mro_emag_lista' ); return is_array( $l ) ? $l['l'] ?? array() : array(); }
function mro_emag_lista_citeste(): void {
	if ( ! MRO_Emag::merge() || ! MRO_Emag::cont() || ! mro_zavor( 'mro_emag_lista_zavor', 10 * MINUTE_IN_SECONDS ) ) { return; } wc_set_time_limit( 600 ); $r = array();
	try { foreach ( MRO_Emag::pagini( 'category/read', array(), 1, 200 ) as $l ) { foreach ( $l as $x ) { $r[ (int) $x['id'] ] = array( (string) ( $x['name'] ?? '' ), (int) ( $x['parent_id'] ?? 0 ), empty( $x['is_allowed'] ) ? 0 : 1 ); } } if ( ! $r ) { throw new MRO_Curier_Eroare( MRO_Emag::nume() . ' a dat o listă goală' ); } update_option( 'mro_emag_lista', array( 'cand' => time(), 'l' => $r ), false ); delete_transient( 'mro_emag_lista_rau' ); }
	catch ( MRO_Curier_Eroare $e ) { MRO_Emag::noteaza( "categorii: {$e->getMessage()}", false ); set_transient( 'mro_emag_lista_rau', $e->cont ? MRO_Emag::nume() . ' nu lasă utilizatorul din setări să le vadă' : rtrim( $e->getMessage(), '. ' ), DAY_IN_SECONDS ); } finally { mro_descuie( 'mro_emag_lista_zavor' ); }
}
/** Ce spune pagina cat timp nu avem lista: ca se citeste sau de ce nu s-a putut. O cere din nou. */
function mro_emag_lista_lipsa(): string {
	if ( MRO_Emag::merge() && ! as_has_scheduled_action( 'mro_emag_categorii', null, 'magazin-ro' ) ) { as_schedule_single_action( time(), 'mro_emag_categorii', array(), 'magazin-ro' ); } $e = (string) get_transient( 'mro_emag_lista_rau' );
	return ( '' === $e ? 'Lista categoriilor eMAG se citește acum.' : "Lista categoriilor eMAG nu s-a putut citi: $e. Mai încercăm acum." ) . ' Reîncarcă pagina peste un minut.';
}
/** „Casă și grădină > Vaze” */
function mro_emag_drum( int $id, array $l ): string { $n = array(); for ( $i = 0; $id && isset( $l[ $id ] ) && $i < 9; $i++ ) { array_unshift( $n, $l[ $id ][0] ); $id = $l[ $id ][1]; } return implode( ' > ', $n ); }
/** Categoriile in care se poate vinde si care au toate cuvintele cautate: cele cu numele cel mai apropiat, primele. */
function mro_emag_cauta( string $t, int $cate = 40 ): array {
	$q = array_filter( explode( ' ', mro_emag_norm( $t ) ) ); if ( ! $q ) { return array(); } $l = mro_emag_lista(); $r = array(); $parinti = array_flip( array_column( $l, 1 ) );
	foreach ( $l as $id => $x ) { if ( isset( $parinti[ $id ] ) && ! $x[2] ) { continue; } $n = mro_emag_norm( $x[0] ); $d = mro_emag_norm( mro_emag_drum( $id, $l ) ); foreach ( $q as $c ) { if ( ! str_contains( $d, $c ) ) { continue 2; } } $r[ $id ] = ( $x[2] ? 0 : 1000 ) + ( implode( ' ', $q ) === $n ? 0 : ( str_starts_with( $n, reset( $q ) ) ? 100 : 200 ) ) + mb_strlen( $n ); }
	asort( $r ); return array_slice( array_keys( $r ), 0, $cate );
}
/** Ce cere o categorie: numele, daca ai voie in ea, codul de bare, garantia, caracteristicile si familiile. Se tine minte o saptamana; cu $cere, se intreaba cand lipseste. */
function mro_emag_detalii( int $id, bool $cere = false ): ?array {
	$k = 'mro_emag_cat_' . mro_set( 'emag', 'platforma' ) . '_' . $id; $d = get_transient( $k ); if ( is_array( $d ) ) { return $d; } if ( ! $cere || $id < 1 ) { return null; } $x = MRO_Emag::citeste( 'category/read', array( 'id' => $id ) )[0] ?? null; if ( ! is_array( $x ) || (int) ( $x['id'] ?? 0 ) !== $id ) { return null; }
	$car = $fam = array(); foreach ( (array) ( $x['characteristics'] ?? array() ) as $c ) { $car[ (int) $c['id'] ] = array( 'nume' => (string) $c['name'], 'tip' => (int) ( $c['type_id'] ?? 11 ), 'cere' => ! empty( $c['is_mandatory'] ), 'filtru' => ! empty( $c['is_filter'] ), 'noi' => ! empty( $c['allow_new_value'] ), 'valori' => array_values( array_map( 'strval', array_filter( (array) ( $c['values'] ?? array() ), 'is_scalar' ) ) ), 'semne' => array_values( array_filter( (array) ( $c['tags'] ?? array() ), 'is_string' ) ) ); }
	foreach ( (array) ( $x['family_types'] ?? array() ) as $f ) { $fam[ (int) $f['id'] ] = array( 'nume' => (string) $f['name'], 'car' => array_map( 'intval', array_column( (array) ( $f['characteristics'] ?? array() ), 'characteristic_id' ) ) ); }
	$d = array( 'nume' => (string) $x['name'], 'voie' => ! empty( $x['is_allowed'] ), 'ean' => ! empty( $x['is_ean_mandatory'] ), 'garantie' => ! empty( $x['is_warranty_mandatory'] ), 'car' => $car, 'fam' => $fam ); set_transient( $k, $d, WEEK_IN_SECONDS ); return $d;
}
/** Categoria eMAG a unui produs: [id-ul, de unde se iau caracteristicile]. Cea scrisa pe produs e prima; apoi cea mai de jos categorie a lui care are o pereche, urcand la parinti. */
function mro_emag_categoria( WC_Product $p ): array {
	$b = mro_emag_baza( $p ) ?: $p; $h = mro_emag_categorii(); $x = absint( mro_camp( $p, '_mro_emag_cat' ) ); $ales = array(); $cel = -1;
	foreach ( wc_get_product_term_ids( $b->get_id(), 'product_cat' ) as $t ) { $sus = get_ancestors( $t, 'product_cat' ); foreach ( array_merge( array( $t ), $sus ) as $i => $c ) { if ( isset( $h[ $c ] ) ) { if ( count( $sus ) - $i > $cel ) { $cel = count( $sus ) - $i; $ales = $h[ $c ]; } break; } } }
	if ( $x && $x !== (int) ( $ales['id'] ?? 0 ) ) { $ales = array_values( array_filter( $h, fn( $y ) => $x === (int) $y['id'] ) )[0] ?? array( 'id' => $x, 'car' => array() ); } return array( (int) ( $ales['id'] ?? 0 ), (array) ( $ales['car'] ?? array() ) );
}

/* ---- Caracteristicile ---- */

/** Ce stie magazinul despre un produs: [„pa_culoare” sau „greutate” => [eticheta, valorile, e aleasa pe varianta]]. */
function mro_emag_atribute( WC_Product $p ): array {
	$b = mro_emag_baza( $p ) ?: $p; $r = array(); $um = array( 'kg' => 'kg', 'g' => 'g', 'cm' => 'cm', 'mm' => 'mm', 'm' => 'm' );
	foreach ( $b->get_attributes() as $k => $a ) { if ( ! $a instanceof WC_Product_Attribute ) { continue; } $v = $a->get_variation() && $p->is_type( 'variation' ); $t = $v ? array( (string) $p->get_attribute( $a->get_name() ) ) : ( $a->is_taxonomy() ? wc_get_product_terms( $b->get_id(), $a->get_name(), array( 'fields' => 'names' ) ) : $a->get_options() ); $t = array_values( array_filter( array_map( fn( $x ) => trim( html_entity_decode( (string) $x, ENT_QUOTES, 'UTF-8' ) ), $t ) ) ); if ( $t ) { $r[ $k ] = array( wc_attribute_label( $a->get_name(), $b ), $t, $v ); } }
	foreach ( array( 'greutate' => array( 'Greutate', $p->get_weight(), get_option( 'woocommerce_weight_unit' ) ), 'lungime' => array( 'Lungime', $p->get_length(), get_option( 'woocommerce_dimension_unit' ) ), 'latime' => array( 'Lățime', $p->get_width(), get_option( 'woocommerce_dimension_unit' ) ), 'inaltime' => array( 'Înălțime', $p->get_height(), get_option( 'woocommerce_dimension_unit' ) ) ) as $k => $x ) { if ( (float) $x[1] > 0 && ! isset( $r[ $k ] ) ) { $r[ $k ] = array( $x[0], array( (float) $x[1] . ' ' . ( $um[ $x[2] ] ?? $x[2] ) ), false ); } }
	return $r;
}
/** Randurile „ceva: altceva” sau „ceva = altceva”: [numele, fara diacritice => valoarea]. */
function mro_emag_randuri( string $t, string $semn ): array { $r = array(); foreach ( preg_split( '/\R/', $t ) as $l ) { $x = array_map( 'trim', explode( $semn, $l, 2 ) ); if ( 2 === count( $x ) && '' !== $x[0] && '' !== $x[1] ) { $r[ mro_emag_norm( $x[0] ) ] = $x[1]; } } return $r; }
/** Toate valorile primite la o caracteristica. Cand sunt mai multe decat incap in raspunsul lor (256), restul se citesc abia la trimitere. */
function mro_emag_valorile( int $cat, int $id, array $c, bool $cere ): array {
	if ( count( $c['valori'] ) < 256 ) { return array( $c['valori'], true ); } $k = 'mro_emag_val_' . mro_set( 'emag', 'platforma' ) . "_{$cat}_$id"; $l = get_transient( $k ); if ( is_array( $l ) ) { return array( $l, true ); } if ( ! $cere ) { return array( $c['valori'], false ); } $l = array(); $era = null;
	for ( $p = 1; $p <= 80; $p++ ) { $x = MRO_Emag::citeste( 'category/read', array( 'id' => $cat, 'valuesCurrentPage' => $p, 'valuesPerPage' => 100 ) )[0]['characteristics'] ?? array(); $v = array(); foreach ( (array) $x as $y ) { if ( (int) ( $y['id'] ?? 0 ) === $id ) { $v = array_map( 'strval', array_filter( (array) ( $y['values'] ?? array() ), 'is_scalar' ) ); } } if ( ! $v || $v === $era ) { break; } $era = $v; $l = array_merge( $l, $v ); if ( count( $v ) < 100 ) { break; } }
	$l = array_values( array_unique( array_merge( $c['valori'], $l ) ) ); set_transient( $k, $l, WEEK_IN_SECONDS ); return array( $l, true );
}
/** Valoarea noastra, scrisa cum o vrea eMAG; null cand nu o primeste. Dintr-o lista fixa se ia si primul cuvant: „Alb lapte” e la ei „Alb”. */
function mro_emag_valoare( int $cat, int $id, array $c, string $v, bool $cere ): ?string {
	$v = mb_substr( trim( $v ), 0, 255 ); if ( '' === $v ) { return null; } list( $l, $tot ) = mro_emag_valorile( $cat, $id, $c, $cere ); $h = array(); foreach ( $l as $x ) { $h[ mro_emag_norm( $x ) ] ??= $x; } $n = mro_emag_norm( $v ); $d = mro_emag_randuri( (string) mro_set( 'emag', 'valori' ), '=' );
	foreach ( array( $n, isset( $d[ $n ] ) ? mro_emag_norm( $d[ $n ] ) : '', array( 'da' => 'yes', 'nu' => 'no' )[ $n ] ?? '', "$n eu", "$n intl", str_replace( ',', '.', $n ), str_replace( ' ', '', $n ), $c['noi'] ? '' : (string) strtok( $n, ' ' ) ) as $x ) { if ( '' !== $x && isset( $h[ $x ] ) ) { return $h[ $x ]; } }
	if ( 1 === $c['tip'] && preg_match( '/-?\d+(?:[.,]\d+)?/', $v, $m ) ) { $v = str_replace( ',', '.', $m[0] ); if ( isset( $h[ $v ] ) ) { return $h[ $v ]; } } if ( $c['noi'] || ! $l ) { return $d[ $n ] ?? $v; } return $tot ? null : $v; // lista e doar pe jumatate citita: se lamureste la trimitere
}
/** Caracteristicile unui produs pentru categoria lui: [ce pleaca, ce lipseste, care vin din varianta]. */
function mro_emag_caracteristici( WC_Product $p, int $cat, array $det, array $harta, bool $cere ): array {
	$a = mro_emag_atribute( $p ); $ale_lui = mro_emag_randuri( mro_camp( $p, '_mro_emag_car' ), ':' ); $dupa_nume = array(); foreach ( $a as $k => $x ) { $dupa_nume[ mro_emag_norm( $x[0] ) ] ??= $k; } $r = $lipsa = $var = array();
	foreach ( $det['car'] as $id => $c ) {
		$n = mro_emag_norm( $c['nume'] ); $h = (string) ( $harta[ $id ] ?? '' ); $din = ''; $v = array(); if ( isset( $ale_lui[ $n ] ) ) { $v = array_map( 'trim', explode( ';', $ale_lui[ $n ] ) ); } elseif ( str_starts_with( $h, 'v:' ) ) { $v = array( substr( $h, 2 ) ); }
		else { $din = str_starts_with( $h, 'a:' ) && isset( $a[ substr( $h, 2 ) ] ) ? substr( $h, 2 ) : ( $dupa_nume[ $n ] ?? '' ); $v = $din ? $a[ $din ][1] : array(); }
		$bune = array(); $rele = array(); foreach ( in_array( $c['tip'], array( 2, 11, 30, 40 ), true ) ? $v : array_slice( $v, 0, 1 ) as $x ) {
			if ( $c['semne'] ) { $y = array_map( 'trim', explode( '|', $x ) ); foreach ( $c['semne'] as $i => $s ) { $z = mro_emag_valoare( $cat, $id, $c, $y[ $i ] ?? $y[0], $cere ); if ( null === $z ) { $rele[] = $y[ $i ] ?? $y[0]; } else { $bune[] = array( 'id' => $id, 'tag' => $s, 'value' => $z ); } } continue; }
			$z = mro_emag_valoare( $cat, $id, $c, $x, $cere ); if ( null === $z ) { $rele[] = $x; } else { $bune[] = array( 'id' => $id, 'value' => $z ); }
		}
		if ( $bune && ! ( $c['semne'] && $rele ) ) { array_push( $r, ...$bune ); if ( $din && $a[ $din ][2] ) { $var[] = $id; } } elseif ( $c['cere'] ) { $lipsa[] = $rele ? "{$c['nume']} (eMAG nu cunoaște valoarea „" . implode( ', ', $rele ) . '”)' : $c['nume']; }
	}
	return array( $r, $lipsa, $var );
}

/* ---- Fisa intreaga ---- */

function mro_emag_marca( WC_Product $b ): string { $t = taxonomy_exists( 'product_brand' ) ? wc_get_product_terms( $b->get_id(), 'product_brand', array( 'fields' => 'names' ) ) : array(); return mb_substr( trim( html_entity_decode( (string) ( is_wp_error( $t ) || ! $t ? mro_set( 'emag', 'brand' ) : $t[0] ), ENT_QUOTES, 'UTF-8' ) ), 0, 255 ); }
function mro_emag_ean( WC_Product $p ): string { $e = (string) preg_replace( '/\D/', '', (string) $p->get_global_unique_id( 'edit' ) ); return strlen( $e ) >= 6 && strlen( $e ) <= 14 ? $e : ''; }
/** „Bol Măr, Humă, Alb”: felul in care isi scrie eMAG numele. Marca se pune doar daca nu e deja in nume; un nume scris pe produs pleaca intocmai. */
function mro_emag_numele( WC_Product $p ): string {
	$x = trim( (string) $p->get_meta( '_mro_emag_nume' ) ); if ( '' !== $x ) { return mb_substr( $x, 0, 255 ); } $b = mro_emag_baza( $p ) ?: $p; $n = trim( (string) $b->get_meta( '_mro_emag_nume' ) ) ?: html_entity_decode( wp_strip_all_tags( $b->get_name() ), ENT_QUOTES, 'UTF-8' ); $m = mro_emag_marca( $b ); if ( '' !== $m && ! str_contains( mro_emag_norm( $n ), mro_emag_norm( $m ) ) ) { $n .= ", $m"; }
	foreach ( $p->is_type( 'variation' ) ? mro_emag_atribute( $p ) : array() as $a ) { if ( $a[2] ) { $n .= ', ' . implode( ' ', $a[1] ); } } return mb_substr( $n, 0, 255 );
}
/** Descrierea, cu formatarea simpla pe care o primeste eMAG: fara linkuri, poze si coduri scurte. */
function mro_emag_descriere( WC_Product $p ): string {
	$b = mro_emag_baza( $p ) ?: $p; $t = array(); foreach ( array_unique( array_filter( array( $b->get_short_description(), $p->get_description(), $b->get_description() ) ) ) as $x ) { $t[] = wpautop( trim( strip_shortcodes( (string) preg_replace( '/<!--.*?-->/s', '', $x ) ) ) ); }
	$h = wp_kses( implode( "\n", $t ), array_fill_keys( array( 'p', 'br', 'strong', 'b', 'em', 'i', 'ul', 'ol', 'li', 'h2', 'h3', 'h4', 'table', 'thead', 'tbody', 'tr', 'th', 'td' ), array() ) ); return trim( (string) preg_replace( array( '#<p>\s*</p>#', '/\n{2,}/' ), array( '', "\n" ), $h ) );
}
/** Poza, ca JPG sau PNG: eMAG nu primeste WebP. Originalul incarcat de magazin e aproape mereu asa; altfel se face o copie, o singura data. */
function mro_emag_poza( int $id ): string {
	$f = (string) wp_get_original_image_path( $id ); if ( '' === $f || ! is_file( $f ) ) { $u = (string) wp_get_attachment_url( $id ); return preg_match( '/\.(jpe?g|png)$/i', $u ) ? $u : ''; } $m = wp_getimagesize( $f ); if ( ! $m ) { return ''; }
	if ( preg_match( '/\.(jpe?g|png)$/i', $f ) && filesize( $f ) <= 8 * MB_IN_BYTES && max( $m[0], $m[1] ) <= 6000 ) { return (string) wp_get_original_image_url( $id ); }
	$u = wp_upload_dir( null, false ); $c = (string) get_post_meta( $id, '_mro_emag_jpg', true ); if ( $c && is_file( $u['basedir'] . "/$c" ) ) { return $u['baseurl'] . "/$c"; } $e = wp_get_image_editor( $f ); if ( is_wp_error( $e ) ) { return ''; } $e->resize( 2400, 2400 ); $jpg = fn() => array(); // fara functia Imagini WebP, care ar face-o la loc WebP
	add_filter( 'image_editor_output_format', $jpg, 999 ); $r = $e->save( dirname( $f ) . '/' . wp_unique_filename( dirname( $f ), pathinfo( $f, PATHINFO_FILENAME ) . '-emag.jpg' ), 'image/jpeg' ); remove_filter( 'image_editor_output_format', $jpg, 999 ); if ( is_wp_error( $r ) ) { return ''; }
	$c = ltrim( str_replace( wp_normalize_path( $u['basedir'] ), '', wp_normalize_path( $r['path'] ) ), '/' ); update_post_meta( $id, '_mro_emag_jpg', $c ); return $u['baseurl'] . "/$c";
}
/** Pozele, prima fiind cea principala: a variantei, apoi ale produsului. */
function mro_emag_poze( WC_Product $p ): array {
	$b = mro_emag_baza( $p ) ?: $p; $ids = array_unique( array_filter( array_map( 'intval', array_merge( array( $p->get_image_id( 'edit' ), $p === $b ? 0 : $b->get_image_id( 'edit' ) ), $b->get_gallery_image_ids() ) ) ) ); $r = array();
	foreach ( array_slice( $ids, 0, 12 ) as $i ) { $u = mro_emag_poza( $i ); if ( '' !== $u ) { $r[] = array( 'display_type' => $r ? 0 : 1, 'url' => $u ); } } return $r;
}
/** Producatorul si responsabilul din UE, cum ii cere eMAG: nume, adresa si email, toate trei sau deloc. */
function mro_emag_firme( WC_Product $p ): array {
	if ( ! function_exists( 'mro_siguranta' ) || ! mro_activ( 'siguranta-produs' ) ) { return array(); } $d = mro_siguranta( $p ); $r = array();
	foreach ( array( 'manufacturer' => 'producator', 'eu_representative' => 'responsabil' ) as $k => $c ) { if ( $d[ $c ] && $d[ $c . '_adresa' ] && is_email( $d[ $c . '_contact' ] ) ) { $r[ $k ] = array( array( 'name' => mb_substr( $d[ $c ], 0, 200 ), 'address' => mb_substr( $d[ $c . '_adresa' ], 0, 500 ), 'email' => mb_substr( $d[ $c . '_contact' ], 0, 100 ) ) ); } }
	if ( '' !== $d['avertismente'] ) { $r['safety_information'] = $d['avertismente']; } return $r;
}
/** Luni de garantie: ale produsului, cand producatorul da mai mult, altfel cele din setari. */
function mro_emag_garantie( WC_Product $p ): int { $b = mro_emag_baza( $p ) ?: $p; $a = mro_activ( 'garantie' ) ? (int) $b->get_meta( '_mro_garan_ani' ) : 0; return min( 255, max( 0, $a ? 12 * $a : (int) mro_set( 'emag', 'garantie' ) ) ); }
/** Familia de variante: prima care e descrisa doar prin ce difera intre variantele noastre. */
function mro_emag_familia( WC_Product $p, array $det, array $var ): array {
	if ( ! $p->is_type( 'variation' ) || ! $var ) { return array(); } $cea = 0; foreach ( $det['fam'] as $id => $f ) { if ( $f['car'] && ! array_diff( $f['car'], $var ) && ( ! $cea || count( $f['car'] ) > count( $det['fam'][ $cea ]['car'] ) ) ) { $cea = $id; } }
	return $cea ? array( 'family' => array( 'id' => $p->get_parent_id(), 'name' => mb_substr( html_entity_decode( wp_strip_all_tags( mro_emag_baza( $p )->get_name() ), ENT_QUOTES, 'UTF-8' ), 0, 255 ), 'family_type_id' => $cea ) ) : array();
}
/** Fisa pentru un produs care nu exista pe eMAG: [ce pleaca, ce lipseste]. Cu $cere, detaliile categoriei se intreaba daca nu le stim. */
function mro_emag_fisa( WC_Product $p, bool $cere = true ): array {
	$b = mro_emag_baza( $p ) ?: $p; $lipsa = array(); list( $cat, $harta ) = mro_emag_categoria( $p ); $det = $cat ? mro_emag_detalii( $cat, $cere ) : null; $car = $var = array(); $ean = mro_emag_ean( $p ); $marca = mro_emag_marca( $b ); $poze = mro_emag_poze( $p );
	if ( ! $cat ) { $lipsa[] = 'categoria de pe eMAG'; } elseif ( ! $det ) { if ( $cere ) { $lipsa[] = "o categorie eMAG care mai există (acum e $cat)"; } } else { if ( ! $det['voie'] ) { $lipsa[] = "dreptul de a vinde în categoria „{$det['nume']}”, pe care îl ceri din contul eMAG"; } if ( $det['ean'] && '' === $ean ) { $lipsa[] = 'codul de bare (EAN)'; } list( $car, $x, $var ) = mro_emag_caracteristici( $p, $cat, $det, $harta, $cere ); array_push( $lipsa, ...$x ); }
	if ( '' === $marca ) { $lipsa[] = 'marca'; } if ( ! $poze ) { $lipsa[] = 'o poză'; }
	$d = array( 'category_id' => $cat, 'part_number' => mro_emag_cod( $p ), 'name' => mro_emag_numele( $p ), 'brand' => $marca, 'warranty' => mro_emag_garantie( $p ), 'images' => $poze, 'characteristics' => $car ); $t = mro_emag_descriere( $p ); if ( '' !== $t ) { $d['description'] = $t; } if ( '' !== $ean ) { $d['ean'] = array( $ean ); }
	$timbru = function_exists( 'mro_timbru' ) && mro_activ( 'electrice' ) && 'emag' === mro_set( 'emag', 'platforma' ) ? (float) mro_timbru( $p ) : 0; if ( $timbru > 0 ) { $d['green_tax'] = round( $timbru, 4 ); } return array( $d + mro_emag_firme( $p ) + ( $det ? mro_emag_familia( $p, $det, $var ) : array() ), $lipsa );
}

/* ---- Drumul spre eMAG ---- */

/** Pana la 10 produse care nu sunt inca acolo. */
function mro_emag_publica( array $l ): void {
	global $wpdb; $t = mro_emag_tabel(); $are = $ean = $date = $pus = array();
	foreach ( $l as $r ) { mro_emag_rand( $r, function () use ( $r, $t, $wpdb, &$are, &$ean ) { $p = wc_get_product( (int) $r->produs ); if ( ! $p || ! mro_emag_vandut( $p ) ) { $wpdb->delete( $t, array( 'id' => $r->id ) ); return; } $are[ (int) $r->id ] = array( $r, $p ); if ( '' === mro_camp( $p, '_mro_emag_pnk' ) && mro_emag_ean( $p ) ) { $ean[ (int) $r->id ] = mro_emag_ean( $p ); } } ); }
	try { $gasite = $ean ? MRO_Emag::dupa_ean( $ean ) : array(); } catch ( MRO_Curier_Refuz $e ) { $gasite = array(); }
	foreach ( $are as $id => list( $r, $p ) ) { mro_emag_rand( $r, function () use ( $id, $r, $p, $t, $wpdb, $gasite, $ean, &$date, &$pus ) {
		$v = mro_emag_valori( $p, $r ); if ( is_string( $v ) ) { mro_emag_gata( $r, array( 'eroare' => $v ) ); return; } $g = $gasite[ $ean[ $id ] ?? '' ] ?? null; $pnk = strtoupper( trim( mro_camp( $p, '_mro_emag_pnk' ) ) ) ?: (string) ( $g['part_number_key'] ?? '' ); $fisa = '';
		if ( '' !== $pnk ) {
			$alta = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $t WHERE pnk=%s AND pe_emag=1 LIMIT 1", $pnk ) ); // phpcs:ignore
			if ( $alta && ! (int) $alta->produs ) { $nu = mro_emag_nelegat( $p, $alta ); if ( '' !== $nu ) { mro_emag_gata( $r, array( 'eroare' => "Ai deja o ofertă la acest produs pe eMAG ($pnk). $nu" ) ); return; } $wpdb->delete( $t, array( 'id' => $id ) ); $alta->propus = $p->get_id(); mro_emag_leaga( $alta ); mro_emag_programeaza(); return; } // oferta exista deja, doar ca are alt cod
			if ( $alta || ! empty( $g['vendor_has_offer'] ) ) { mro_emag_gata( $r, array( 'eroare' => "Ai deja o ofertă la acest produs pe eMAG ($pnk), pentru alt produs din magazin." ) ); return; }
			if ( $g && isset( $g['allowed_to_add_offer'] ) && ! $g['allowed_to_add_offer'] ) { mro_emag_gata( $r, array( 'eroare' => 'Produsul e deja pe eMAG, dar nu ai voie să îl vinzi: marca sau categoria lui cere aprobare în contul tău.' ) ); return; }
			$d = $v['date'] + array( 'name' => mro_emag_numele( $p ), 'part_number' => mro_emag_cod( $p ), 'part_number_key' => $pnk, 'warranty' => mro_emag_garantie( $p ) ) + mro_emag_firme( $p );
		} else { list( $f, $lipsa ) = mro_emag_fisa( $p ); if ( $lipsa ) { mro_emag_gata( $r, array( 'eroare' => 'Lipsește: ' . implode( ', ', $lipsa ) . '.' ) ); return; } $fisa = md5( (string) wp_json_encode( $f ) ); $d = $v['date'] + $f; }
		$x = mro_emag_de_acolo( $id ); if ( $x ) { // numarul e luat: ori e al nostru, dintr-o trimitere la care nu am apucat raspunsul, ori e al altei oferte din cont
			if ( ( $x['part_number'] ?? '' ) === mro_emag_cod( $p ) ) { mro_emag_primeste( $x ); mro_emag_scrie( $id, array( 'facut' => '' === $pnk ? 1 : 0, 'fisa' => $fisa, 'trimis' => '', 'eroare' => '' ) ); mro_emag_programeaza(); return; }
			$wpdb->delete( $t, array( 'id' => $id ) ); mro_emag_primeste( $x ); mro_emag_rand_nou( $p ); mro_emag_programeaza(); return;
		}
		$date[] = $d; $pus[ $id ] = array( $r, $v, $fisa, $pnk );
	} ); }
	foreach ( $date ? MRO_Emag::scrie( 'product_offer/save', $date ) : array() as $id => $e ) {
		list( $r, $v, $fisa, $pnk ) = $pus[ $id ]; $x = mro_emag_de_acolo( $id ); if ( ! $x ) { mro_emag_gata( $r, array( 'eroare' => '' === $e ? 'eMAG l-a primit, dar nu îl arată încă. Mai încercăm mâine.' : mro_text_scurt( $e, 600 ) ) ); continue; }
		mro_emag_primeste( $x ); mro_emag_gata( $r, $v['tine'] + array( 'trimis' => $v['semn'], 'cand' => time(), 'facut' => '' === $pnk ? 1 : 0, 'fisa' => $fisa, 'eroare' => '' ) + ( '' === $e ? array() : array( 'motiv' => mro_text_scurt( $e, 600 ), 'valid' => 0 ) ) ); // o greseala in fisa nu opreste oferta: eMAG o pastreaza si asteapta fisa buna
	}
}
/** Oferta cu numarul asta, asa cum e acum in contul eMAG; gol daca nu exista. */
function mro_emag_de_acolo( int $id ): array { foreach ( MRO_Emag::citeste( 'product_offer/read', array( 'id' => $id, 'currentPage' => 1, 'itemsPerPage' => 10 ) ) as $x ) { if ( is_array( $x ) && $id === (int) ( $x['id'] ?? 0 ) ) { return $x; } } return array(); }
/** Fisele facute de aici care s-au schimbat de la ultima trimitere: nume, poze, descriere, caracteristici. [ [randul, produsul], … ] */
function mro_emag_fise( array $l ): void {
	if ( ! mro_set( 'emag', 'continut' ) ) { return; } $date = $semne = array();
	foreach ( $l as list( $r, $p ) ) { if ( (int) $r->facut ) { mro_emag_rand( $r, function () use ( $r, $p, &$date, &$semne ) { list( $f, $lipsa ) = mro_emag_fisa( $p ); $s = md5( (string) wp_json_encode( $f ) ); $v = $lipsa || $s === $r->fisa ? '' : mro_emag_valori( $p, $r ); if ( is_array( $v ) ) { $date[] = $v['date'] + $f; $semne[ (int) $r->id ] = $s; } } ); } }
	foreach ( $date ? MRO_Emag::scrie( 'product_offer/save', $date ) : array() as $id => $e ) { mro_emag_scrie( $id, array( 'fisa' => $semne[ $id ], 'motiv' => mro_text_scurt( $e, 600 ) ) ); }
}

/* ---- Drumul inapoi: ofertele care sunt doar pe eMAG ---- */

/** Face o ciorna din fiecare oferta aleasa: nume, pret, stoc, cod de bare, descriere si poze. Se leaga singura cand o publici. Una care nu merge nu le opreste pe celelalte. */
function mro_emag_aduce( array $ids ): void {
	if ( ! MRO_Emag::merge() || ! $ids ) { return; } $peste = 5; $pana = time() + 200; if ( ! mro_zavor( 'mro_emag_aduce_zavor', 10 * MINUTE_IN_SECONDS ) ) { as_schedule_single_action( time() + 90, 'mro_emag_aduce', array( $ids ), 'magazin-ro' ); return; }
	wc_set_time_limit( 600 ); require_once ABSPATH . 'wp-admin/includes/media.php'; require_once ABSPATH . 'wp-admin/includes/file.php'; require_once ABSPATH . 'wp-admin/includes/image.php';
	try {
		while ( $ids && time() <= $pana ) { $id = (int) reset( $ids ); try { MRO_Emag::incearca( "oferta $id", fn() => mro_emag_adu( $id ) ); } catch ( MRO_Curier_Refuz $e ) { MRO_Emag::noteaza( "oferta $id: {$e->getMessage()}", false ); } array_shift( $ids ); } MRO_Emag::bine( 'raspuns' );
	} catch ( MRO_Curier_Eroare $e ) { $peste = MRO_Emag::rau( $e, 'raspuns' ); } finally { mro_descuie( 'mro_emag_aduce_zavor' ); }
	if ( $ids ) { as_schedule_single_action( time() + $peste, 'mro_emag_aduce', array( array_values( $ids ) ), 'magazin-ro' ); }
}
/** Clasa de taxa din magazin cu cota ceruta; null cand nu e niciuna. */
function mro_emag_clasa_tva( ?float $cota ): ?string { foreach ( null !== $cota && wc_tax_enabled() ? array_merge( array( '' ), WC_Tax::get_tax_class_slugs() ) : array() as $c ) { if ( abs( array_sum( array_column( WC_Tax::get_base_tax_rates( $c ), 'rate' ) ) - $cota ) < 0.01 ) { return $c; } } return null; }
function mro_emag_adu( int $id ): void {
	$r = mro_emag_oferta( $id ); $x = ! $r || (int) $r->produs || (int) $r->propus ? array() : mro_emag_de_acolo( $id ); if ( ! $x ) { return; }
	$p = new WC_Product_Simple(); $p->set_name( mb_substr( wp_strip_all_tags( (string) $x['name'] ), 0, 200 ) ); $p->set_status( 'draft' ); $p->set_description( wp_kses_post( (string) ( $x['description'] ?? '' ) ) ); $p->set_regular_price( wc_format_decimal( mro_emag_pret_lor( $r ), 2 ) ); $p->set_manage_stock( true ); $p->set_stock_quantity( (int) $r->stoc ); $p->set_tax_class( mro_emag_clasa_tva( mro_emag_tva_lor( $r ) ) ?? '' ); foreach ( array( 'set_sku' => $r->cod, 'set_global_unique_id' => $r->ean ) as $f => $v ) { try { if ( $v ) { $p->$f( $v ); } } catch ( WC_Data_Exception $e ) { continue; } } // cod folosit deja in magazin
	$p->update_meta_data( '_mro_emag_adus', $id ); $p->save(); if ( ! empty( $x['brand'] ) && taxonomy_exists( 'product_brand' ) ) { wp_set_object_terms( $p->get_id(), array( sanitize_text_field( $x['brand'] ) ), 'product_brand' ); } mro_emag_scrie( $id, array( 'propus' => $p->get_id() ) ); $poze = (array) ( $x['images'] ?? array() ); usort( $poze, fn( $a, $b ) => ( 1 === (int) ( $b['display_type'] ?? 0 ) ) <=> ( 1 === (int) ( $a['display_type'] ?? 0 ) ) ); $g = array();
	foreach ( array_slice( $poze, 0, 8 ) as $z ) { $m = empty( $z['url'] ) || ! wp_http_validate_url( $z['url'] ) ? 0 : media_sideload_image( $z['url'], $p->get_id(), $p->get_name(), 'id' ); if ( $m && ! is_wp_error( $m ) ) { $g[] = (int) $m; } } if ( $g ) { $p->set_image_id( array_shift( $g ) ); $p->set_gallery_image_ids( $g ); $p->save(); }
}
