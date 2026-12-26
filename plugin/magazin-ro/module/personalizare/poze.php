<?php
/**
 * Pozele trimise de clienti pentru produse personalizate. Originalul ramane neatins, fiindca din el se tipareste, intr-un dosar care nu e al oricui; se
 * deschide doar cu un link semnat. Cele din cosuri neterminate se sterg dupa doua saptamani, cele din comenzi la termenul din setari.
 */
defined( 'ABSPATH' ) || exit;
if ( function_exists( 'mro_pers_poza_ia' ) ) { return; }

/** Cat de mare poate fi o poza, in MB: cat vrei tu, dar nu mai mult decat primeste gazduirea. */
function mro_pers_mb(): float { return min( max( 1.0, (float) mro_set( 'personalizare', 'mb' ) ), max( 1.0, floor( wp_max_upload_size() / MB_IN_BYTES * 10 ) / 10 ) ); }
function mro_pers_luni(): int { return max( 0, (int) mro_set( 'personalizare', 'luni' ) ); }

/** Verifica si pastreaza poza primita. $x: [tmp_name, error, size]. Intoarce numele fisierului sau de ce nu e buna. */
function mro_pers_poza_ia( array $x, array $camp ) {
	$mb = mro_pers_mb(); $n = $camp['nume']; if ( in_array( $x['error'], array( UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE ), true ) || $x['size'] > $mb * MB_IN_BYTES ) { return new WP_Error( 'poza', "Poza de la „{$n}” are peste " . wc_format_localized_decimal( $mb ) . ' MB. Alege una mai mică.' ); }
	if ( UPLOAD_ERR_OK !== $x['error'] || ! is_uploaded_file( $x['tmp_name'] ) ) { return new WP_Error( 'poza', "Poza de la „{$n}” nu a ajuns întreagă. Încearcă din nou." ); }
	$m = @getimagesize( $x['tmp_name'] ); $fel = array( IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp' )[ $m[2] ?? 0 ] ?? ''; if ( ! $fel ) { return new WP_Error( 'poza', "La „{$n}” se poate trimite doar o poză JPG, PNG sau WebP." ); } // phpcs:ignore
	if ( min( $m[0], $m[1] ) < $camp['max'] ) { return new WP_Error( 'poza', "Poza de la „{$n}” e prea mică pentru tipar: are {$m[0]} × {$m[1]} pixeli. Latura mică trebuie să aibă cel puțin {$camp['max']}." ); }
	if ( mro_prea_des( 'poza', 60, HOUR_IN_SECONDS ) ) { return new WP_Error( 'poza', 'Ai trimis multe poze într-un timp scurt. Încearcă din nou peste o oră.' ); }
	$d = mro_dosar( 'poze' ); $t = mro_nou_token(); if ( ! move_uploaded_file( $x['tmp_name'], "$d/$t.$fel" ) ) { return new WP_Error( 'poza', 'Nu am putut păstra poza. Încearcă din nou.' ); }
	// Peste 40 de megapixeli, multe servere raman fara memorie: poza se pastreaza, dar fara cea mica.
	$e = $m[0] * $m[1] > 4e7 ? null : wp_get_image_editor( "$d/$t.$fel" );
	if ( $e && ! is_wp_error( $e ) ) { $la_fel = fn() => array(); add_filter( 'image_editor_output_format', $la_fel, PHP_INT_MAX ); $e->maybe_exif_rotate(); $e->resize( 400, 400 ); $e->save( "$d/$t-m.jpg", 'image/jpeg' ); remove_filter( 'image_editor_output_format', $la_fel, PHP_INT_MAX ); }
	return "$t.$fel";
}
function mro_pers_poza_cale( string $f ): string { return preg_match( '/^[a-f0-9]{32}\.(jpg|png|webp)$/', $f ) ? mro_dosar( 'poze' ) . "/$f" : ''; }
function mro_pers_poza_este( string $f ): bool { $c = mro_pers_poza_cale( $f ); return $c && is_file( $c ); }
function mro_pers_poza_mica( string $f ): string { return preg_replace( '/\.\w+$/', '-m.jpg', mro_pers_poza_cale( $f ) ); }
/** Linkul semnat. $cum: '' = intreaga, „mica” sau „descarca”. */
function mro_pers_poza_url( string $f, string $cum = '' ): string { return add_query_arg( array( 'wc-ajax' => 'mro_poza', 'f' => $f, 's' => mro_semneaza( "poza|$f" ) ) + ( $cum ? array( $cum => 1 ) : array() ), home_url( '/' ) ); }
/** Poza din cos si din comanda: cea mica, cu link catre cea intreaga. */
function mro_pers_poza_html( string $f, bool $descarca = false ): string {
	if ( ! mro_pers_poza_este( $f ) ) { return 'poza s-a șters'; } $m = is_file( mro_pers_poza_mica( $f ) );
	return '<a class="mro-pers-poza" href="' . esc_url( mro_pers_poza_url( $f ) ) . '" target="_blank" rel="noopener">' . ( $m ? '<img src="' . esc_url( mro_pers_poza_url( $f, 'mica' ) ) . '" alt="Poza trimisă" width="72" height="72" style="width:72px;height:72px;object-fit:cover">' : 'Vezi poza' ) . '</a>' . ( $descarca ? ' <a href="' . esc_url( mro_pers_poza_url( $f, 'descarca' ) ) . '">Descarcă poza</a>' : '' );
}
function mro_pers_poza_arata(): void {
	$f = mro_cere( 'f' ); $c = mro_pers_poza_cale( $f ); if ( ! $c || ! hash_equals( mro_semneaza( "poza|$f" ), mro_cere( 's' ) ) ) { wp_die( 'Linkul pozei nu e întreg.', '', array( 'response' => 403 ) ); }
	if ( mro_cere( 'mica' ) && is_file( mro_pers_poza_mica( $f ) ) ) { $c = mro_pers_poza_mica( $f ); } if ( ! is_file( $c ) ) { wp_die( 'Poza s-a șters.', '', array( 'response' => 404 ) ); }
	while ( ob_get_level() ) { ob_end_clean(); } $x = pathinfo( $c, PATHINFO_EXTENSION );
	header( 'Content-Type: image/' . ( 'jpg' === $x ? 'jpeg' : $x ) ); header( 'Content-Length: ' . filesize( $c ) ); header( 'X-Content-Type-Options: nosniff' ); header( 'X-Robots-Tag: noindex' ); header( 'Cache-Control: private, max-age=86400' ); header_remove( 'Expires' ); header_remove( 'Pragma' );
	header( 'Content-Disposition: ' . ( mro_cere( 'descarca' ) ? 'attachment' : 'inline' ) . '; filename="poza-' . substr( $f, 0, 8 ) . '.' . $x . '"' ); readfile( $c ); exit; // phpcs:ignore
}
function mro_pers_poza_sterge( string $f ): bool { $c = mro_pers_poza_cale( $f ); if ( ! $c ) { return false; } $era = is_file( $c ); foreach ( array( $c, mro_pers_poza_mica( $f ) ) as $x ) { if ( is_file( $x ) ) { wp_delete_file( $x ); } } return $era; }

/** Pozele care tin de o comanda: [fisier => comanda]. */
function mro_pers_poze_comandate(): array {
	global $wpdb; $r = array();
	foreach ( $wpdb->get_results( "SELECT i.order_id o, m.meta_value v FROM {$wpdb->prefix}woocommerce_order_itemmeta m JOIN {$wpdb->prefix}woocommerce_order_items i ON i.order_item_id = m.order_item_id WHERE m.meta_key = '_mro_pers' AND m.meta_value LIKE '%fisier%'" ) as $x ) { foreach ( (array) maybe_unserialize( $x->v ) as $v ) { if ( ! empty( $v['fisier'] ) ) { $r[ $v['fisier'] ] = (int) $x->o; } } } return $r; // phpcs:ignore
}
/** In fiecare zi. Termenul se socoteste de cand s-a trimis poza, iar la o comanda, de cand s-a comandat. */
function mro_pers_poze_sterge(): int {
	$l = array(); foreach ( glob( mro_dosar( 'poze' ) . '/*' ) ?: array() as $c ) { $f = basename( $c ); if ( mro_pers_poza_cale( $f ) && filemtime( $c ) < time() - 14 * DAY_IN_SECONDS ) { $l[ $f ] = filemtime( $c ); } } if ( ! $l ) { return 0; }
	$ale = mro_pers_poze_comandate(); $luni = mro_pers_luni(); $n = 0; foreach ( $l as $f => $cand ) { if ( ! isset( $ale[ $f ] ) || ( $luni && $cand < strtotime( "-$luni months" ) ) ) { $n += (int) mro_pers_poza_sterge( $f ); } } return $n;
}
